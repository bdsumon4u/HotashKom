<?php

namespace App\Livewire;

use App\Http\Resources\ProductResource;
use App\Jobs\CallOnindaOrderApi;
use App\Models\Order;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\User;
use App\Notifications\User\OrderConfirmed;
use App\Services\FacebookPixelService;
use App\Traits\ResolvesPackagingCharge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Validate;
use Livewire\Component;

class EditOrder extends Component
{
    use ResolvesPackagingCharge;

    protected FacebookPixelService $facebookService;

    public function boot(FacebookPixelService $facebookService): void
    {
        $this->facebookService = $facebookService;
    }

    private array $attrs = [
        'name', 'phone', 'email', 'address', 'note', 'status',
    ];

    private array $meta = [
        'discount', 'advanced', 'retail_discount', 'retail_delivery_fee', 'shipping_area', 'shipping_cost',
        'subtotal', 'courier', 'city_id', 'area_id', 'weight', 'packaging_charge',
        // 'area_name', 'is_fraud', 'is_repeat',
    ];

    public Order $order;

    public int $counter = 5;

    #[Validate('required')]
    public ?string $name = '';

    #[Validate('required|regex:/^\+8801\d{9}$/')]
    public ?string $phone = '';

    public ?string $email = '';

    #[Validate('required')]
    public ?string $address = '';

    public ?string $note = '';

    #[Validate('required')]
    public string $status = 'CONFIRMED';

    // Meta Data
    #[Validate('numeric|min:0')]
    public $discount = 0;

    #[Validate('numeric|min:0')]
    public $advanced = 0;

    #[Validate('numeric|min:0')]
    public $retail_discount = 0;

    #[Validate('numeric|min:0')]
    public $retail_delivery_fee = 0;

    #[Validate('required')]
    public string $shipping_area = '';

    #[Validate('numeric|min:0')]
    public $shipping_cost = 0;

    #[Validate('numeric|min:0')]
    public $subtotal = 0;

    public string $courier = 'Other';

    public string $city_id = '';

    public string $area_id = '';

    #[Validate('numeric|min:0')]
    public $weight = 0.5;

    #[Validate('numeric|min:0')]
    public $packaging_charge = 25;

    public array $selectedProducts = [];

    public $search;

    public $options = [];

    public Collection $orderNotes;

    #[Validate('nullable|string|max:5000')]
    public string $adminNote = '';

    protected function prepareForValidation($attributes): array
    {
        if (Str::startsWith($attributes['phone'], '01')) {
            $this->phone = $attributes['phone'] = '+88'.$attributes['phone'];
        }

        return $attributes;
    }

    public function updatedCityId(string $value): void
    {
        $this->area_id = '';
        $this->resetValidation(['city_id', 'area_id']);
    }

    public function updatedCourier(string $value): void
    {
        $this->resetValidation(['city_id', 'area_id']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $couriersRequiringLocation = array_filter([
            'Pathao',
            config('paperfly.enabled') ? 'Paperfly' : null,
        ]);

        if (config('pathao.legacy', true) && (setting('Pathao')->enabled ?? false) && in_array($this->courier, $couriersRequiringLocation, true)) {
            return [
                'city_id' => ['required'],
                'area_id' => ['required'],
            ];
        }

        return [
            'city_id' => ['nullable'],
            'area_id' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'city_id' => 'city',
            'area_id' => 'area',
        ];
    }

    public function mount(Order $order): void
    {
        $this->order = $order;
        $this->fill($this->order->only($this->attrs));
        $this->orderNotes = collect();

        if ($this->order->exists) {
            $this->loadOrderNotes();
        }

        // Cast meta data to proper types
        $this->discount = (float) ($this->order->data['discount'] ?? 0);
        $this->advanced = (float) ($this->order->data['advanced'] ?? 0);
        $this->retail_discount = (float) ($this->order->data['retail_discount'] ?? 0);
        $this->retail_delivery_fee = (float) ($this->order->data['retail_delivery_fee'] ?? 0);
        $this->shipping_cost = (float) ($this->order->data['shipping_cost'] ?? 0);
        $this->subtotal = (float) ($this->order->data['subtotal'] ?? 0);
        $this->packaging_charge = (float) ($this->order->data['packaging_charge'] ?? config('app.packaging_charge', 25));
        $this->weight = (float) ($this->order->data['weight'] ?? 0.5);

        // Handle string properties
        $this->shipping_area = $this->order->data['shipping_area'] ?? '';
        $this->courier = $this->order->data['courier'] ?? 'Other';
        $this->city_id = $this->order->data['city_id'] ?? '';
        $this->area_id = $this->order->data['area_id'] ?? '';

        foreach (json_decode(json_encode($this->order->products), true) ?? [] as $product) {
            $product['price'] = (float) ($product['price'] ?? 0);
            $product['quantity'] = (int) ($product['quantity'] ?? 1);
            if (! isset($product['retail_price'])) {
                $product['retail_price'] = $product['price'];
            } else {
                $product['retail_price'] = (float) $product['retail_price'];
            }
            $product['total'] = $product['quantity'] * $product['price'];

            $this->selectedProducts[$product['id']] = $product;

            $parentId = $product['parent_id'] ?? $product['id'];

            // Initialize options from selected products if they have selected_options
            if (isset($product['selected_options']) && is_array($product['selected_options'])) {
                $this->options[$parentId] = $product['selected_options'];
            } else {
                // If selected_options not stored, try to determine from the product
                // Load the product to check if it's a variation
                $productModel = cacheMemo()->remember(
                    'product_with_options:'.$product['id'],
                    now()->addMinutes(2),
                    fn () => $this->productWithOptionsQuery()->find($product['id'])
                );
                if ($productModel) {
                    // If it's a variation (has parent_id in database), get its options
                    if ($productModel->parent_id) {
                        $this->options[$productModel->parent_id] = $productModel->options->pluck('id', 'attribute_id')->toArray();
                    } elseif ($parentId != $product['id']) {
                        // If parent_id is set in order data but product is not a variation in DB
                        // This means the stored product ID might be a variation that was added
                        $parentProduct = cacheMemo()->remember(
                            'product_with_variations:'.$parentId,
                            now()->addMinutes(2),
                            fn () => Product::with('variations.options')->find($parentId)
                        );
                        if ($parentProduct && $parentProduct->variations->isNotEmpty()) {
                            // Try to find the variation that matches this product ID
                            $variation = $parentProduct->variations->firstWhere('id', $product['id']);
                            if ($variation) {
                                $this->options[$parentId] = $variation->options->pluck('id', 'attribute_id')->toArray();
                            }
                        }
                    }
                }
            }
        }

        if ($this->subtotal <= 0 && ! empty($this->selectedProducts)) {
            $this->subtotal = $this->order->getSubtotal($this->selectedProducts);
        }
    }

    protected function productWithOptionsQuery(): Builder
    {
        return Product::with('options');
    }

    protected function productWithVariationsQuery(): Builder
    {
        return Product::with('variations.options');
    }

    public function addProduct(Product $product)
    {
        foreach ($this->selectedProducts as $orderedProduct) {
            if ($orderedProduct['id'] === $product->id) {
                return session()->flash('error', 'Product already added.');
            }
        }

        $quantity = 1;
        $id = $product->id;

        if (! $product->canFulfillQuantity($quantity)) {
            return session()->flash('error', 'Out of stock.');
        }

        $productData = (new ProductResource($product))->toCartItem($quantity);
        $productData['price'] = (float) $productData['price'];
        $productData['retail_price'] = (float) ($productData['retail_price'] ?? $productData['price']);
        $productData['total'] = $quantity * $productData['price'];

        // Store parent product ID and selected options for variation changes
        $productData['parent_id'] = $product->parent_id ?? $product->id;
        $productData['selected_options'] = $this->options[$product->id] ?? [];

        $this->selectedProducts[$id] = $productData;

        $this->updatedShippingArea($this->shipping_area);

        $this->search = '';
        $this->dispatch('notify', ['message' => 'Product added successfully.']);
    }

    public function updateSelectedProductVariation($productId, $attributeId, $optionId): void
    {
        if (! isset($this->selectedProducts[$productId])) {
            return;
        }

        $selectedProduct = $this->selectedProducts[$productId];
        $parentId = $selectedProduct['parent_id'] ?? $productId;

        // Get the parent product
        $parentProduct = cacheMemo()->remember(
            'product_with_variations:'.$parentId,
            now()->addMinutes(2),
            fn () => Product::with('variations.options')->find($parentId)
        );
        if (! $parentProduct) {
            return;
        }

        // Update options for this product (this will update the UI)
        if (! isset($this->options[$parentId])) {
            $this->options[$parentId] = [];
        }
        $this->options[$parentId][$attributeId] = (int) $optionId;

        // Find the matching variation
        $variation = $parentProduct->variations->first(fn ($item) => $item->options
            ->pluck('id')
            ->diff($this->options[$parentId] ?? [])
            ->isEmpty());

        // If no variation found, use parent product
        $product = $variation ?? $parentProduct;

        // Update the selected product data
        $quantity = $selectedProduct['quantity'] ?? 1;
        $product->refresh();

        if ((int) $product->id !== (int) $selectedProduct['id'] && ! $product->canFulfillQuantity((int) $quantity)) {
            session()->flash('error', 'The selected variation has insufficient stock.');

            return;
        }

        $productData = (new ProductResource($product))->toCartItem($quantity);
        $productData['parent_id'] = $parentId;
        $productData['selected_options'] = $this->options[$parentId];

        // In resell mode preserve custom retail price if set, otherwise keep retail_price synced with price
        if (isOninda() && config('app.resell')) {
            if (isset($selectedProduct['retail_price'])) {
                $productData['retail_price'] = (float) $selectedProduct['retail_price'];
            }
        } else {
            $productData['retail_price'] = (float) $productData['price'];
        }
        $productData['price'] = (float) $productData['price'];
        $productData['total'] = $quantity * $productData['price'];

        // Update the product in selectedProducts, keeping the same key
        // but updating the ID to the new variation's ID
        $newProductId = $product->id;
        if ($newProductId != $productId) {
            // If the ID changed, we need to update the key
            unset($this->selectedProducts[$productId]);
            $this->selectedProducts[$newProductId] = $productData;
        } else {
            $this->selectedProducts[$productId] = $productData;
        }

        $this->updatedShippingArea($this->shipping_area);
    }

    public function updated($property): void
    {
        if (preg_match('/^selectedProducts\.([^\.]+)\.(price|retail_price)$/', (string) $property, $matches)) {
            $productId = $matches[1];
            $field = $matches[2];
            $this->handleProductPriceUpdate($productId, $field);
        }
    }

    public function handleProductPriceUpdate($productId, string $field = 'price'): void
    {
        if (! isset($this->selectedProducts[$productId])) {
            return;
        }

        $rawPrice = $this->selectedProducts[$productId]['price'] ?? 0;
        $price = is_numeric($rawPrice) ? (float) $rawPrice : 0.0;

        $rawRetailPrice = $this->selectedProducts[$productId]['retail_price'] ?? $price;
        $retailPrice = is_numeric($rawRetailPrice) ? (float) $rawRetailPrice : 0.0;

        $quantity = (int) ($this->selectedProducts[$productId]['quantity'] ?? 1);

        if (! (isOninda() && config('app.resell'))) {
            if ($field === 'price') {
                $this->selectedProducts[$productId]['retail_price'] = $price;
                $retailPrice = $price;
            } elseif ($field === 'retail_price') {
                $this->selectedProducts[$productId]['price'] = $retailPrice;
                $price = $retailPrice;
            }
        }

        $this->selectedProducts[$productId]['total'] = $quantity * $price;

        $this->updatedShippingArea($this->shipping_area);
    }

    public function removeProduct($id): void
    {
        if (isset($this->selectedProducts[$id])) {
            unset($this->selectedProducts[$id]);
            $this->updatedShippingArea($this->shipping_area);
        }
    }

    public function increaseQuantity($id): void
    {
        if (! isset($this->selectedProducts[$id])) {
            return;
        }
        $this->selectedProducts[$id]['quantity']++;
        $price = (float) ($this->selectedProducts[$id]['price'] ?? 0);
        $this->selectedProducts[$id]['total'] = $this->selectedProducts[$id]['quantity'] * $price;

        $this->updatedShippingArea($this->shipping_area);
    }

    public function decreaseQuantity($id): void
    {
        if (! isset($this->selectedProducts[$id])) {
            return;
        }
        if ($this->selectedProducts[$id]['quantity'] > 1) {
            $this->selectedProducts[$id]['quantity']--;
            $price = (float) ($this->selectedProducts[$id]['price'] ?? 0);
            $this->selectedProducts[$id]['total'] = $this->selectedProducts[$id]['quantity'] * $price;
        } else {
            unset($this->selectedProducts[$id]);
        }

        $this->updatedShippingArea($this->shipping_area);
    }

    public function updatedShippingArea($value): void
    {
        $shippingCost = $this->order->getShippingCost($this->selectedProducts, $this->order->getSubtotal($this->selectedProducts), $value);

        $this->subtotal = $this->order->getSubtotal($this->selectedProducts);
        $this->shipping_cost = $shippingCost;

        if (isOninda() && config('app.resell') && ! is_null($this->order?->user)) {
            // Reseller order on resell site: use reseller's custom rate (falls back to admin rate)
            $this->retail_delivery_fee = $this->order->user->getShippingCost($value);
        } else {
            // Non-reseller order: mirror admin delivery cost
            $this->retail_delivery_fee = $shippingCost;
        }
        $this->updatedRetailDeliveryFee($this->retail_delivery_fee);

        if (isOninda() && config('app.resell')) {
            $this->packaging_charge = $this->resolvePackagingCharge($this->selectedProducts);
            $this->updatedPackagingCharge($this->packaging_charge);
        }

        $this->order->fill(['data' => array_merge($this->order->data, [
            'subtotal' => $this->subtotal,
            'shipping_cost' => $this->shipping_cost,
        ])]);
    }

    public function updatedRetailDeliveryFee($value): void
    {
        $this->order->fill(['data' => array_merge($this->order->data, ['retail_delivery_fee' => $value])]);
        if (isOninda() && ! config('app.resell')) {
            $this->shipping_cost = $value;
        }
    }

    public function updatedPackagingCharge($value): void
    {
        $this->order->fill(['data' => array_merge($this->order->data, ['packaging_charge' => $value])]);
    }

    public function updatedDiscount($value): void
    {
        $this->order->fill(['data' => array_merge($this->order->data, ['discount' => $value])]);
        if (isOninda() && ! config('app.resell')) {
            $this->retail_discount = $value;
            $this->order->fill(['data' => array_merge($this->order->data, ['retail_discount' => $value])]);
        }
    }

    public function updatedAdvanced($value): void
    {
        $this->order->fill(['data' => array_merge($this->order->data, ['advanced' => $value])]);
    }

    public function updatedShippingCost($value): void
    {
        $this->order->fill(['data' => array_merge($this->order->data, ['shipping_cost' => $value])]);
    }

    public function updateOrder()
    {
        $this->validate();

        if (isOninda() && config('app.resell') && config('app.only_admin_can_return_or_deliver') && in_array($this->status, ['RETURNED', 'DELIVERED']) && ! auth('admin')->user()?->is('admin')) {
            return session()->flash('error', "You don't have permission to change status to {$this->status}.");
        }

        if (empty($this->selectedProducts)) {
            return session()->flash('error', 'Please add products to the order.');
        }

        foreach ($this->selectedProducts as $id => $product) {
            if (! isset($product['price']) || ! is_numeric($product['price']) || (float) $product['price'] < 0) {
                return session()->flash('error', 'Please enter a valid price for all products.');
            }
            if (isset($product['retail_price']) && (! is_numeric($product['retail_price']) || (float) $product['retail_price'] < 0)) {
                return session()->flash('error', 'Please enter a valid retail price for all products.');
            }
        }

        if (isOninda() && ! config('app.resell')) {
            $this->retail_discount = $this->discount;
        }

        $this->subtotal = $this->order->getSubtotal($this->selectedProducts);

        $this->order
            ->fill($this->only($this->attrs))
            ->fill(['data' => array_merge($this->only($this->meta), [
                'subtotal' => $this->subtotal,
                'purchase_cost' => $this->order->getPurchaseCost($this->selectedProducts),
            ])])
            ->fill(['products' => $this->selectedProducts]);

        if ($this->order->exists) {
            $statusChanged = $this->order->status != $this->status;
            $newStatus = $this->status;
            $confirming = false;

            if ($statusChanged) {
                $confirming = $newStatus === 'CONFIRMED';
                $this->order->forceFill([
                    'status_at' => now()->toDateTimeString(),
                ]);
            }

            $this->order->save();

            if (config('app.instant_order_forwarding') && ! config('app.demo')) {
                dispatch(new CallOnindaOrderApi($this->order->id));
            }

            if ($confirming && ($user = $this->order->user)) {
                $user->notify(new OrderConfirmed($this->order));
            }

            // Fire pixel events when status changes and pixel is configured
            if ($statusChanged && (setting('meta_pixel') || config('meta-pixel.meta_pixel')) && config('meta-pixel.advanced_tracking')) {
                $products = collect($this->order->products)->values()->all();
                $orderArr = [
                    'id' => $this->order->id,
                    'total' => $this->order->data['subtotal'] ?? 0,
                ];
                $userData = [];
                $orderTracking = $this->order->tracking ?? [];

                if ($user = $this->order->user) {
                    $userData = [
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone_number,
                        'external_id' => $user->id,
                    ];
                }

                if ($newStatus === 'CONFIRMED') {
                    $this->facebookService->trackPurchase($orderArr, $products, $userData, null, $orderTracking);
                } elseif ($newStatus === 'CANCELLED') {
                    $this->facebookService->trackOrderCancelled($orderArr, $products, $userData, null, $orderTracking);
                } elseif (in_array($newStatus, ['RETURNED', 'PAID_RETURN'])) {
                    $this->facebookService->trackOrderReturned($orderArr, $products, $userData, null, $orderTracking);
                }
            }

            session()->flash('success', 'Order updated successfully.');
        } else {
            $this->order->fill([
                'user_id' => $this->getUser()->id,
                'admin_id' => auth('admin')->id(),
                'type' => Order::MANUAL,
                'status_at' => now()->toDateTimeString(),
                'source_id' => config('app.instant_order_forwarding') ? 0 : null,
            ])->save();

            session()->flash('success', 'Order created successfully.');

            return to_route('admin.orders.edit', $this->order);
        }

        return to_route('admin.orders.edit', $this->order);
    }

    private function getUser()
    {
        if ($user = auth('user')->user()) {
            return $user;
        }

        // For Oninda environment, create a walk-in customer
        if (isOninda()) {
            return User::query()->firstOrCreate(
                ['phone_number' => '+8800000000000'],
                array_merge([
                    'name' => 'Walk-in Reseller',
                    'email' => 'walkin@hotash.tech',
                    'shop_name' => 'Walk-in Store',
                ], [
                    'email_verified_at' => now(),
                    'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
                    'remember_token' => Str::random(10),
                ])
            );
        }

        // For non-Oninda environment, create regular user
        return User::query()->firstOrCreate(
            ['phone_number' => $this->order->phone],
            array_merge([
                'name' => $this->order->name,
                'email' => $this->order->email,
            ], [
                'email_verified_at' => now(),
                'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
                'remember_token' => Str::random(10),
            ])
        );
    }

    public function loadOrderNotes(): void
    {
        if (! $this->order->exists) {
            $this->orderNotes = collect();

            return;
        }

        $this->orderNotes = $this->order
            ->orderNotes()
            ->with('admin')
            ->latest()
            ->get();
    }

    public function addOrderNote(): void
    {
        if (! $this->order->exists) {
            return;
        }

        $this->validateOnly('adminNote');

        if (trim($this->adminNote) === '') {
            return;
        }

        OrderNote::query()->create([
            'order_id' => $this->order->id,
            'admin_id' => auth('admin')->id(),
            'note' => trim($this->adminNote),
        ]);

        $this->adminNote = '';
        $this->loadOrderNotes();

        session()->flash('success', 'Admin note added successfully.');
    }

    public function render()
    {
        $products = collect();
        if (mb_strlen(trim((string) $this->search)) > 2) {
            $products = Product::with('variations.options')
                ->whereNotIn('id', array_keys($this->selectedProducts))
                ->matchingOrderSearch((string) $this->search)
                ->whereNull('parent_id')
                ->whereIsActive(1)
                ->take(15)
                ->get();

            foreach ($products as $product) {
                if ($product->variations->isNotEmpty() && ! isset($this->options[$product->id])) {
                    $this->options[$product->id] = $product->variations->random()->options->pluck('id', 'attribute_id');
                }
            }
        }

        // Load parent products for selected products to show variations
        $selectedProductParents = collect();
        foreach ($this->selectedProducts as $selectedProduct) {
            $parentId = $selectedProduct['parent_id'] ?? $selectedProduct['id'];
            if (! $selectedProductParents->has($parentId)) {
                $parent = cacheMemo()->remember(
                    'product_with_variations:'.$parentId,
                    now()->addMinutes(2),
                    fn () => $this->productWithVariationsQuery()->find($parentId)
                );
                if ($parent) {
                    $selectedProductParents[$parentId] = $parent;
                }
            }
        }

        return view('livewire.edit-order', [
            'products' => $products,
            'selectedProductParents' => $selectedProductParents,
            'pathaoCities' => config('pathao.legacy', true) ? collect($this->order->pathaoCityList()) : collect(),
            'pathaoAreas' => config('pathao.legacy', true) ? collect($this->order->pathaoAreaList($this->city_id)) : collect(),
        ]);
    }
}
