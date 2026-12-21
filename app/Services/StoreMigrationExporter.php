<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class StoreMigrationExporter
{
    public const BUNDLE_VERSION = 1;

    private const CHUNK_SIZE = 200;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * @var list<string>
     */
    private const INTEGRATION_SETTING_KEYS = [
        'Pathao',
        'SteadFast',
        'Redx',
        'Paperfly',
        'ElitBuzz',
        'BDWebs',
        'RAMTechnologies',
        'SMSTemplates',
        'meta_capi',
        'meta_pixel',
        'pixel_ids',
        'gtm_id',
        'scripts',
        'default_courier',
    ];

    /**
     * @return array{url: string, expires_at: string, grant: string}
     */
    public function issueSignedMigrationUrl(int $hours = 24): array
    {
        $hours = max(1, min(168, $hours));
        $expiresAt = now()->addHours($hours);
        $grant = bin2hex(random_bytes(20));

        $grants = array_values(array_filter(
            $this->readGrants(),
            fn (array $entry): bool => ($entry['expires_at'] ?? 0) > time()
        ));
        $grants[] = [
            'hash' => hash('sha256', $grant),
            'expires_at' => $expiresAt->timestamp,
        ];
        $this->writeGrants($grants);

        $appUrl = rtrim((string) config('app.url'), '/');
        $forced = false;
        if ($appUrl !== '') {
            URL::forceRootUrl($appUrl);
            $forced = true;
        }

        try {
            $url = URL::temporarySignedRoute('api.migration.manifest', $expiresAt, ['grant' => $grant]);
        } finally {
            if ($forced) {
                URL::forceRootUrl(null);
            }
        }

        return [
            'url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
            'grant' => $grant,
        ];
    }

    public function verifyGrant(string $grant): bool
    {
        if ($grant === '') {
            return false;
        }

        $candidate = hash('sha256', $grant);
        $now = time();

        foreach ($this->readGrants() as $entry) {
            $expiresAt = (int) ($entry['expires_at'] ?? 0);
            $hash = (string) ($entry['hash'] ?? '');
            if ($expiresAt > $now && $hash !== '' && hash_equals($hash, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $counts = [];
        foreach ([
            'categories',
            'brands',
            'attributes',
            'options',
            'products',
            'images',
            'slides',
            'home_sections',
            'menus',
            'menu_items',
            'category_menus',
            'pages',
            'blogs',
            'coupons',
            'landing_page_pros',
            'leads',
            'reviews',
            'users',
            'admins',
            'wallets',
            'transactions',
            'transfers',
            'reseller_affiliates',
            'affiliate_commissions',
            'investors',
            'investments',
            'investment_installments',
            'suppliers',
            'orders',
            'order_notes',
        ] as $table) {
            if (Schema::hasTable($table)) {
                $counts[$table] = DB::table($table)->count();
            }
        }

        return [
            'version' => self::BUNDLE_VERSION,
            'app_name' => (string) config('app.name'),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'exported_at' => now()->toIso8601String(),
            'counts' => $counts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function export(
        bool $includeOrders = true,
        bool $includeIntegrations = true,
        bool $withSignedUrls = true,
        string $grant = '',
        ?int $expiresAtTimestamp = null,
    ): array {
        $appUrl = rtrim((string) config('app.url'), '/');

        $images = $this->rows('images');
        $attributes = $this->rows('attributes');
        $options = $this->rows('options');
        $optionProduct = $this->rows('option_product');
        $categories = $this->tableExists('categories')
            ? $this->hierarchicalQuery('categories')->get()->map(fn ($r) => (array) $r)->all()
            : [];
        $brands = $this->rows('brands');
        $products = $this->tableExists('products')
            ? $this->hierarchicalQuery('products')->get()->map(fn ($r) => (array) $r)->all()
            : [];
        $categoryProduct = $this->rows('category_product');
        $imageProduct = $this->rows('image_product');
        $slides = $this->rows('slides');
        $settings = $this->exportSettings($includeIntegrations);
        $homeSections = $this->rows('home_sections', decodeJson: ['items', 'data']);
        $categoryHomeSection = $this->rows('category_home_section');
        $menus = $this->rows('menus');
        $menuItems = $this->rows('menu_items');
        $categoryMenus = $this->tableExists('category_menus')
            ? $this->hierarchicalQuery('category_menus')->get()->map(fn ($r) => (array) $r)->all()
            : [];
        $pages = $this->rows('pages');
        $blogs = $this->rows('blogs');
        $coupons = $this->rows('coupons');
        $leads = $this->rows('leads');
        $landingPagePros = $this->rows('landing_page_pros', decodeJson: ['seo', 'section_settings']);
        $landingPageProItems = $this->rows('landing_page_pro_items');
        $reviews = $this->rows('reviews');
        $ratings = $this->rows('ratings');
        $seo = $this->rows('seo');

        $users = $this->rows('users');
        $admins = $this->rows('admins');
        $wallets = $this->rows('wallets', decodeJson: ['meta']);
        $transactions = $this->rows('transactions', decodeJson: ['meta']);
        $transfers = $this->rows('transfers', decodeJson: ['extra']);
        $resellerAffiliates = $this->rows('reseller_affiliates');
        $affiliateCommissions = $this->rows('affiliate_commissions');
        $investors = $this->rows('investors');
        $investments = $this->rows('investments');
        $investmentInstallments = $this->rows('investment_installments');
        $suppliers = $this->rows('suppliers');
        $orders = $includeOrders ? $this->rows('orders', decodeJson: ['products', 'data', 'tracking', 'courier_report']) : [];
        $orderNotes = $includeOrders ? $this->rows('order_notes') : [];

        $media = $this->collectMedia([
            'images' => $images,
            'slides' => $slides,
            'settings' => $settings,
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'home_sections' => $homeSections,
            'pages' => $pages,
            'blogs' => $blogs,
            'landing_page_pros' => $landingPagePros,
            'seo' => $seo,
            'users' => $users,
            'orders' => $orders,
        ], $appUrl, $withSignedUrls, $grant, $expiresAtTimestamp);

        return [
            'meta' => [
                'version' => self::BUNDLE_VERSION,
                'app_name' => (string) config('app.name'),
                'app_url' => $appUrl,
                'exported_at' => now()->toIso8601String(),
                'include_orders' => $includeOrders,
                'include_integrations' => $includeIntegrations,
                'counts' => [
                    'images' => count($images),
                    'attributes' => count($attributes),
                    'options' => count($options),
                    'categories' => count($categories),
                    'brands' => count($brands),
                    'products' => count($products),
                    'slides' => count($slides),
                    'settings' => count($settings),
                    'home_sections' => count($homeSections),
                    'menus' => count($menus),
                    'menu_items' => count($menuItems),
                    'category_menus' => count($categoryMenus),
                    'pages' => count($pages),
                    'blogs' => count($blogs),
                    'coupons' => count($coupons),
                    'leads' => count($leads),
                    'landing_page_pros' => count($landingPagePros),
                    'reviews' => count($reviews),
                    'seo' => count($seo),
                    'users' => count($users),
                    'admins' => count($admins),
                    'wallets' => count($wallets),
                    'transactions' => count($transactions),
                    'transfers' => count($transfers),
                    'reseller_affiliates' => count($resellerAffiliates),
                    'affiliate_commissions' => count($affiliateCommissions),
                    'investors' => count($investors),
                    'investments' => count($investments),
                    'investment_installments' => count($investmentInstallments),
                    'suppliers' => count($suppliers),
                    'orders' => count($orders),
                    'order_notes' => count($orderNotes),
                    'media' => count($media),
                ],
            ],
            'images' => $images,
            'attributes' => $attributes,
            'options' => $options,
            'option_product' => $optionProduct,
            'categories' => $categories,
            'brands' => $brands,
            'products' => $products,
            'category_product' => $categoryProduct,
            'image_product' => $imageProduct,
            'slides' => $slides,
            'settings' => $settings,
            'home_sections' => $homeSections,
            'category_home_section' => $categoryHomeSection,
            'menus' => $menus,
            'menu_items' => $menuItems,
            'category_menus' => $categoryMenus,
            'pages' => $pages,
            'blogs' => $blogs,
            'coupons' => $coupons,
            'leads' => $leads,
            'landing_page_pros' => $landingPagePros,
            'landing_page_pro_items' => $landingPageProItems,
            'reviews' => $reviews,
            'ratings' => $ratings,
            'seo' => $seo,
            'users' => $users,
            'admins' => $admins,
            'wallets' => $wallets,
            'transactions' => $transactions,
            'transfers' => $transfers,
            'reseller_affiliates' => $resellerAffiliates,
            'affiliate_commissions' => $affiliateCommissions,
            'investors' => $investors,
            'investments' => $investments,
            'investment_installments' => $investmentInstallments,
            'suppliers' => $suppliers,
            'orders' => $orders,
            'order_notes' => $orderNotes,
            'media' => $media,
        ];
    }

    /**
     * Stream the store bundle to disk in bounded memory chunks.
     *
     * @return array<string, mixed>
     */
    public function writeBundle(string $directory, bool $includeOrders = true, bool $includeIntegrations = true): array
    {
        File::ensureDirectoryExists($directory, 0755);
        $mediaRoot = $directory.'/media';
        File::ensureDirectoryExists($mediaRoot, 0755);

        return $this->writeManifestFile(
            $directory.'/manifest.json',
            $includeOrders,
            $includeIntegrations,
            withSignedUrls: false,
            grant: '',
            expiresAtTimestamp: null,
            mediaRoot: $mediaRoot,
        );
    }

    /**
     * Stream the HTTP migration manifest to a temporary JSON file in bounded memory.
     */
    public function writeManifestToTempFile(
        bool $includeOrders = true,
        bool $includeIntegrations = true,
        bool $withSignedUrls = true,
        string $grant = '',
        ?int $expiresAtTimestamp = null,
    ): string {
        $directory = storage_path('app/migration-exports');
        File::ensureDirectoryExists($directory, 0755);
        $manifestPath = $directory.'/manifest-'.bin2hex(random_bytes(8)).'.json';

        try {
            $this->writeManifestFile(
                $manifestPath,
                $includeOrders,
                $includeIntegrations,
                withSignedUrls: $withSignedUrls,
                grant: $grant,
                expiresAtTimestamp: $expiresAtTimestamp,
                mediaRoot: null,
            );
        } catch (\Throwable $error) {
            if (is_file($manifestPath)) {
                @unlink($manifestPath);
            }
            throw $error;
        }

        return $manifestPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function writeManifestFile(
        string $manifestPath,
        bool $includeOrders,
        bool $includeIntegrations,
        bool $withSignedUrls,
        string $grant,
        ?int $expiresAtTimestamp,
        ?string $mediaRoot,
    ): array {
        $connection = DB::connection();
        $wasLogging = $connection->logging();
        if ($wasLogging) {
            $connection->disableQueryLog();
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        $bodyPath = $manifestPath.'.body.tmp';

        $bodyHandle = fopen($bodyPath, 'wb');
        if ($bodyHandle === false) {
            throw new RuntimeException('Failed to open temporary export stream: '.$bodyPath);
        }

        $manifestHandle = null;

        try {
            $mediaPaths = [];
            $collectMedia = function (string $section, array $row) use (&$mediaPaths, $appUrl): void {
                $this->extractMediaFromRow($section, $row, $appUrl, function (string $relative) use (&$mediaPaths): void {
                    $mediaPaths[$relative] = true;
                });
            };

            $counts = [
                'images' => $this->streamTableSection($bodyHandle, 'images', 'images', onRow: fn (array $r) => $collectMedia('images', $r)),
                'attributes' => $this->streamTableSection($bodyHandle, 'attributes', 'attributes'),
                'options' => $this->streamTableSection($bodyHandle, 'options', 'options'),
            ];

            $this->streamTableSection($bodyHandle, 'option_product', 'option_product');

            $counts['categories'] = $this->streamHierarchicalSection(
                $bodyHandle,
                'categories',
                'categories',
                onRow: fn (array $r) => $collectMedia('categories', $r)
            );
            $counts['brands'] = $this->streamTableSection($bodyHandle, 'brands', 'brands', onRow: fn (array $r) => $collectMedia('brands', $r));
            $counts['products'] = $this->streamHierarchicalSection(
                $bodyHandle,
                'products',
                'products',
                onRow: fn (array $r) => $collectMedia('products', $r)
            );

            $this->streamTableSection($bodyHandle, 'category_product', 'category_product');
            $this->streamTableSection($bodyHandle, 'image_product', 'image_product');

            $counts['slides'] = $this->streamTableSection($bodyHandle, 'slides', 'slides', onRow: fn (array $r) => $collectMedia('slides', $r));
            $counts['settings'] = $this->streamSettingsSection($bodyHandle, $includeIntegrations, fn (array $r) => $collectMedia('settings', $r));
            $counts['home_sections'] = $this->streamTableSection(
                $bodyHandle,
                'home_sections',
                'home_sections',
                decodeJson: ['items', 'data'],
                onRow: fn (array $r) => $collectMedia('home_sections', $r)
            );

            $this->streamTableSection($bodyHandle, 'category_home_section', 'category_home_section');

            $counts['menus'] = $this->streamTableSection($bodyHandle, 'menus', 'menus');
            $counts['menu_items'] = $this->streamTableSection($bodyHandle, 'menu_items', 'menu_items');
            $counts['category_menus'] = $this->streamHierarchicalSection($bodyHandle, 'category_menus', 'category_menus');
            $counts['pages'] = $this->streamTableSection($bodyHandle, 'pages', 'pages', onRow: fn (array $r) => $collectMedia('pages', $r));
            $counts['blogs'] = $this->streamTableSection($bodyHandle, 'blogs', 'blogs', onRow: fn (array $r) => $collectMedia('blogs', $r));
            $counts['coupons'] = $this->streamTableSection($bodyHandle, 'coupons', 'coupons');
            $counts['leads'] = $this->streamTableSection($bodyHandle, 'leads', 'leads');
            $counts['landing_page_pros'] = $this->streamTableSection(
                $bodyHandle,
                'landing_page_pros',
                'landing_page_pros',
                decodeJson: ['seo', 'section_settings'],
                onRow: fn (array $r) => $collectMedia('landing_page_pros', $r)
            );

            $this->streamTableSection($bodyHandle, 'landing_page_pro_items', 'landing_page_pro_items');

            $counts['reviews'] = $this->streamTableSection($bodyHandle, 'reviews', 'reviews');

            $this->streamTableSection($bodyHandle, 'ratings', 'ratings');

            $counts['seo'] = $this->streamTableSection($bodyHandle, 'seo', 'seo', onRow: fn (array $r) => $collectMedia('seo', $r));

            $counts['users'] = $this->streamTableSection($bodyHandle, 'users', 'users', onRow: fn (array $r) => $collectMedia('users', $r));
            $counts['admins'] = $this->streamTableSection($bodyHandle, 'admins', 'admins');
            $counts['wallets'] = $this->streamTableSection($bodyHandle, 'wallets', 'wallets', decodeJson: ['meta']);
            $counts['transactions'] = $this->streamTableSection($bodyHandle, 'transactions', 'transactions', decodeJson: ['meta']);
            $counts['transfers'] = $this->streamTableSection($bodyHandle, 'transfers', 'transfers', decodeJson: ['extra']);
            $counts['reseller_affiliates'] = $this->streamTableSection($bodyHandle, 'reseller_affiliates', 'reseller_affiliates');
            $counts['affiliate_commissions'] = $this->streamTableSection($bodyHandle, 'affiliate_commissions', 'affiliate_commissions');
            $counts['investors'] = $this->streamTableSection($bodyHandle, 'investors', 'investors');
            $counts['investments'] = $this->streamTableSection($bodyHandle, 'investments', 'investments');
            $counts['investment_installments'] = $this->streamTableSection($bodyHandle, 'investment_installments', 'investment_installments');
            $counts['suppliers'] = $this->streamTableSection($bodyHandle, 'suppliers', 'suppliers');

            if ($includeOrders) {
                $counts['orders'] = $this->streamTableSection(
                    $bodyHandle,
                    'orders',
                    'orders',
                    decodeJson: ['products', 'data', 'tracking', 'courier_report'],
                    onRow: fn (array $r) => $collectMedia('orders', $r)
                );
                $counts['order_notes'] = $this->streamTableSection($bodyHandle, 'order_notes', 'order_notes');
            } else {
                $counts['orders'] = $this->writeEmptySection($bodyHandle, 'orders');
                $counts['order_notes'] = $this->writeEmptySection($bodyHandle, 'order_notes');
            }

            $expiresAt = $expiresAtTimestamp !== null && $expiresAtTimestamp > time()
                ? Carbon::createFromTimestamp($expiresAtTimestamp)
                : now()->addHours(24);

            ksort($mediaPaths);
            $copied = 0;
            $missing = 0;
            $mediaCount = 0;

            $this->writeStream($bodyHandle, '"media":[');
            $firstMedia = true;
            foreach (array_keys($mediaPaths) as $relative) {
                $local = $this->resolveLocalMediaPath($relative);
                $entry = [
                    'relative_path' => $relative,
                    'storage_path' => 'storage/'.$relative,
                    'exists' => $local !== null,
                    'size' => $local !== null ? filesize($local) : null,
                ];

                if ($local === null) {
                    $missing++;
                } elseif ($mediaRoot !== null) {
                    $destination = $mediaRoot.'/'.$relative;
                    File::ensureDirectoryExists(dirname($destination), 0755);
                    if (! copy($local, $destination)) {
                        throw new RuntimeException('Failed to copy media file: '.$relative);
                    }
                    $entry['bundled'] = true;
                    $copied++;
                } elseif ($withSignedUrls) {
                    $params = ['path' => $relative];
                    if ($grant !== '') {
                        $params['grant'] = $grant;
                    }
                    $entry['signed_url'] = URL::temporarySignedRoute(
                        'api.migration.media',
                        $expiresAt,
                        $params
                    );
                }

                if (! $firstMedia) {
                    $this->writeStream($bodyHandle, ',');
                }
                $this->writeStream($bodyHandle, json_encode($entry, self::JSON_FLAGS));
                $firstMedia = false;
                $mediaCount++;
            }
            $this->writeStream($bodyHandle, ']');
            unset($mediaPaths);

            $counts['media'] = $mediaCount;

            $meta = [
                'version' => self::BUNDLE_VERSION,
                'app_name' => (string) config('app.name'),
                'app_url' => $appUrl,
                'exported_at' => now()->toIso8601String(),
                'include_orders' => $includeOrders,
                'include_integrations' => $includeIntegrations,
                'counts' => $counts,
            ];
            if ($mediaRoot !== null) {
                $meta['media_copied'] = $copied;
                $meta['media_missing'] = $missing;
            }

            fclose($bodyHandle);
            $bodyHandle = fopen($bodyPath, 'rb');
            if ($bodyHandle === false) {
                throw new RuntimeException('Failed to re-open temporary export stream: '.$bodyPath);
            }

            $manifestHandle = fopen($manifestPath, 'wb');
            if ($manifestHandle === false) {
                throw new RuntimeException('Failed to open manifest file for writing: '.$manifestPath);
            }

            $this->writeStream($manifestHandle, '{"meta":'.json_encode($meta, self::JSON_FLAGS).',');
            if (stream_copy_to_stream($bodyHandle, $manifestHandle) === false) {
                throw new RuntimeException('Failed to write manifest body stream.');
            }
            $this->writeStream($manifestHandle, '}');

            return $meta;
        } finally {
            if (is_resource($bodyHandle)) {
                fclose($bodyHandle);
            }
            if (is_resource($manifestHandle)) {
                fclose($manifestHandle);
            }
            if (is_file($bodyPath)) {
                @unlink($bodyPath);
            }
            if ($wasLogging) {
                $connection->enableQueryLog();
            }
        }
    }

    public function resolveLocalMediaPath(string $relativePath): ?string
    {
        $clean = $this->normalizeRelativeStoragePath($relativePath);
        if ($clean === null) {
            return null;
        }

        foreach ([public_path('storage'), storage_path('app/public')] as $rootDir) {
            $root = realpath($rootDir);
            if (! $root) {
                continue;
            }
            $candidate = realpath($rootDir.'/'.$clean);
            if ($candidate && is_file($candidate) && ! is_link($candidate) && str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
                return $candidate;
            }
        }

        return null;
    }

    public function normalizeRelativeStoragePath(?string $value, ?string $appUrl = null): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $appHost = $appUrl ? parse_url($appUrl, PHP_URL_HOST) : parse_url((string) config('app.url'), PHP_URL_HOST);

        if (preg_match('~^(?:https?:)?//~i', $trimmed)) {
            $host = parse_url($trimmed, PHP_URL_HOST);
            $rawPath = (string) (parse_url($trimmed, PHP_URL_PATH) ?: '');
            if (! $host || ! $appHost || strcasecmp($host, (string) $appHost) !== 0) {
                return null;
            }
            $decodedPath = rawurldecode($rawPath);
            $trimmed = mb_check_encoding($decodedPath, 'UTF-8') ? $decodedPath : $rawPath;
        } else {
            $rawPath = (string) (parse_url($trimmed, PHP_URL_PATH) ?: $trimmed);
            $decodedPath = rawurldecode($rawPath);
            $trimmed = mb_check_encoding($decodedPath, 'UTF-8') ? $decodedPath : $rawPath;
        }

        $trimmed = ltrim($trimmed, '/');
        if (str_starts_with($trimmed, 'storage/')) {
            $trimmed = substr($trimmed, strlen('storage/'));
        }

        if ($trimmed === '' || ! mb_check_encoding($trimmed, 'UTF-8') || str_contains($trimmed, '..') || str_contains($trimmed, '\\') || str_contains($trimmed, "\0")) {
            return null;
        }

        return $trimmed;
    }

    private function tableExists(string $table): bool
    {
        return Schema::hasTable($table);
    }

    private function hierarchicalQuery(string $table): Builder
    {
        return DB::table($table)
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('parent_id')
            ->orderBy('id');
    }

    /**
     * @param  list<string>  $decodeJson
     * @return array<string, mixed>
     */
    private function decodeRow(object $row, array $decodeJson = []): array
    {
        $data = (array) $row;
        foreach ($decodeJson as $column) {
            if (array_key_exists($column, $data) && is_string($data[$column])) {
                $decoded = json_decode($data[$column], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $data[$column] = $decoded;
                }
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeSettingRow(object $row, bool $includeIntegrations): ?array
    {
        $data = $this->decodeRow($row, ['value']);
        $name = (string) ($data['name'] ?? '');

        if ($name === '' || str_starts_with($name, 'starter_content_') || str_starts_with($name, 'campaign_import_')) {
            return null;
        }

        if (! $includeIntegrations && in_array($name, self::INTEGRATION_SETTING_KEYS, true)) {
            return null;
        }

        return $data;
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $decodeJson
     */
    private function streamTableSection($handle, string $key, string $table, array $decodeJson = [], ?callable $onRow = null): int
    {
        if (! $this->tableExists($table)) {
            return $this->writeEmptySection($handle, $key);
        }

        $this->writeStream($handle, json_encode($key, self::JSON_FLAGS).':[');
        $count = 0;
        $first = true;

        DB::table($table)
            ->chunkById(self::CHUNK_SIZE, function ($rows) use ($handle, $decodeJson, $onRow, &$count, &$first): void {
                foreach ($rows as $row) {
                    $this->writeStreamedRow($handle, $this->decodeRow($row, $decodeJson), $first, $count, $onRow);
                }
            });

        $this->writeStream($handle, '],');

        return $count;
    }

    /**
     * @param  resource  $handle
     */
    private function streamHierarchicalSection($handle, string $key, string $table, ?callable $onRow = null): int
    {
        if (! $this->tableExists($table)) {
            return $this->writeEmptySection($handle, $key);
        }

        $this->writeStream($handle, json_encode($key, self::JSON_FLAGS).':[');
        $count = 0;
        $first = true;
        $offset = 0;

        while (true) {
            $rows = $this->hierarchicalQuery($table)
                ->limit(self::CHUNK_SIZE)
                ->offset($offset)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $this->writeStreamedRow($handle, (array) $row, $first, $count, $onRow);
            }

            if ($rows->count() < self::CHUNK_SIZE) {
                break;
            }

            $offset += self::CHUNK_SIZE;
        }

        $this->writeStream($handle, '],');

        return $count;
    }

    /**
     * @param  resource  $handle
     */
    private function streamSettingsSection($handle, bool $includeIntegrations, ?callable $onRow = null): int
    {
        if (! $this->tableExists('settings')) {
            return $this->writeEmptySection($handle, 'settings');
        }

        $this->writeStream($handle, '"settings":[');
        $count = 0;
        $first = true;

        DB::table('settings')
            ->chunkById(self::CHUNK_SIZE, function ($rows) use ($handle, $includeIntegrations, $onRow, &$count, &$first): void {
                foreach ($rows as $row) {
                    $data = $this->normalizeSettingRow($row, $includeIntegrations);
                    if ($data === null) {
                        continue;
                    }
                    $this->writeStreamedRow($handle, $data, $first, $count, $onRow);
                }
            });

        $this->writeStream($handle, '],');

        return $count;
    }

    /**
     * @param  resource  $handle
     * @param  array<string, mixed>  $data
     */
    private function writeStreamedRow($handle, array $data, bool &$first, int &$count, ?callable $onRow = null): void
    {
        if ($onRow !== null) {
            $onRow($data);
        }
        if (! $first) {
            $this->writeStream($handle, ',');
        }
        $this->writeStream($handle, json_encode($data, self::JSON_FLAGS));
        $first = false;
        $count++;
    }

    /**
     * @param  resource  $handle
     */
    private function writeEmptySection($handle, string $key): int
    {
        $this->writeStream($handle, json_encode($key, self::JSON_FLAGS).':[],');

        return 0;
    }

    /**
     * @param  resource  $handle
     */
    private function writeStream($handle, string $chunk): void
    {
        $written = fwrite($handle, $chunk);
        if ($written === false || $written !== strlen($chunk)) {
            throw new RuntimeException('Failed to write export stream.');
        }
    }

    /**
     * @param  list<string>  $decodeJson
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, array $decodeJson = []): array
    {
        if (! $this->tableExists($table)) {
            return [];
        }

        return DB::table($table)
            ->orderBy('id')
            ->get()
            ->map(fn ($row): array => $this->decodeRow($row, $decodeJson))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function exportSettings(bool $includeIntegrations): array
    {
        if (! $this->tableExists('settings')) {
            return [];
        }

        return DB::table('settings')
            ->orderBy('id')
            ->get()
            ->map(fn ($row): ?array => $this->normalizeSettingRow($row, $includeIntegrations))
            ->filter(fn (?array $row): bool => $row !== null)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  callable(string): void  $onNormalizedPath
     */
    private function extractMediaFromRow(string $section, array $row, string $appUrl, callable $onNormalizedPath): void
    {
        $addPath = function (?string $candidate) use ($onNormalizedPath, $appUrl): void {
            $relative = $this->normalizeRelativeStoragePath($candidate, $appUrl);
            if ($relative !== null) {
                $onNormalizedPath($relative);
            }
        };

        $scanHtmlOrText = function (?string $text) use ($addPath, $appUrl): void {
            if (! is_string($text) || $text === '') {
                return;
            }
            if (preg_match_all('~(?:'.preg_quote($appUrl, '~').')?/storage/([^\s"\'<>\\\\)]+)~i', $text, $matches)) {
                foreach ($matches[1] as $match) {
                    $addPath('storage/'.$match);
                }
            }
        };

        match ($section) {
            'images' => $addPath($row['path'] ?? null),
            'slides' => (function () use ($row, $addPath): void {
                $addPath($row['desktop_src'] ?? null);
                $addPath($row['mobile_src'] ?? null);
            })(),
            'settings' => (function () use ($row, $addPath): void {
                $name = (string) ($row['name'] ?? '');
                $val = $row['value'] ?? null;
                if ($name === 'logo' && is_array($val)) {
                    foreach (['desktop', 'mobile', 'login', 'favicon'] as $slot) {
                        $addPath(is_string($val[$slot] ?? null) ? $val[$slot] : null);
                    }
                } elseif ($name === 'company' && is_array($val)) {
                    $addPath(is_string($val['seo_image'] ?? null) ? $val['seo_image'] : null);
                }
            })(),
            'products' => (function () use ($row, $addPath, $scanHtmlOrText): void {
                $addPath(is_string($row['desc_img'] ?? null) ? $row['desc_img'] : null);
                $scanHtmlOrText($row['description'] ?? null);
                $scanHtmlOrText($row['short_description'] ?? null);
                $scanHtmlOrText($row['delivery_text'] ?? null);
            })(),
            'categories', 'brands', 'home_sections', 'pages' => $scanHtmlOrText($row['content'] ?? null),
            'blogs' => (function () use ($row, $addPath, $scanHtmlOrText): void {
                $addPath(is_string($row['image'] ?? null) ? $row['image'] : null);
                $scanHtmlOrText($row['content'] ?? null);
            })(),
            'landing_page_pros' => (function () use ($row, $scanHtmlOrText): void {
                $json = json_encode($row['section_settings'] ?? [], JSON_UNESCAPED_SLASHES);
                if (is_string($json)) {
                    $scanHtmlOrText($json);
                }
            })(),
            'seo' => $addPath(is_string($row['image'] ?? null) ? $row['image'] : null),
            'users' => $addPath(is_string($row['logo'] ?? null) ? $row['logo'] : null),
            'orders' => (function () use ($row, $addPath): void {
                foreach ((array) ($row['products'] ?? []) as $item) {
                    if (is_array($item)) {
                        $addPath(is_string($item['image'] ?? null) ? $item['image'] : null);
                    }
                }
            })(),
            default => null,
        };
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $datasets
     * @return list<array<string, mixed>>
     */
    private function collectMedia(array $datasets, string $appUrl, bool $withSignedUrls, string $grant = '', ?int $expiresAtTimestamp = null): array
    {
        $paths = [];
        $addPath = function (string $relative) use (&$paths): void {
            $paths[$relative] = true;
        };

        foreach ($datasets as $section => $rows) {
            foreach ($rows as $row) {
                $this->extractMediaFromRow($section, $row, $appUrl, $addPath);
            }
        }

        $expiresAt = $expiresAtTimestamp !== null && $expiresAtTimestamp > time()
            ? Carbon::createFromTimestamp($expiresAtTimestamp)
            : now()->addHours(24);
        $media = [];
        ksort($paths);

        foreach (array_keys($paths) as $relative) {
            $local = $this->resolveLocalMediaPath($relative);
            $entry = [
                'relative_path' => $relative,
                'storage_path' => 'storage/'.$relative,
                'exists' => $local !== null,
                'size' => $local !== null ? filesize($local) : null,
            ];
            if ($withSignedUrls && $local !== null) {
                $params = ['path' => $relative];
                if ($grant !== '') {
                    $params['grant'] = $grant;
                }
                $entry['signed_url'] = URL::temporarySignedRoute(
                    'api.migration.media',
                    $expiresAt,
                    $params
                );
            }
            $media[] = $entry;
        }

        return $media;
    }

    /**
     * @return list<array{hash: string, expires_at: int}>
     */
    private function readGrants(): array
    {
        $path = storage_path('app/hotashkom-migration-grants.json');
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  list<array{hash: string, expires_at: int}>  $grants
     */
    private function writeGrants(array $grants): void
    {
        $path = storage_path('app/hotashkom-migration-grants.json');
        File::ensureDirectoryExists(dirname($path), 0755);
        file_put_contents(
            $path,
            json_encode($grants, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            LOCK_EX
        );
    }
}
