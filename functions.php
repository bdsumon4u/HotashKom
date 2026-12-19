<?php

use App\Http\Controllers\PageController;
use App\Http\Middleware\ShortKodeMiddleware;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomeSection;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Slide;
use App\Services\UtmTrackingService;
use Azmolla\Shoppingcart\Cart as CartInstance;
use Azmolla\Shoppingcart\CartItem;
use Azmolla\Shoppingcart\Facades\Cart;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

if (! function_exists('cacheMemo')) {
    function cacheMemo(): CacheManager|CacheRepository
    {
        if (config('cache.memo')) {
            return cache()->memo();
        }

        return cache();
    }
}

if (! function_exists('cacheSupportsTags')) {
    function cacheSupportsTags(): bool
    {
        try {
            $store = cache()->getStore();

            return $store instanceof TaggableStore;
        } catch (Throwable) {
            return false;
        }
    }
}

if (! function_exists('cacheNamespaceVersion')) {
    function cacheNamespaceVersion(string $namespace): int
    {
        $key = 'cache_namespaces:'.$namespace;
        $version = cache()->get($key);

        if (! $version) {
            $version = 1;
            cache()->forever($key, $version);
        }

        return (int) $version;
    }
}

if (! function_exists('bumpCacheNamespace')) {
    function bumpCacheNamespace(string $namespace): void
    {
        $key = 'cache_namespaces:'.$namespace;

        if (cache()->has($key) && method_exists(cache(), 'increment')) {
            cache()->increment($key);

            return;
        }

        cache()->forever($key, cacheNamespaceVersion($namespace) + 1);
    }
}

if (! function_exists('cacheNamespaceKey')) {
    function cacheNamespaceKey(string $key, string $namespace): string
    {
        $version = cacheNamespaceVersion($namespace);

        return $namespace.':v'.$version.':'.$key;
    }
}

if (! function_exists('cacheRememberNamespaced')) {
    function cacheRememberNamespaced(string $namespace, string $key, DateTimeInterface|int|null $ttl, callable $callback): mixed
    {
        if (cacheSupportsTags()) {
            return cache()->tags($namespace)->remember($key, $ttl, $callback);
        }

        return cacheMemo()->remember(cacheNamespaceKey($key, $namespace), $ttl, $callback);
    }
}

if (! function_exists('cacheRememberForeverNamespaced')) {
    function cacheRememberForeverNamespaced(string $namespace, string $key, callable $callback): mixed
    {
        if (cacheSupportsTags()) {
            return cache()->tags($namespace)->rememberForever($key, $callback);
        }

        return cacheMemo()->rememberForever(cacheNamespaceKey($key, $namespace), $callback);
    }
}

if (! function_exists('cacheFlexibleNamespaced')) {
    /**
     * Cache with stale-while-revalidate strategy using namespaced keys.
     *
     * @param  string  $namespace  Cache namespace for invalidation
     * @param  string  $key  Cache key
     * @param  array{fresh: int, stale: int}|array{0: int, 1: int}  $ttl  Array with 'fresh' and 'stale' durations in seconds, or [fresh, stale] numeric array
     * @param  callable  $callback  Callback to generate cache data
     */
    function cacheFlexibleNamespaced(string $namespace, string $key, array $ttl, callable $callback): mixed
    {
        $cacheKey = cacheNamespaceKey($key, $namespace);

        // Convert associative array to numeric array if needed
        // Laravel's flexible() expects [fresh, stale] format
        if (isset($ttl['fresh']) && isset($ttl['stale'])) {
            $ttl = [$ttl['fresh'], $ttl['stale']];
        }

        if (cacheSupportsTags()) {
            return cache()->tags($namespace)->flexible($key, $ttl, $callback);
        }

        return cacheMemo()->flexible($cacheKey, $ttl, $callback);
    }
}

if (! function_exists('cacheInvalidateNamespace')) {
    function cacheInvalidateNamespace(string $namespace): void
    {
        if (cacheSupportsTags()) {
            cache()->tags($namespace)->flush();

            return;
        }

        bumpCacheNamespace($namespace);
    }
}

if (! function_exists('slides')) {
    function slides()
    {
        return cacheMemo()->rememberForever('slides', function () {
            return Slide::whereIsActive(1)->get([
                'id', 'title', 'text', 'mobile_src', 'desktop_src', 'btn_name', 'btn_href',
            ]);
        });
    }
}

if (! function_exists('sections')) {
    function sections()
    {
        return cacheMemo()->rememberForever('homesections', function () {
            return HomeSection::orderBy('order', 'asc')->get();
        });
    }
}

if (! function_exists('categories')) {
    function categories()
    {
        return cacheMemo()->remember('categories:carousel', now()->addHours(12), function () {
            // Load categories with images only
            $categoriesWithImages = Category::with('image')
                ->where('is_enabled', true)
                ->whereHas('image') // Only categories that have images
                ->inRandomOrder()
                ->get();

            // Load categories without images — only fetch 1 thumbnail per product, not all images
            $categoriesWithoutImages = Category::with('products.thumbnail')
                ->where('is_enabled', true)
                ->whereDoesntHave('image') // Only categories without images
                ->inRandomOrder()
                ->get();

            // Merge the two collections and map for final processing
            $categories = $categoriesWithImages->merge($categoriesWithoutImages);

            return $categories->map(function ($category) {
                if ($category->relationLoaded('image')) {
                    $image = $category->image;
                } else {
                    // Flatten the thumbnail collections (each product has at most 1)
                    $image = $category->products->flatMap->thumbnail->first();
                }

                // Set the image_src property with a fallback placeholder
                $category->image_src = cdn($image->src ?? 'https://placehold.co/600x600?text=No+Product');

                return $category;
            });
        });
    }
}

if (! function_exists('brands')) {
    function brands()
    {
        return cacheMemo()->remember('brands:carousel', now()->addHours(12), function () {
            // Load brands with images only
            $brandsWithImages = Brand::with('image')
                ->where('is_enabled', true)
                ->whereHas('image') // Only brands that have images
                ->inRandomOrder()
                ->get();

            // Load brands without images — only fetch 1 thumbnail per product, not all images
            $brandsWithoutImages = Brand::with('products.thumbnail')
                ->where('is_enabled', true)
                ->whereDoesntHave('image') // Only brands without images
                ->inRandomOrder()
                ->get();

            // Merge the two collections and map for final processing
            $brands = $brandsWithImages->merge($brandsWithoutImages);

            return $brands->map(function ($brand) {
                if ($brand->relationLoaded('image')) {
                    $image = $brand->image;
                } else {
                    // Flatten the thumbnail collections (each product has at most 1)
                    $image = $brand->products->flatMap->thumbnail->first();
                }

                // Set the image_src property with a fallback placeholder
                $brand->image_src = cdn($image->src ?? 'https://placehold.co/600x600?text=No+Product');

                return $brand;
            });
        });
    }
}

if (! function_exists('pageRoutes')) {
    function pageRoutes()
    {
        try {
            if (Schema::hasTable((new Page)->getTable())) {
                $slugs = Page::query()->pluck('slug')->filter()->unique()->implode('|');
                Route::get('{page:slug}', PageController::class)
                    ->where('page', $slugs !== '' ? 'test-page|'.$slugs : 'test-page')
                    ->middleware(ShortKodeMiddleware::class)
                    ->name('page');
            }
        } catch (Throwable $th) {
            // throw $th;
        }
    }
}

if (! function_exists('setting')) {
    function setting($name, $default = null)
    {
        return Setting::array()[$name] ?? $default;
    }
}

if (! function_exists('theMoney')) {
    function theMoney($amount, $decimals = 0, $currency = 'TK')
    {
        // Ensure amount is numeric to prevent number_format errors
        if (! is_numeric($amount)) {
            $amount = (float) ($amount ?? 0);
        }

        return $currency.'&nbsp;<span>'.number_format($amount, (int) ($decimals ?? 0)).'</span>';
    }
}

function customer_info(?Order $order = null)
{
    $order = $order ?? new Order([
        'name' => 'Guest User',
        'email' => '',
        'address' => '',
        'phone' => '',
        'user_id' => 0,
    ]);

    return [
        'name' => $order->name,
        'email' => $order->email,
        'address' => $order->address,
        'country' => 'Bangladesh',
        'state' => 'N/A',
        'city' => 'N/A',
        'postal_code' => 'N/A',
        'phone' => $order->phone,
        'user_id' => $order->user_id,
        'first_name' => explode(' ', $order->name, 2)[0] ?? '',
        'last_name' => explode(' ', $order->name, 2)[1] ?? '',
    ];
}

function bytesToHuman($bytes)
{
    $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];

    for ($i = 0; $bytes > 1024; $i++) {
        $bytes /= 1024;
    }

    return round($bytes, 2).' '.$units[$i];
}

function hasErr($errors, $params)
{
    foreach (explode('|', $params) as $param) {
        if ($errors->has($param)) {
            return true;
        }
    }

    return false;
}

function genSKU($repeat = 5, $length = null)
{
    $sku = null;
    $length = $length ?: mt_rand(6, 10);
    $charset = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $multiplier = ceil($length / strlen($charset));
    // Generate SKU
    if (--$repeat) {
        $sku = substr(str_shuffle(str_repeat($charset, $multiplier)), 1, $length);
        Product::where('sku', $sku)->count() && genSKU($repeat);
    }

    return $sku;
}

function couriers()
{
    return array_filter([
        'Pathao',
        config('redx.enabled') ? 'Redx' : null,
        'SteadFast',
        config('paperfly.enabled') ? 'Paperfly' : null,
        'Other',
    ]);
}

function cdn(?string $url, int $w = 150, int $h = 150)
{
    if (! $url) {
        return asset('https://placehold.co/600x600?text=No+Image');
    }

    if (parse_url($url, PHP_URL_HOST) == 'placehold.co') {
        return $url;
    }

    if ($username = config('services.gumlet.username')) {
        return str_replace(request()->getHost(), $username.'.gumlet.io', $url).'?fit=resize&w='.$w.'&h='.$h;
    }

    if ($username = config('services.cloudinary.username')) {
        return 'https://res.cloudinary.com/'.$username.'/image/fetch/w_'.$w.',h_'.$h.',c_thumb/f_webp/'.asset($url);
    }

    if ($username = config('services.imagekit.username')) {
        return str_replace(request()->getHost(), 'ik.imagekit.io/'.$username, $url).'??tr=w-'.$w.',h-'.$h;
    }

    return asset($url);
}

if (! function_exists('storage_key')) {
    function storage_key(?string $path, ?string $assetUrl = null): ?string
    {
        if (! $path) {
            return null;
        }

        if (preg_match('~^(?:https?:)?//~i', $path)) {
            $assetUrl ??= config('filesystems.disks.r2.url');
            $host = parse_url($path, PHP_URL_HOST);
            $urlPath = parse_url($path, PHP_URL_PATH) ?: '';
            $prefix = rtrim(parse_url($assetUrl ?: '', PHP_URL_PATH) ?: '', '/').'/';

            if ($host && strcasecmp($host, (string) parse_url($assetUrl ?: '', PHP_URL_HOST)) === 0 && str_starts_with($urlPath, $prefix)) {
                $path = substr($urlPath, strlen($prefix));
            } elseif ($host && str_starts_with($urlPath, '/storage/') && (
                strcasecmp($host, (string) parse_url(config('app.url'), PHP_URL_HOST)) === 0 ||
                strcasecmp($host, (string) parse_url(config('app.oninda_url') ?: '', PHP_URL_HOST)) === 0
            )) {
                $path = substr($urlPath, strlen('/storage/'));
            } else {
                return null;
            }
        } else {
            $path = ltrim($path, '/');
            if (str_starts_with($path, 'storage/')) {
                $path = substr($path, strlen('storage/'));
            }
        }

        $path = rawurldecode($path);

        return $path === '' || str_contains($path, '://') || preg_match('~(?:^|/)\.\.?(?:/|$)|[\\\\\x00-\x1F\x7F]~', $path)
            ? null
            : $path;
    }
}

if (! function_exists('storage_url')) {
    function storage_url(?string $path, ?string $assetUrl = null): ?string
    {
        if (! $path) {
            return null;
        }

        if (! $assetUrl && isReseller() && str_contains($path, '/storage/')) {
            $masterHost = parse_url(config('app.oninda_url') ?: '', PHP_URL_HOST);
            $host = parse_url($path, PHP_URL_HOST);
            if ($masterHost && $host && strcasecmp($host, $masterHost) === 0) {
                $assetUrl = config('app.oninda_asset_url');
            }
        }

        $key = storage_key($path, $assetUrl);
        if ($key === null) {
            return preg_match('~^(?:https?:)?//~i', $path) ? $path : null;
        }

        $encoded = implode('/', array_map(rawurlencode(...), explode('/', $key)));

        return $assetUrl
            ? rtrim($assetUrl, '/').'/'.$encoded
            : Storage::disk(config('filesystems.default'))->url($encoded);
    }
}

if (! function_exists('delete_storage_file')) {
    function delete_storage_file(?string $path): bool
    {
        $key = storage_key($path);

        return $key !== null && Storage::disk(config('filesystems.default'))->delete($key);
    }
}

if (! function_exists('storage_content')) {
    function storage_content(?string $html): string
    {
        return preg_replace_callback(
            '~(<(?:img|source|video)\b[^>]*?\b(?:src|poster)\s*=\s*)([\"\'])(.*?)\2~is',
            function (array $matches): string {
                $path = html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (! preg_match('~^(?:https?:)?//|^/?storage/|^/?uploads/~i', $path)) {
                    return $matches[0];
                }

                $url = storage_url($path);

                return $matches[1].$matches[2].htmlspecialchars($url ?? $path, ENT_QUOTES, 'UTF-8').$matches[2];
            },
            $html ?? '',
        ) ?? ($html ?? '');
    }
}

if (! function_exists('cdnAsset')) {
    /**
     * Get CDN URL for an asset if CDN is enabled, otherwise return local asset.
     *
     * @param  string  $assetName  The asset name (e.g., 'jquery', 'bootstrap.css')
     * @param  string  $fallback  Fallback local asset path if CDN is disabled
     */
    function cdnAsset(string $assetName, string $fallback): string
    {
        if (! config('cdn.enabled', true)) {
            return asset($fallback);
        }

        $cdnConfig = config('cdn.assets', []);
        $provider = config('cdn.provider', 'jsdelivr');

        // Handle assets with separate CSS/JS (e.g., 'bootstrap.css', 'bootstrap.js', 'fontawesome.css', 'datatables.js-bootstrap5')
        if (str_contains($assetName, '.')) {
            $parts = explode('.', $assetName, 2);
            $name = $parts[0];
            $type = $parts[1];
            $asset = $cdnConfig[$name] ?? null;

            // Handle special cases like 'datatables.js-bootstrap5'
            if (str_contains($type, '-')) {
                [$jsType, $variant] = explode('-', $type, 2);
                if ($asset && isset($asset["{$jsType}-{$variant}"][$provider])) {
                    return $asset["{$jsType}-{$variant}"][$provider];
                }
            }

            if ($asset && isset($asset[$type][$provider])) {
                return $asset[$type][$provider];
            }
        } else {
            // Handle simple assets (e.g., 'jquery', 'svg4everybody')
            $asset = $cdnConfig[$assetName] ?? null;

            if ($asset) {
                // Check if it has a direct URL for the provider (for simple assets like jquery)
                if (isset($asset[$provider])) {
                    return $asset[$provider];
                }

                // Check if it has a 'js' key (for JS-only assets)
                if (isset($asset['js'][$provider])) {
                    return $asset['js'][$provider];
                }

                // Check if it has a 'css' key (for CSS-only assets)
                if (isset($asset['css'][$provider])) {
                    return $asset['css'][$provider];
                }
            }
        }

        // Fallback to local asset if CDN asset not found
        return asset($fallback);
    }
}

if (! function_exists('versionedAsset')) {
    /**
     * Get versioned asset URL for cache busting.
     */
    function versionedAsset(string $path, ?bool $secure = null): string
    {
        $shouldUseSecure = $secure;

        if ($shouldUseSecure === null) {
            $request = request();

            $shouldUseSecure = $request->isSecure()
                || str_contains(strtolower((string) $request->header('X-Forwarded-Proto')), 'https')
                || str_starts_with((string) config('app.url', ''), 'https://');
        }

        $url = asset($path, $shouldUseSecure);
        $version = config('app.asset_version', '1.0.0');

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$version;
    }
}

function longCookie($field, $value)
{
    if (isOninda() && config('app.resell')) {
        return;
    }

    if ($value) {
        Cookie::queue(Cookie::make($field, $value, 10 * 365 * 24 * 60)); // 10 years
    }
}

function orderNowIsOnetime(): bool
{
    return (bool) (setting('show_option')->ordernow_is_onetime ?? true);
}

function resolveShoppingCartInstance(string $instance): string
{
    return $instance === 'kart' && ! orderNowIsOnetime() ? 'default' : $instance;
}

function checkoutCart(): CartInstance
{
    if (orderNowIsOnetime() && session('kart') !== 'kart' && Cart::instance('default')->count() === 0 && Cart::instance('kart')->count() > 0) {
        session(['kart' => 'kart']);
    }

    return cart();
}

function cart($id = null): CartInstance|CartItem|null
{
    $instance = resolveShoppingCartInstance(session('kart', 'default'));
    if ($instance !== session('kart', 'default')) {
        session(['kart' => $instance]);
    }

    if ($instance === 'default' && Cart::instance('default')->count() === 0) {
        if (orderNowIsOnetime() && Cart::instance('kart')->count() > 0) {
            $instance = 'kart';
            session(['kart' => 'kart']);
        } elseif (Cart::instance('landing')->count() > 0) {
            $instance = 'landing';
            session(['kart' => 'landing']);
        }
    }

    $cart = Cart::instance($instance);

    if (! $id) {
        return $cart;
    }

    return $cart->content()->first(fn ($item) => $item->id == $id);
}

function storeOrUpdateCart($phone = null, $name = '', $address = null)
{
    if (isOninda() && config('app.resell')) {
        return;
    }

    if (! $phone = $phone ?? Cookie::get('phone', '')) {
        return;
    }

    $address = $address ?? Cookie::get('address');

    if (Str::startsWith($phone, '01')) {
        $phone = '+88'.$phone;
    } elseif (Str::startsWith($phone, '1')) {
        $phone = '+880'.$phone;
    }

    if (strlen($phone) != 14) {
        return;
    }

    $content = cart()->content()->mapWithKeys(fn ($item) => [$item->options->parent_id => $item]);

    if ($content->isEmpty()) {
        return;
    }

    $currentIdentifier = session()->getId();
    $instance = 'default';

    $utmData = app(UtmTrackingService::class)->getUtmData();
    $tracking = ! empty($utmData) ? ['utm' => $utmData] : null;

    // Check if cart exists with current session identifier
    $existingCart = DB::table('shopping_cart')
        ->where('identifier', $currentIdentifier)
        ->where('instance', $instance)
        ->first();

    if ($existingCart) {
        // Update the existing cart with current session - merge content and update details
        $mergedContent = $content->union(unserialize($existingCart->content));
        $existingTracking = is_string($existingCart->tracking ?? null) ? json_decode($existingCart->tracking, true) : ($existingCart->tracking ?? []);
        $finalTracking = array_merge($existingTracking ?: [], $tracking ?: []);

        $updateData = [
            'name' => Cookie::get('name', $name),
            'phone' => $phone,
            'address' => $address,
            'content' => serialize($mergedContent),
            'updated_at' => now(),
        ];
        if (! empty($finalTracking)) {
            $updateData['tracking'] = json_encode($finalTracking);
        }

        DB::table('shopping_cart')
            ->where('identifier', $currentIdentifier)
            ->where('instance', $instance)
            ->update($updateData);

        // Clean up any other carts with the same phone number to avoid duplicates
        DB::table('shopping_cart')
            ->where('phone', $phone)
            ->where('instance', $instance)
            ->where('identifier', '!=', $currentIdentifier)
            ->delete();

        return;
    }

    // Check if cart with same phone exists (from previous session)
    $phoneCart = DB::table('shopping_cart')
        ->where('phone', $phone)
        ->where('instance', $instance)
        ->first();

    if ($phoneCart) {
        // Merge with existing phone cart and delete the old one
        $mergedContent = $content->union(unserialize($phoneCart->content));
        $phoneCartTracking = is_string($phoneCart->tracking ?? null) ? json_decode($phoneCart->tracking, true) : ($phoneCart->tracking ?? []);
        $finalTracking = array_merge($phoneCartTracking ?: [], $tracking ?: []);

        // Delete old cart with different identifier
        DB::table('shopping_cart')
            ->where('phone', $phone)
            ->where('instance', $instance)
            ->delete();
    } else {
        // Use current cart content if no phone cart exists
        $mergedContent = $content;
        $finalTracking = $tracking;
    }

    // Create or update cart with current session identifier
    $conditions = [
        'identifier' => $currentIdentifier,
        'instance' => $instance,
    ];

    $insertOrUpdatePayload = [
        'name' => Cookie::get('name', $name),
        'phone' => $phone,
        'address' => $address,
        'content' => serialize($mergedContent),
        'updated_at' => now(),
    ];
    if (! empty($finalTracking)) {
        $insertOrUpdatePayload['tracking'] = json_encode($finalTracking);
    }

    DB::table('shopping_cart')
        ->updateOrInsert(
            $conditions,
            $insertOrUpdatePayload
        );
}

function deleteOrUpdateCart()
{
    if (isOninda() && config('app.resell')) {
        return;
    }

    $phone = Cookie::get('phone', '');
    $content = cart()->content()->mapWithKeys(fn ($item) => [$item->options->parent_id => $item]);

    if (Str::startsWith($phone, '01')) {
        $phone = '+88'.$phone;
    } elseif (Str::startsWith($phone, '1')) {
        $phone = '+880'.$phone;
    }

    if (strlen($phone) != 14) {
        return;
    }

    $currentIdentifier = session()->getId();
    $instance = 'default';

    $utmData = app(UtmTrackingService::class)->getUtmData();
    $tracking = ! empty($utmData) ? ['utm' => $utmData] : null;

    // Check if cart exists with current session identifier
    $existingCart = DB::table('shopping_cart')
        ->where('identifier', $currentIdentifier)
        ->where('instance', $instance)
        ->first();

    if ($existingCart) {
        $remainingContent = unserialize($existingCart->content)->diffKeys($content);
        if ($remainingContent->isEmpty()) {
            DB::table('shopping_cart')
                ->where('identifier', $currentIdentifier)
                ->where('instance', $instance)
                ->delete();

            return;
        }
        $existingTracking = is_string($existingCart->tracking ?? null) ? json_decode($existingCart->tracking, true) : ($existingCart->tracking ?? []);
        $finalTracking = array_merge($existingTracking ?: [], $tracking ?: []);

        $updateData = [
            'name' => Cookie::get('name'),
            'phone' => $phone,
            'content' => serialize($remainingContent),
            'updated_at' => now(),
        ];
        if (! empty($finalTracking)) {
            $updateData['tracking'] = json_encode($finalTracking);
        }

        DB::table('shopping_cart')
            ->where('identifier', $currentIdentifier)
            ->where('instance', $instance)
            ->update($updateData);

        return;
    }

    // Check if cart with same phone exists (from previous session)
    $phoneCart = DB::table('shopping_cart')
        ->where('phone', $phone)
        ->where('instance', $instance)
        ->first();

    if ($phoneCart) {
        $remainingContent = unserialize($phoneCart->content)->diffKeys($content);
        if ($remainingContent->isEmpty()) {
            DB::table('shopping_cart')
                ->where('phone', $phone)
                ->where('instance', $instance)
                ->delete();

            return;
        }
        $phoneCartTracking = is_string($phoneCart->tracking ?? null) ? json_decode($phoneCart->tracking, true) : ($phoneCart->tracking ?? []);
        $finalTracking = array_merge($phoneCartTracking ?: [], $tracking ?: []);

        // Delete old cart and create new one with current session
        DB::table('shopping_cart')
            ->where('phone', $phone)
            ->where('instance', $instance)
            ->delete();

        $insertData = [
            'name' => Cookie::get('name'),
            'phone' => $phone,
            'instance' => $instance,
            'identifier' => $currentIdentifier,
            'content' => serialize($remainingContent),
            'updated_at' => now(),
        ];
        if (! empty($finalTracking)) {
            $insertData['tracking'] = json_encode($finalTracking);
        }

        DB::table('shopping_cart')
            ->insert($insertData);

        return;
    }

    // No existing cart with phone or current session, create new one
    if (! $content->isEmpty()) {
        $insertData = [
            'name' => Cookie::get('name'),
            'phone' => $phone,
            'instance' => $instance,
            'identifier' => $currentIdentifier,
            'content' => serialize($content),
            'updated_at' => now(),
        ];
        if (! empty($tracking)) {
            $insertData['tracking'] = json_encode($tracking);
        }

        DB::table('shopping_cart')
            ->insert($insertData);
    }
}

function isOninda(): bool
{
    return (bool) config('app.oninda');
}

function isGbazTheme(): bool
{
    return config('app.theme') === 'gbaz';
}

function isReseller(): bool
{
    if (config('app.reseller') === false) {
        return false;
    }

    static $reseller = null;
    if ($reseller === null) {
        $reseller = (bool) config('app.oninda_url');
    }

    return $reseller;
}

function without88(string $phone): string
{
    return str_replace('+88', '', $phone);
}

if (! function_exists('fix_youtube_embeds')) {
    function fix_youtube_embeds(?string $html): string
    {
        if (empty($html) || ! str_contains($html, 'iframe')) {
            return (string) $html;
        }

        return preg_replace_callback('/<iframe\s+([^>]*src=["\'][^"\']*(?:youtube\.com|youtube-nocookie\.com|youtu\.be)[^"\']*["\'][^>]*)>/i', function ($matches) {
            $attributes = $matches[1];

            if (preg_match('/allow=["\']([^"\']*)["\']/i', $attributes, $allowMatch)) {
                $allowVal = $allowMatch[1];
                if (! str_contains($allowVal, 'autoplay')) {
                    $newAllow = 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; '.$allowVal.'"';
                    $attributes = preg_replace('/allow=["\'][^"\']*["\']/i', $newAllow, $attributes);
                }
            } else {
                $attributes .= ' allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"';
            }

            if (! preg_match('/referrerpolicy=/i', $attributes)) {
                $attributes .= ' referrerpolicy="strict-origin-when-cross-origin"';
            }

            if (! preg_match('/allowfullscreen/i', $attributes)) {
                $attributes .= ' allowfullscreen';
            }

            if (! preg_match('/style=/i', $attributes)) {
                $attributes .= ' style="width: 100%; aspect-ratio: 16/9; max-width: 100%; border: 0;"';
            }

            return '<iframe '.$attributes.'>';
        }, $html);
    }
}
