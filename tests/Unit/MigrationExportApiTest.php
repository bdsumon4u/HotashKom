<?php

use App\Services\StoreMigrationExporter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $dbFile = storage_path('framework/testing/migration-export-test.sqlite');
    File::ensureDirectoryExists(dirname($dbFile));
    if (is_file($dbFile)) {
        unlink($dbFile);
    }
    touch($dbFile);

    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $dbFile]);
    DB::purge('sqlite');

    Schema::create('images', function (Blueprint $table) {
        $table->id();
        $table->string('filename');
        $table->string('disk');
        $table->string('path');
        $table->string('extension');
        $table->string('mime');
        $table->string('size');
        $table->timestamps();
    });
    Schema::create('categories', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('parent_id')->nullable();
        $table->unsignedBigInteger('image_id')->nullable();
        $table->string('name');
        $table->string('slug')->unique();
        $table->integer('order')->default(0);
        $table->boolean('is_enabled')->default(true);
        $table->longText('content')->nullable();
        $table->timestamps();
    });
    Schema::create('settings', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->json('value')->nullable();
        $table->timestamps();
    });
    Schema::create('slides', function (Blueprint $table) {
        $table->id();
        $table->string('desktop_src')->nullable();
        $table->string('mobile_src')->nullable();
        $table->string('title')->nullable();
        $table->text('text')->nullable();
        $table->string('btn_name')->nullable();
        $table->string('btn_href')->nullable();
        $table->boolean('is_active')->default(true);
        $table->string('object_fit')->default('cover');
        $table->timestamps();
    });
    Schema::create('products', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('parent_id')->nullable();
        $table->unsignedBigInteger('brand_id')->nullable();
        $table->string('name');
        $table->string('slug')->unique();
        $table->string('sku')->unique();
        $table->longText('description')->nullable();
        $table->text('short_description')->nullable();
        $table->integer('price')->default(0);
        $table->integer('selling_price')->default(0);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('orders', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->unsignedBigInteger('admin_id')->nullable();
        $table->string('name')->nullable();
        $table->string('phone')->nullable();
        $table->text('address')->nullable();
        $table->string('status')->default('PENDING');
        $table->json('products')->nullable();
        $table->json('data')->nullable();
        $table->timestamps();
    });
});

it('rejects unsigned or ungranted requests without requiring env variables', function () {
    $this->getJson('/api/migration/manifest')->assertUnauthorized();
    $this->getJson('/api/migration/media?path=test.jpg')->assertUnauthorized();
});

it('generates a time-based signed url via artisan and serves preview, manifest, and signed media safely', function () {
    config(['app.url' => 'https://hotashkom.test']);

    $grantsFile = storage_path('app/hotashkom-migration-grants.json');
    $backupGrants = is_file($grantsFile) ? file_get_contents($grantsFile) : null;
    $storageDir = public_path('storage/test-migration');
    File::ensureDirectoryExists($storageDir);
    $filePath = $storageDir.'/banner.png';
    file_put_contents($filePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

    try {
        DB::table('images')->insert([
            'filename' => 'banner.png',
            'disk' => 'public',
            'path' => 'storage/test-migration/banner.png',
            'extension' => 'png',
            'mime' => 'image/png',
            'size' => filesize($filePath),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('categories')->insert([
            'name' => 'Gadgets',
            'slug' => 'gadgets',
            'order' => 1,
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('settings')->insert([
            'name' => 'company',
            'value' => json_encode(['name' => 'HotashKom Shop', 'phone' => '01700000000']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $exitCode = Artisan::call('hotashkom:migration-link', ['--hours' => 12]);
        expect($exitCode)->toBe(0);
        $output = Artisan::output();
        preg_match('#https?://\S+#', $output, $matches);
        $signedUrl = $matches[0] ?? '';

        expect($signedUrl)->toContain('/api/migration/manifest')
            ->and($signedUrl)->toContain('signature=')
            ->and($signedUrl)->toContain('grant=');

        $relativeManifestUrl = parse_url($signedUrl, PHP_URL_PATH).'?'.parse_url($signedUrl, PHP_URL_QUERY);

        // Preview mode works on the exact same signed URL
        $preview = $this->getJson($relativeManifestUrl.'&preview=1')->assertOk();
        expect($preview->json('counts.categories'))->toBe(1)
            ->and($preview->json('counts.images'))->toBe(1);

        // Full manifest mode returns data + per-file signed media URLs
        $manifest = $this->getJson($relativeManifestUrl.'&include_orders=1&include_integrations=1')
            ->assertOk()
            ->json();

        expect($manifest['categories'])->toHaveCount(1)
            ->and($manifest['settings'])->toHaveCount(1)
            ->and($manifest['media'])->toHaveCount(1)
            ->and($manifest['media'][0]['relative_path'])->toBe('test-migration/banner.png')
            ->and($manifest['media'][0]['exists'])->toBeTrue()
            ->and($manifest['media'][0]['signed_url'])->toContain('signature=');

        // Tampering with signature fails
        $this->getJson(str_replace('signature=', 'signature=tampered', $relativeManifestUrl))->assertUnauthorized();

        // Revoking grants rejects existing signed URLs
        file_put_contents($grantsFile, '[]');
        $this->getJson($relativeManifestUrl)->assertUnauthorized();

        // Re-issue via exporter to test media download
        $issued = app(StoreMigrationExporter::class)->issueSignedMigrationUrl(12);
        $reissuedRel = parse_url($issued['url'], PHP_URL_PATH).'?'.parse_url($issued['url'], PHP_URL_QUERY);
        $freshManifest = $this->getJson($reissuedRel)->assertOk()->json();

        $signedMedia = parse_url($freshManifest['media'][0]['signed_url'], PHP_URL_PATH)
            .'?'.parse_url($freshManifest['media'][0]['signed_url'], PHP_URL_QUERY);
        $this->get($signedMedia)->assertOk();

        // Bundle export CLI still works
        $bundleDir = storage_path('framework/testing/hotashkom-bundle');
        File::deleteDirectory($bundleDir);
        $this->artisan('hotashkom:export-store', ['output' => $bundleDir])->assertSuccessful();
        expect(is_file($bundleDir.'/manifest.json'))->toBeTrue()
            ->and(is_file($bundleDir.'/media/test-migration/banner.png'))->toBeTrue();
        File::deleteDirectory($bundleDir);
    } finally {
        File::deleteDirectory($storageDir);
        if ($backupGrants !== null) {
            file_put_contents($grantsFile, $backupGrants);
        } elseif (is_file($grantsFile)) {
            @unlink($grantsFile);
        }
        DB::disconnect('sqlite');
        $dbFile = storage_path('framework/testing/migration-export-test.sqlite');
        if (is_file($dbFile)) {
            @unlink($dbFile);
        }
    }
});
