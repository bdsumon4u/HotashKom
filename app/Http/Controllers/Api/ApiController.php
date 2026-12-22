<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Pathao\Facade\Pathao;
use App\Traits\HasProductFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class ApiController extends Controller
{
    use HasProductFilters;

    public function menus()
    {
        return cacheMemo()->remember('menus', now()->addMinute(), fn () => Menu::all()->mapWithKeys(fn ($menu): array => [$menu->slug => $menu->menuItems]));
    }

    public function searchSuggestions(Request $request)
    {
        return Product::search($request->get('query', $request->get('q', '')), fn ($query) => $query->whereNull('parent_id')->whereIsActive(1))
            ->take($request->get('limit', 5))->get()->transform(fn ($product): array => array_merge($product->toArray(), [
                'images' => $product->images->pluck('src')->toArray(),
                'thumbnail' => $product->base_image ? asset($product->base_image->src) : null,
                'price' => $product->selling_price,
                'compareAtPrice' => $product->price,
                'badges' => [],
                'brand' => [],
                'categories' => [],
                'reviews' => 0,
                'rating' => 0,
                'attributes' => [],
                'availability' => $product->should_track && ! Product::allowsOverselling() ? max(0, $product->stock_count) : 'In Stock',
            ]));
    }

    public function page(Page $page)
    {
        return $page->toArray();
    }

    public function slides()
    {
        return slides()->transform(fn ($slide): array => $slide->only(['title', 'text', 'btn_name', 'btn_href']) + [
            'imageClassic' => [
                'ltr' => asset($slide->desktop_src),
                'rtl' => asset($slide->desktop_src),
            ],
            'imageFull' => [
                'ltr' => asset($slide->desktop_src),
                'rtl' => asset($slide->desktop_src),
            ],
            'imageMobile' => [
                'ltr' => asset($slide->mobile_src),
                'rtl' => asset($slide->mobile_src),
            ],
        ]);
    }

    public function sections(Request $request)
    {
        return cacheRememberNamespaced('api_sections', 'sections', now()->addHours(6), fn () => sections()->transform(fn ($section): array => array_merge($section->toArray(), [
            'categories' => $section->categories->map(fn ($category): array => array_merge($category->toArray(), [
                'sectionId' => $section->id,
            ]))->prepend(['id' => 0, 'sectionId' => $section->id, 'name' => $section->type == 'pure-grid' ? 'View All' : 'All']),
        ])));
    }

    public function sectionProducts(Request $request, HomeSection $section)
    {
        $page = (int) $request->get('page', 1);
        $perPage = min((int) $request->get('per_page', 20), 20);
        $category = $request->category;

        return cacheRememberNamespaced('section_products', "api:section:{$section->id}:p{$page}:c{$category}:pp{$perPage}", now()->addHours(2), function () use ($section, $perPage, $category) {
            $products = $section->products(paginate: $perPage, category: $category);

            // Load relationships and add base image URL
            $this->loadProductRelationships($products);
            $this->addBaseImageUrls($products);

            if ($products instanceof LengthAwarePaginator) {
                return [
                    'data' => $products->items(),
                    'pagination' => [
                        'current_page' => $products->currentPage(),
                        'last_page' => $products->lastPage(),
                        'per_page' => $products->perPage(),
                        'total' => $products->total(),
                        'has_more' => $products->hasMorePages(),
                    ],
                ];
            }

            return $products;
        });
    }

    public function shopProducts(Request $request)
    {
        $page = (int) $request->get('page', 1);
        $perPage = min((int) $request->get('per_page', 20), 50);

        // Use the same logic as ProductController::index
        $query = Product::whereIsActive(1)->whereNull('parent_id');

        // Apply filters using the trait
        $this->applyProductFilters($query, $request);

        // Apply sorting using the trait method
        $this->applyProductSorting($query);

        // Explicitly select all columns to avoid issues with RAND() and pagination
        $query->select('products.*');

        // Search
        if ($request->search) {
            $products = Product::search($request->search, function ($q) use ($request): void {
                $q->whereIsActive(1)->whereNull('parent_id');
                $this->applyProductFilters($q, $request);
                $this->applyProductSorting($q);
                // Explicitly select all columns
                $q->select('products.*');
            })->paginate(perPage: $perPage, pageName: 'page', page: $page);

            // Eager load reviews for search results
            if ($products instanceof LengthAwarePaginator) {
                $products->getCollection()->loadMissing([
                    'reviews' => function ($q): void {
                        $q->where('approved', true)->with('ratings');
                    },
                ]);
            }
        } else {
            // Paginate the query with eager loading
            $products = $query->with([
                'reviews' => function ($q): void {
                    $q->where('approved', true)->with('ratings');
                },
            ])->paginate(perPage: $perPage, columns: ['*'], pageName: 'page', page: $page);
        }

        // Load relationships and add base image URL
        $this->loadProductRelationships($products);
        $this->addBaseImageUrls($products);

        // Transform products to match the format expected by the frontend
        $transformedProducts = $products->getCollection()->map(function ($product) {
            // Calculate rating and review count from loaded relationships (avoid N+1)
            $approvedReviews = $product->reviews ?? collect();
            $totalReviews = $approvedReviews->count();
            $averageRating = 0;

            if ($totalReviews > 0) {
                $overallRatings = $approvedReviews->flatMap(fn ($review) => $review->ratings->where('key', 'overall'));
                $averageRating = $overallRatings->count() > 0
                    ? $overallRatings->avg('value')
                    : 0;
            }

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => $product->price,
                'selling_price' => $product->selling_price,
                'should_track' => $product->should_track,
                'in_stock' => $product->in_stock,
                'stock_count' => $product->stock_count,
                'base_image_url' => $product->base_image_url ?? '/images/placeholder.jpg',
                'var_name' => $product->var_name ?? $product->name,
                'average_rating' => $averageRating,
                'total_reviews' => $totalReviews,
                'retail_price' => $product->retailPrice(),
                'variations_count' => $product->variations_count,
            ];
        });

        return response()->json([
            'data' => $transformedProducts->toArray(),
            'pagination' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'has_more' => $products->hasMorePages(),
                'next_page' => $products->currentPage() < $products->lastPage() ? $products->currentPage() + 1 : null,
            ],
        ]);
    }

    public function product(Request $request, $slug)
    {
        $product = Product::with(['images', 'variations.options', 'brand', 'categories'])
            ->where('slug', rawurldecode((string) $slug))
            ->firstOrFail();

        if ($product->parent_id) {
            $product = $product->parent;
        }

        $showBrandCategory = false;
        if ($product->variations->isNotEmpty()) {
            if ($request->options) {
                $selectedVar = $product->variations->first(fn ($item) => $item->options->pluck('id')->diff($request->options)->isEmpty());
            } else {
                $segmentSlug = request()->segment(2);
                $selectedVar = $product->variations->where('slug', $segmentSlug ? rawurldecode((string) $segmentSlug) : null)->first()
                    ?? $product->variations->random();
            }
        } else {
            $selectedVar = $product;
            $showBrandCategory = true;
        }

        $maxPerProduct = setting('fraud')->max_qty_per_product ?? 3;
        $options = $selectedVar->options->pluck('id', 'attribute_id')->toArray();
        $maxQuantity = $selectedVar->purchaseQuantityLimit((int) $maxPerProduct);

        $optionGroup = $product->variations->pluck('options')->flatten()->unique('id')->groupBy('attribute_id');

        return array_merge($selectedVar->toArray(), [
            'name' => $selectedVar->var_name,
            'images' => $product->images->pluck('src')->toArray(),
            'price' => $selectedVar->selling_price,
            'compareAtPrice' => $selectedVar->price,
            'badges' => [],
            'brand' => $product->brand,
            'categories' => $product->categories,
            'reviews' => 0,
            'rating' => 0,
            'optionGroup' => $optionGroup,
            'attributes' => Attribute::find($optionGroup->keys()),
            'free_delivery' => setting('free_delivery'),
            'deliveryText' => $this->deliveryText($product, setting('free_delivery')),
            'availability' => $selectedVar->should_track && ! Product::allowsOverselling() ? max(0, $selectedVar->stock_count) : 'In Stock',
            'showBrandCategory' => $showBrandCategory,
            'options' => $options,
            'maxQuantity' => $maxQuantity,
            'shipping_inside' => $selectedVar->shipping_inside,
            'shipping_outside' => $selectedVar->shipping_outside,
            'wholesale' => $selectedVar->wholesale,
        ]);
    }

    private function loadProductRelationships($products): void
    {
        $collection = $products instanceof LengthAwarePaginator
            ? $products->getCollection()
            : $products;

        $collection->load([
            'images' => function ($query): void {
                $query->select('images.id', 'images.path')
                    ->withPivot(['img_type', 'order'])
                    ->wherePivot('img_type', 'base')
                    ->limit(1);
            },
            'categories:id,name,slug',
            'brand:id,name,slug',
            'reviews' => function ($query): void {
                $query->where('approved', true)
                    ->with('ratings');
            },
        ]);

        $collection->loadCount('variations');
    }

    private function addBaseImageUrls($products): void
    {
        $collection = $products instanceof LengthAwarePaginator
            ? $products->getCollection()
            : $products;

        $freeDelivery = setting('free_delivery');

        $collection->transform(function ($product) use ($freeDelivery) {
            $product->append('in_stock');
            $product->base_image_url = cdn($product->base_image?->src) ?? '/images/placeholder.jpg';
            $product->setAttribute('retail_price', $product->retailPrice());
            $product->setAttribute('free_delivery', $this->isFreeDeliveryProduct($product, $freeDelivery));

            // Calculate rating and review count from loaded relationships (avoid N+1)
            $approvedReviews = $product->reviews ?? collect();
            $product->total_reviews = $approvedReviews->count();

            if ($product->total_reviews > 0) {
                $overallRatings = $approvedReviews->flatMap(fn ($review) => $review->ratings->where('key', 'overall'));
                $product->average_rating = $overallRatings->count() > 0
                    ? $overallRatings->avg('value')
                    : 0;
            } else {
                $product->average_rating = 0;
            }

            return $product;
        });
    }

    protected function isFreeDeliveryProduct(Product $product, mixed $freeDelivery): bool
    {
        if (! ($freeDelivery->enabled ?? false)) {
            return false;
        }

        if ($freeDelivery->for_all ?? false) {
            return true;
        }

        $products = (array) ($freeDelivery->products ?? []);

        return array_key_exists($product->id, $products);
    }

    private function deliveryText($product, $freeDelivery)
    {
        if ($freeDelivery->for_all ?? false) {
            $text = '<ul class="p-0 pl-4 mb-0 list-unstyled">';
            if ($freeDelivery->min_quantity > 0) {
                $text .= '<li>কমপক্ষে <strong class="text-danger">'.$freeDelivery->min_quantity.'</strong> টি প্রোডাক্ট অর্ডার করুন</li>';
            }
            if ($freeDelivery->min_amount > 0) {
                $text .= '<li>কমপক্ষে <strong class="text-danger">'.$freeDelivery->min_amount.'</strong> টাকার প্রোডাক্ট অর্ডার করুন</li>';
            }

            return $text.'</ul>';
        }

        if (array_key_exists($product->id, $products = ((array) ($freeDelivery->products ?? [])) ?? [])) {
            return 'কমপক্ষে <strong class="text-danger">'.$products[$product->id].'</strong> টি অর্ডার করুন';
        }

        return false;
    }

    public function relatedProducts(Request $request, Product $product)
    {
        return cacheRememberNamespaced('related_products', 'product:'.$product->getKey(), now()->addHours(6), function () use ($product) {
            $categories = $product->categories->pluck('id')->toArray();

            return Product::whereIsActive(1)
                ->whereHas('categories', function ($query) use ($categories): void {
                    $query->whereIn('categories.id', $categories);
                })
                ->whereNull('parent_id')
                ->where('id', '!=', $product->id)
                ->with([
                    'images' => function ($query): void {
                        $query->select('images.id', 'images.path')->withPivot(['img_type', 'order']);
                    },
                    'reviews' => function ($query): void {
                        $query->where('approved', true)
                            ->with('ratings');
                    },
                ])
                ->select([
                    'id', 'name', 'slug', 'price', 'selling_price',
                    'should_track', 'stock_count', 'is_active', 'parent_id',
                ])
                ->limit(config('services.products_count.related', 20))
                ->get()
                ->transform(function ($product): array {
                    // Calculate rating and review count from loaded relationships (avoid N+1)
                    $approvedReviews = $product->reviews ?? collect();
                    $totalReviews = $approvedReviews->count();
                    $averageRating = 0;

                    if ($totalReviews > 0) {
                        $overallRatings = $approvedReviews->flatMap(fn ($review) => $review->ratings->where('key', 'overall'));
                        $averageRating = $overallRatings->count() > 0
                            ? $overallRatings->avg('value')
                            : 0;
                    }

                    return array_merge($product->toArray(), [
                        'images' => $product->images->pluck('src')->toArray(),
                        'base_image_url' => $product->base_image ? asset($product->base_image->src) : null,
                        'price' => $product->selling_price,
                        'compareAtPrice' => $product->price,
                        'badges' => [],
                        'brand' => [],
                        'categories' => [],
                        'reviews' => $totalReviews,
                        'rating' => $averageRating,
                        'average_rating' => $averageRating,
                        'total_reviews' => $totalReviews,
                        'attributes' => [],
                        'availability' => $product->should_track && ! Product::allowsOverselling() ? max(0, $product->stock_count) : 'In Stock',
                    ]);
                });
        });
    }

    public function areas($city_id)
    {
        return Pathao::area()->zone($city_id)->data;
    }

    public function categories(Request $request)
    {
        if ($request->nested) {
            $count = $request->get('count', 0);

            return cacheRememberNamespaced('api_categories', 'nested:'.$count, now()->addHours(12), fn () => Category::nested($count));
        }

        return cacheRememberNamespaced('api_categories', 'all', now()->addHours(12), fn () => Category::all()
            ->transform(fn ($category): array => $category->toArray() + [
                'type' => 'shop',
            ])
            ->toJson());
    }

    public function category($slug)
    {
        $decodedSlug = rawurldecode((string) $slug);

        return cacheRememberNamespaced('api_category', 'slug:'.$decodedSlug, now()->addHours(12), fn () => Category::where('slug', $decodedSlug)->firstOrFail()->toArray());
    }

    public function order(Order $order)
    {
        return array_merge($order->toArray(), [
            'created_at' => $order->created_at->format('Y-m-d H:i:s'),
        ]);
    }

    public function settings(Request $request)
    {
        $keys = array_values(array_intersect($request->get('keys', []), [
            'company', 'logo', 'social', 'scroll_text', 'services', 'call_for_order',
            'delivery_text', 'products_page', 'delivery_charge',
        ]));

        $settingsArray = Setting::array();

        return collect($settingsArray)->only($keys)->toArray();
    }

    public function pendingCount(Admin $admin): JsonResponse
    {
        $count = Order::where('status', 'PENDING')->when($admin->role_id == Admin::SALESMAN, function ($query) use (&$admin): void {
            $query->where('admin_id', $admin->id);
        })->count();

        return response()->json([
            'count' => $count,
        ]);
    }

    public function pathaoWebhook(Request $request)
    {
        if ($request->event == 'webhook_integration') {
            return response()->json(['message' => 'Webhook processed'], 202)
                ->header('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
        }

        $Pathao = setting('Pathao');
        if ($request->header('X-PATHAO-Signature') != $Pathao->store_id) {
            return response()->json(['message' => 'Webhook processed'], 202)
                ->header('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
        }

        info('pathao webhook consignment id: '.$request->merchant_order_id);

        if (! $order = Order::find($request->merchant_order_id)/* ->orWhere('data->consignment_id', $request->consignment_id)->first() */) {
            info('order not found');

            return response()->json(['message' => 'Webhook processed'], 202)
                ->header('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
        }

        // $courier = $request->only([
        //     'consignment_id',
        //     'order_status',
        //     'reason',
        //     'invoice_id',
        //     'payment_status',
        //     'collected_amount',
        // ]);
        // $order->forceFill(['courier' => ['booking' => 'Pathao'] + $courier]);

        info('event: '.$request->event);
        if (in_array($request->event, ['order.created', /* 'order.pickup-requested' */])) {
            $order->fill([
                'status' => 'SHIPPING',
                'shipped_at' => $order->shipped_at ?? now(),
                'data' => [
                    'consignment_id' => $request->consignment_id,
                ],
            ]);
        } elseif ($request->event == 'order.pickup-cancelled') {
            $order->status = 'CANCELLED';
        } elseif ($request->event == 'order.on-hold') {
            $order->status = 'COURIER_HOLD';
        } elseif ($request->event == 'order.delivered') {
            $order->status = 'DELIVERED';
        } elseif ($request->event == 'order.partial-delivery') {
            $order->status = 'PARTIAL_DELIVERY';
        } elseif ($request->event == 'order.paid') {

        } elseif ($request->event == 'order.returned') {
            $order->status = 'RETURNED';
            // TODO: add to stock
        } elseif ($request->event == 'order.paid-return') {
            $order->status = 'PAID_RETURN';
        } elseif ($request->event == 'order.exchanged') {
            $order->status = 'EXCHANGED';
        } elseif ($request->event == 'order.returned-to-merchant') {
            $order->status = $order->status === 'PAID_RETURN' ? 'PAID_RETURN_RCV' : 'RETURN_RECEIVED';
        }

        if ($order->isDirty('status')) {
            $order->status_at = now();
            if (in_array($order->status, ['RETURNED', 'PAID_RETURN', 'RETURN_RECEIVED', 'PAID_RETURN_RCV'])) {
                $order->returned_at = now();
            }
        }

        $order->save();

        return response()->json(['message' => 'Webhook processed'], 202)
            ->header('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
    }

    public function steadfastWebhook(Request $request)
    {
        info('steadfast headers:', $request->headers->all());
        info('steadfast webhook:', $request->all());
        $SteadFast = setting('SteadFast');
        if ($request->header('Authorization') !== 'Bearer '.$SteadFast->key) {
            info('steadfast webhook failed', [
                'header' => $request->header('Authorization'),
                'expected' => 'Bearer '.$SteadFast->key,
            ]);

            return response()->json(['message' => 'Webhook failed'], 401);
        }

        $invoice = (int) preg_replace('/\D/', '', $request->invoice);
        info('steadfast webhook invoice id: '.$invoice);

        if (! $order = Order::where('id', $invoice)->first()) {
            info('order not found');

            return response()->json(['message' => 'Webhook processed'], 202);
        }

        if ($request->notification_type == 'tracking_update') {
            info('tracking update webhook');

            $order->update(['data' => [
                'tracking_message' => $request->tracking_message,
            ]]);

            return response()->json(['message' => 'Webhook processed'], 202);
        }

        if ($request->notification_type != 'delivery_status') {
            info('not delivery_status');

            return response()->json(['message' => 'Webhook processed'], 202);
        }

        // $courier = $request->only([
        //     'consignment_id',
        //     'order_status',
        //     'reason',
        //     'invoice_id',
        //     'payment_status',
        //     'collected_amount',
        // ]);
        // $order->forceFill(['courier' => ['booking' => 'Pathao'] + $courier]);

        info('event: '.$request->status);
        if (in_array($request->status, ['pending'])) {
            $order->fill([
                'status' => 'SHIPPING',
                'shipped_at' => $order->shipped_at ?? now(),
                'data' => [
                    'consignment_id' => $request->consignment_id,
                ],
            ]);
        } elseif ($request->status == 'cancelled') {
            $order->status = 'CANCELLED';
        } elseif ($request->status == 'delivered') {
            $order->status = 'DELIVERED';
        } elseif ($request->status == 'partial_delivered') {
            $order->status = 'PARTIAL_DELIVERY';
        } elseif ($request->status == 'paid') {

        } elseif ($request->status == 'returned') {
            $order->status = 'RETURNED';
            // TODO: add to stock
        } elseif ($request->status == 'paid_returned') {
            $order->status = 'PAID_RETURN';
        } elseif ($request->status == 'exchanged') {
            $order->status = 'EXCHANGED';
        }

        if ($order->isDirty('status')) {
            $order->status_at = now();
            if (in_array($order->status, ['RETURNED', 'PAID_RETURN', 'RETURN_RECEIVED', 'PAID_RETURN_RCV'])) {
                $order->returned_at = now();
            }
        }

        $order->save();

        return response()->json(['message' => 'Webhook processed'], 202);
    }

    public function redxWebhook(Request $request)
    {
        info('redx headers:', $request->headers->all());
        info('redx webhook:', $request->all());

        // Validate token if configured in redx.access_token and passed in request
        $expectedToken = (string) config('redx.store_id');
        if ($expectedToken && $request->has('token')) {
            $providedToken = trim((string) $request->get('token'));

            info('redx webhook token mismatch', [
                'provided' => $providedToken,
                'expected' => $expectedToken,
                'provided-type' => gettype($providedToken),
                'expected-type' => gettype($expectedToken),
            ]);

            if ($providedToken != $expectedToken) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }
        }

        $invoice = (int) preg_replace('/\D/', '', (string) ($request->invoice_number ?? $request->merchant_invoice_id));
        info('redx webhook invoice id: '.$invoice);

        $order = null;
        if ($invoice) {
            $order = Order::find($invoice);
        }

        if (! $order && $request->tracking_number) {
            $order = Order::where('data->consignment_id', $request->tracking_number)->first();
        }

        if (! $order) {
            info('redx webhook order not found: invoice='.$invoice.', tracking='.$request->tracking_number);

            return response()->json(['message' => 'Order not found'], 202);
        }

        $status = strtolower((string) $request->status);
        $deliveryType = strtolower((string) $request->delivery_type);

        info('redx webhook status: '.$status.', delivery_type: '.$deliveryType);

        if (in_array($status, ['ready-for-delivery', 'delivery-in-progress'])) {
            $orderData = $order->data ?? [];
            if ($request->tracking_number) {
                $orderData['consignment_id'] = $request->tracking_number;
            }

            $order->fill([
                'status' => 'SHIPPING',
                'shipped_at' => $order->shipped_at ?? now(),
                'data' => $orderData,
            ]);
        } elseif ($status === 'delivered') {
            $order->status = 'DELIVERED';
        } elseif ($status === 'agent-hold') {
            $order->status = 'COURIER_HOLD';
        } elseif ($status === 'agent-returning') {
            $order->status = 'RETURNED';
        } elseif ($status === 'returned') {
            $order->status = $order->status === 'PAID_RETURN' ? 'PAID_RETURN_RCV' : 'RETURN_RECEIVED';
        } elseif ($status === 'paid') {
            $order->status = 'PAID';
        }

        // Delivery type overrides if applicable
        if (in_array($deliveryType, ['exchange-delivery', 'exchange-return'])) {
            $order->status = 'EXCHANGED';
        } elseif (in_array($deliveryType, ['partial-delivery', 'partial-return'])) {
            $order->status = 'PARTIAL_DELIVERY';
        }

        if ($request->message_en || $request->message_bn) {
            $order->fill(['data' => [
                'tracking_message' => $request->message_en ?: $request->message_bn,
            ]]);
        }

        if ($order->isDirty('status')) {
            $order->status_at = now();
            if (in_array($order->status, ['RETURNED', 'PAID_RETURN', 'RETURN_RECEIVED', 'PAID_RETURN_RCV'])) {
                $order->returned_at = now();
            }
        }

        $order->save();

        return response()->json(['message' => 'Webhook processed'], 200);
    }

    public function paperflyWebhook(Request $request): JsonResponse
    {
        info('paperfly headers:', $request->headers->all());
        info('paperfly webhook:', $request->all());

        $paperfly = setting('Paperfly');
        $expectedSecret = trim((string) ($paperfly->webhook_secret ?? ''));

        if ($expectedSecret !== '' && ! $this->hasValidPaperflyWebhookSecret($request, $expectedSecret)) {
            info('paperfly webhook unauthorized');

            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        $event = strtolower((string) data_get($payload, 'event', ''));
        $data = (array) data_get($payload, 'data', []);

        $orderNumber = trim((string) data_get($data, 'order_number', ''));
        $merchantRef = trim((string) data_get($data, 'merchant_order_reference', ''));

        $order = $this->resolvePaperflyOrder($orderNumber, $merchantRef);

        if (! $order) {
            info('paperfly webhook order not found', [
                'order_number' => $orderNumber,
                'merchant_order_reference' => $merchantRef,
            ]);

            return response()->json(['message' => 'Order not found'], 202);
        }

        $orderData = [];
        if ($orderNumber !== '') {
            $orderData['consignment_id'] = $orderNumber;
        }

        if ($barcode = data_get($data, 'barcode')) {
            $orderData['tracking_code'] = (string) $barcode;
        }

        if (in_array($event, [
            'parcel.created',
            // 'parcel.invoiced',
            // 'parcel.picked_up',
            // 'parcel.in_transit',
            // 'parcel.received_at_point',
            // 'parcel.assigned_for_delivery',
        ], true)) {
            $order->status = 'SHIPPING';
            $order->shipped_at = $order->shipped_at ?? now();
        } elseif ($event === 'parcel.cancelled') {
            $order->status = 'CANCELLED';
        } elseif ($event === 'parcel.on_hold') {
            $order->status = 'COURIER_HOLD';
            if ($holdReason = data_get($data, 'hold_reason')) {
                $orderData['tracking_message'] = (string) $holdReason;
            }
        } elseif ($event === 'parcel.delivered') {
            $order->status = 'DELIVERED';
        } elseif ($event === 'parcel.partial') {
            $order->status = 'PARTIAL_DELIVERY';
            if (($collectedAmount = data_get($data, 'collected_amount')) !== null) {
                $orderData['collected_amount'] = $collectedAmount;
                $orderData['tracking_message'] = 'Partial delivery collected: '.$collectedAmount;
            }
        } elseif ($event === 'parcel.exchange') {
            $order->status = 'EXCHANGED';
        } elseif (in_array($event, ['parcel.return', 'parcel.return_transit'], true)) {
            if (! in_array($order->status, ['PAID_RETURN', 'RETURN_RECEIVED', 'PAID_RETURN_RCV'], true)) {
                $order->status = 'RETURNED';
            }
            if ($returnReason = data_get($data, 'return_reason')) {
                $orderData['tracking_message'] = (string) $returnReason;
            }
        } elseif ($event === 'parcel.return_to_merchant') {
            $order->status = $order->status === 'PAID_RETURN' ? 'PAID_RETURN_RCV' : 'RETURN_RECEIVED';
            if ($returnInvoice = data_get($data, 'return_invoice_number')) {
                $orderData['return_invoice_number'] = (string) $returnInvoice;
            }
            if ($returnChallan = data_get($data, 'return_challan_file')) {
                $orderData['return_challan_file'] = (string) $returnChallan;
            }
        }

        if ($orderData !== []) {
            $order->fill(['data' => $orderData]);
        }

        if ($order->isDirty('status')) {
            $order->status_at = now();
            if (in_array($order->status, ['RETURNED', 'PAID_RETURN', 'RETURN_RECEIVED', 'PAID_RETURN_RCV'], true)) {
                $order->returned_at = now();
            }
        }

        $order->save();

        return response()->json(['message' => 'Webhook processed'], 200);
    }

    protected function hasValidPaperflyWebhookSecret(Request $request, string $expectedSecret): bool
    {
        $candidates = [
            $request->header('X-Paperfly-Webhook-Secret'),
            $request->header('X-Paperfly-Secret'),
            $request->header('X-Webhook-Secret'),
            $request->header('X-Secret-Key'),
            $request->header('Secret-Key'),
            $request->bearerToken(),
            $request->header('Authorization'),
        ];

        foreach ($candidates as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '' && hash_equals($expectedSecret, $value)) {
                return true;
            }
        }

        return false;
    }

    protected function resolvePaperflyOrder(string $orderNumber, string $merchantRef): ?Order
    {
        if ($orderNumber !== '') {
            $order = Order::where('data->consignment_id', $orderNumber)->first();
            if ($order) {
                return $order;
            }
        }

        if ($merchantRef === '') {
            return null;
        }

        $prefix = (string) (setting('show_option')->invoice_prefix ?? '');
        $ref = ($prefix !== '' && Str::startsWith($merchantRef, $prefix))
            ? Str::after($merchantRef, $prefix)
            : $merchantRef;

        $orderId = ctype_digit($ref)
            ? (int) $ref
            : (int) preg_replace('/\D/', '', $ref);

        if ($orderId <= 0) {
            return null;
        }

        return Order::find($orderId);
    }
}
