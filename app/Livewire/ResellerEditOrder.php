<?php

namespace App\Livewire;

use App\Http\Resources\ProductResource;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Str;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ResellerEditOrder extends Component
{
    private array $attrs = [
        'name', 'phone', 'email', 'address', 'note',
    ];

    private array $meta = [
        'discount', 'advanced', 'retail_discount', 'retail_delivery_fee', 'shipping_area', 'shipping_cost',
        'subtotal', 'courier', 'city_id', 'area_id', 'weight',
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

    #[Validate('numeric|min:0')]
    public $sell_subtotal = 0;

    public string $courier = 'Other';

    public string $city_id = '';

    public string $area_id = '';

    #[Validate('numeric|min:0')]
    public $weight = 0.5;

    public array $selectedProducts = [];

    public $search;

    public $options = [];

    public bool $canCancel = false;

    protected function prepareForValidation($attributes): array
    {
        if (Str::startsWith($attributes['phone'], '01')) {
            $this->phone = $attributes['phone'] = '+88'.$attributes['phone'];
        }

        return $attributes;
    }

    public function mount(Order $order): void
    {
        // Check if reseller can edit this order
        $user = auth('user')->user();

        abort_if($order->user_id !== $user->id, 403, 'You can only edit your own orders.');

        // Check if order status allows editing
        abort_unless(in_array($order->status, ['PENDING', 'CONFIRMED']), 403, 'You can only edit orders with PENDING or CONFIRMED status.');

        $this->order = $order;
        $this->fill($this->order->only($this->attrs) + $this->order->data);

        foreach (json_decode(json_encode($this->order->products), true) ?? [] as $product) {
            $product['price'] = (float) ($product['price'] ?? 0);
            $product['quantity'] = (int) ($product['quantity'] ?? 1);
            // Ensure retail_price is set (default to price if not set)
            if (! isset($product['retail_price'])) {
                $product['retail_price'] = $product['price'];
            } else {
                $product['retail_price'] = (float) $product['retail_price'];
            }

            // Calculate total using retail price
            $product['total'] = $product['quantity'] * $product['price'];

            $this->selectedProducts[$product['id']] = $product;
        }

        // Set canCancel property
        $this->canCancel = in_array($this->order->status, ['PENDING', 'CONFIRMED']);

        // Calculate initial subtotal
        $this->recalculateSubtotal();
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

        $productData['retail_price'] = $product->retailPrice();

        // Calculate total using retail price
        $productData['total'] = $quantity * $productData['price'];

        $this->selectedProducts[$id] = $productData;

        $this->updatedShippingArea($this->shipping_area);
        $this->recalculateSubtotal();

        $this->search = '';
        $this->dispatch('notify', ['message' => 'Product added successfully.']);
    }

    public function increaseQuantity($id): void
    {
        if (! isset($this->selectedProducts[$id])) {
            return;
        }
        $this->selectedProducts[$id]['quantity']++;
        $this->selectedProducts[$id]['total'] = $this->selectedProducts[$id]['quantity'] * $this->selectedProducts[$id]['price'];

        $this->updatedShippingArea($this->shipping_area);
        $this->recalculateSubtotal();
    }

    public function decreaseQuantity($id): void
    {
        if (! isset($this->selectedProducts[$id])) {
            return;
        }
        if ($this->selectedProducts[$id]['quantity'] > 1) {
            $this->selectedProducts[$id]['quantity']--;
            $this->selectedProducts[$id]['total'] = $this->selectedProducts[$id]['quantity'] * $this->selectedProducts[$id]['price'];
        } else {
            unset($this->selectedProducts[$id]);
        }

        $this->updatedShippingArea($this->shipping_area);
        $this->recalculateSubtotal();
    }

    public function updatedShippingArea($value): void
    {
        /** @var User $reseller */
        $reseller = auth('user')->user();
        $subtotal = $this->order->getSubtotal($this->selectedProducts);
        $this->shipping_cost = $this->order->getShippingCost($this->selectedProducts, $subtotal, $value);
        $this->fill([
            'subtotal' => $subtotal,
            'shipping_cost' => $this->shipping_cost,
            'retail_delivery_fee' => $reseller->getShippingCost($this->shipping_area) ?: $this->shipping_cost,
        ]);
    }

    private function recalculateSubtotal(): void
    {
        $retailSubtotal = 0;
        foreach ($this->selectedProducts as $product) {
            $retailPrice = (float) ($product['retail_price'] ?? $product['price'] ?? 0);
            $retailSubtotal += $retailPrice * (int) ($product['quantity'] ?? 0);
        }

        $this->subtotal = $this->order->getSubtotal($this->selectedProducts);
        $this->sell_subtotal = $retailSubtotal;
    }

    public function updated($property): void
    {
        // Handle retail price updates for specific products
        if (preg_match('/^selectedProducts\.(\d+)\.retail_price$/', (string) $property, $matches)) {
            $productId = (int) $matches[1];
            $this->handleRetailPriceUpdate($productId);
        }
    }

    private function handleRetailPriceUpdate($productId): void
    {
        if (! isset($this->selectedProducts[$productId])) {
            return;
        }

        $product = $this->selectedProducts[$productId];

        // Recalculate the total for this product
        $this->selectedProducts[$productId]['total'] = (int) ($product['quantity'] ?? 0) * (float) ($product['price'] ?? 0);

        // Recalculate the subtotal
        $this->recalculateSubtotal();
    }

    public function updateOrder()
    {
        $this->validate();

        if (empty($this->selectedProducts)) {
            return session()->flash('error', 'Please add products to the order.');
        }

        $products = array_map(function (array $product): array {
            $product['price'] = (float) ($product['price'] ?? 0);
            $product['retail_price'] = (float) ($product['retail_price'] ?? $product['price']);
            $product['quantity'] = (int) ($product['quantity'] ?? 0);
            $product['total'] = $product['quantity'] * $product['price'];

            return $product;
        }, $this->selectedProducts);

        $this->order
            ->fill($this->only($this->attrs))
            ->fill(['data' => array_merge($this->only($this->meta), [
                'purchase_cost' => $this->order->getPurchaseCost($products),
            ])])
            ->fill(['products' => $products]);

        $this->order->save();

        session()->flash('success', 'Order updated successfully.');

        return to_route('reseller.orders.show', $this->order);
    }

    public function cancelOrder()
    {
        // Check if reseller can cancel this order
        $user = auth('user')->user();

        if ($this->order->user_id !== $user->id) {
            return session()->flash('error', 'You can only cancel your own orders.');
        }

        // Check if order status allows cancellation
        if (! in_array($this->order->status, ['PENDING', 'CONFIRMED'])) {
            return session()->flash('error', 'You can only cancel orders with PENDING or CONFIRMED status.');
        }

        // Update order status to CANCELLED
        $this->order->update([
            'status' => 'CANCELLED',
            'status_at' => now()->toDateTimeString(),
        ]);

        session()->flash('success', 'Order cancelled successfully.');

        return to_route('reseller.orders.show', $this->order);
    }

    public function render()
    {
        $products = collect();
        if (mb_strlen(trim((string) $this->search)) > 2) {
            $products = Product::with('variations.options')
                ->whereNotIn('id', array_keys($this->selectedProducts))
                ->matchingOrderSearch((string) $this->search)
                ->whereNull('parent_id')
                ->where('is_active', 1)
                ->take(15)
                ->get();

            foreach ($products as $product) {
                if ($product->variations->isNotEmpty() && ! isset($this->options[$product->id])) {
                    $this->options[$product->id] = $product->variations->random()->options->pluck('id', 'attribute_id');
                }
            }
        }

        return view('livewire.reseller-edit-order', [
            'products' => $products,
        ]);
    }
}
