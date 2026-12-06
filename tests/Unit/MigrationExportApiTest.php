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
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('shop_name')->nullable();
        $table->string('email')->nullable();
        $table->string('phone_number')->unique();
        $table->string('password');
        $table->boolean('is_verified')->default(false);
        $table->timestamps();
    });
    Schema::create('admins', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->tinyInteger('role_id')->default(1);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('wallets', function (Blueprint $table) {
        $table->id();
        $table->string('holder_type');
        $table->unsignedBigInteger('holder_id');
        $table->string('name')->default('Default Wallet');
        $table->string('slug')->default('default');
        $table->uuid('uuid')->unique();
        $table->json('meta')->nullable();
        $table->decimal('balance', 64, 0)->default(0);
        $table->unsignedSmallInteger('decimal_places')->default(2);
        $table->timestamps();
    });
    Schema::create('transactions', function (Blueprint $table) {
        $table->id();
        $table->string('payable_type');
        $table->unsignedBigInteger('payable_id');
        $table->unsignedBigInteger('wallet_id');
        $table->string('type');
        $table->decimal('amount', 64, 0);
        $table->boolean('confirmed')->default(true);
        $table->json('meta')->nullable();
        $table->uuid('uuid')->unique();
        $table->timestamps();
    });
    Schema::create('reseller_affiliates', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->unique();
        $table->unsignedBigInteger('referrer_id')->nullable();
        $table->string('referral_code')->unique();
        $table->string('direct_leg')->nullable();
        $table->unsignedInteger('left_total')->default(0);
        $table->unsignedInteger('right_total')->default(0);
        $table->unsignedInteger('direct_left_count')->default(0);
        $table->unsignedInteger('direct_right_count')->default(0);
        $table->timestamp('verified_at')->nullable();
        $table->timestamps();
    });
    Schema::create('affiliate_commissions', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('milestone_x');
        $table->decimal('percentage', 5, 2);
        $table->decimal('base_amount', 12, 2);
        $table->decimal('amount', 12, 2);
        $table->string('trigger_leg');
        $table->unsignedBigInteger('triggered_by_user_id');
        $table->timestamps();
    });
    Schema::create('investors', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('phone_number')->nullable();
        $table->string('password');
        $table->string('referral_code')->unique();
        $table->unsignedBigInteger('referred_by_id')->nullable();
        $table->timestamps();
    });
    Schema::create('investments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('investor_id');
        $table->decimal('invested_amount', 15, 2);
        $table->decimal('total_return_amount', 15, 2);
        $table->unsignedSmallInteger('duration_months')->default(12);
        $table->decimal('monthly_deduction_rate', 5, 2)->default(10);
        $table->decimal('monthly_referrer_bonus_rate', 5, 2)->default(5);
        $table->date('start_date');
        $table->timestamps();
    });
    Schema::create('investment_installments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('investment_id');
        $table->unsignedBigInteger('investor_id');
        $table->unsignedSmallInteger('installment_number');
        $table->date('due_date');
        $table->decimal('gross_amount', 15, 2);
        $table->decimal('deduction_amount', 15, 2)->default(0);
        $table->decimal('referrer_bonus_amount', 15, 2)->default(0);
        $table->decimal('net_investor_amount', 15, 2);
        $table->timestamp('paid_at')->nullable();
        $table->string('status')->default('pending');
        $table->timestamps();
    });
    Schema::create('suppliers', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('phone')->nullable();
        $table->string('email')->nullable();
        $table->text('address')->nullable();
        $table->text('notes')->nullable();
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
        DB::table('users')->insert([
            'id' => 11,
            'name' => 'Reseller One',
            'shop_name' => 'Reseller Shop',
            'email' => 'reseller@example.com',
            'phone_number' => '01711000011',
            'password' => bcrypt('secret'),
            'is_verified' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('admins')->insert([
            'id' => 2,
            'name' => 'Staff Manager',
            'email' => 'staff@example.com',
            'password' => bcrypt('secret'),
            'role_id' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('wallets')->insert([
            'id' => 5,
            'holder_type' => 'App\\Models\\User',
            'holder_id' => 11,
            'name' => 'Default Wallet',
            'slug' => 'default',
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'balance' => '250000',
            'decimal_places' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('transactions')->insert([
            'id' => 9,
            'payable_type' => 'App\\Models\\User',
            'payable_id' => 11,
            'wallet_id' => 5,
            'type' => 'deposit',
            'amount' => '250000',
            'confirmed' => true,
            'meta' => json_encode(['reason' => 'Initial reseller credit']),
            'uuid' => '22222222-2222-2222-2222-222222222222',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('reseller_affiliates')->insert([
            'id' => 3,
            'user_id' => 11,
            'referrer_id' => null,
            'referral_code' => 'RES011',
            'left_total' => 2,
            'right_total' => 2,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('investors')->insert([
            'id' => 4,
            'name' => 'Investor One',
            'email' => 'investor@example.com',
            'phone_number' => '01811000044',
            'password' => bcrypt('secret'),
            'referral_code' => 'INV004',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('investments')->insert([
            'id' => 6,
            'investor_id' => 4,
            'invested_amount' => 100000,
            'total_return_amount' => 120000,
            'duration_months' => 12,
            'monthly_deduction_rate' => 10,
            'monthly_referrer_bonus_rate' => 5,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('investment_installments')->insert([
            'id' => 7,
            'investment_id' => 6,
            'investor_id' => 4,
            'installment_number' => 1,
            'due_date' => '2026-02-01',
            'gross_amount' => 10000,
            'deduction_amount' => 1000,
            'referrer_bonus_amount' => 0,
            'net_investor_amount' => 9000,
            'status' => 'processed',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('suppliers')->insert([
            'id' => 8,
            'name' => 'Dhaka Wholesale Supplier',
            'phone' => '01911000088',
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
            ->and($manifest['users'])->toHaveCount(1)
            ->and($manifest['admins'])->toHaveCount(1)
            ->and($manifest['wallets'])->toHaveCount(1)
            ->and($manifest['transactions'])->toHaveCount(1)
            ->and($manifest['reseller_affiliates'])->toHaveCount(1)
            ->and($manifest['investors'])->toHaveCount(1)
            ->and($manifest['investments'])->toHaveCount(1)
            ->and($manifest['investment_installments'])->toHaveCount(1)
            ->and($manifest['suppliers'])->toHaveCount(1)
            ->and($manifest['media'])->toHaveCount(1)
            ->and($manifest['media'][0]['relative_path'])->toBe('test-migration/banner.png')
            ->and($manifest['media'][0]['exists'])->toBeTrue()
            ->and($manifest['media'][0]['signed_url'])->toContain('signature=');

        // Users, wallets, affiliates, and investors still export even when include_orders=0
        $withoutOrders = $this->getJson($relativeManifestUrl.'&include_orders=0')->assertOk()->json();
        expect($withoutOrders['users'])->toHaveCount(1)
            ->and($withoutOrders['wallets'])->toHaveCount(1)
            ->and($withoutOrders['investors'])->toHaveCount(1);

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
