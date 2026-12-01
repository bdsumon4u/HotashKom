<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Models\Account;
use App\Models\Product;
use App\Models\ProductPurchase;
use App\Models\Purchase;
use App\Models\Supplier;

trait ManagesPurchaseReturnForm
{
    public string $search = '';

    /** @var array<int, Product> */
    public array $products = [];

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    public string $return_date = '';

    public string $return_number = '';

    public ?int $supplier_id = null;

    public ?int $purchase_id = null;

    public float|int|string|null $refund_amount = 0;

    public ?int $refund_account_id = null;

    public string $reference = '';

    public string $notes = '';

    public int $inputKey = 0;

    /**
     * @return array<string, string>
     */
    protected function rules(): array
    {
        return [
            'return_date' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'purchase_id' => 'nullable|exists:purchases,id',
            'refund_account_id' => 'nullable|exists:accounts,id',
            'return_number' => 'nullable|string|max:100',
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'refund_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.price' => 'required|numeric|min:0.01',
            'items.*.quantity' => 'required|integer|min:1',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'supplier_id.required' => 'Please select a supplier to return products to.',
            'items.required' => 'Please add at least one product to return.',
            'items.min' => 'Please add at least one product to return.',
            'items.*.price.required' => 'Purchase price is required for each product.',
            'items.*.price.min' => 'Purchase price must be greater than zero.',
            'items.*.quantity.required' => 'Quantity is required.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
        ];
    }

    public function updatedSupplierId(mixed $value): void
    {
        $this->supplier_id = $value ? (int) $value : null;

        if ($this->purchase_id) {
            $purchase = Purchase::find($this->purchase_id);
            if (! $purchase || (int) $purchase->supplier_id !== $this->supplier_id) {
                $this->purchase_id = null;
            }
        }
    }

    public function updatedPurchaseId(mixed $value): void
    {
        $this->purchase_id = $value ? (int) $value : null;
    }

    public function loadPurchaseItems(): void
    {
        if (! $this->purchase_id) {
            return;
        }

        $purchase = Purchase::with(['productPurchases.product.options', 'productPurchases.product.parent'])->find($this->purchase_id);
        if (! $purchase) {
            return;
        }

        if (! $this->supplier_id && $purchase->supplier_id) {
            $this->supplier_id = (int) $purchase->supplier_id;
        }

        foreach ($purchase->productPurchases as $productPurchase) {
            $product = $productPurchase->product;
            if (! $product) {
                continue;
            }

            $this->addItem($product, (float) $productPurchase->price, (int) $productPurchase->quantity);
        }
    }

    public function updatedSearch(string $value): void
    {
        $this->products = [];

        if (strlen(trim($value)) > 2) {
            $this->products = Product::with(['variations.options', 'options', 'brand', 'parent'])
                ->whereNull('parent_id')
                ->where('is_active', 1)
                ->where(function ($q) use ($value): void {
                    $q->where('name', 'like', "%{$value}%")
                        ->orWhere('sku', 'like', "%{$value}%")
                        ->orWhereHas('variations', function ($q2) use ($value): void {
                            $q2->where('name', 'like', "%{$value}%")
                                ->orWhere('sku', 'like', "%{$value}%");
                        });
                })
                ->take(8)
                ->get()
                ->all();
        }
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::with(['variations.options', 'options', 'brand', 'parent'])->find($productId);
        if ($product) {
            $this->addItem($product);
        }
        $this->search = '';
        $this->products = [];
        $this->inputKey++;
    }

    public function selectVariant(int $variantId): void
    {
        $variant = Product::with(['options', 'brand', 'parent'])->find($variantId);
        if ($variant) {
            $this->addItem($variant);
        }
        $this->search = '';
        $this->products = [];
        $this->inputKey++;
    }

    public function addItem(Product $product, ?float $overridePrice = null, int $defaultQty = 1): void
    {
        foreach ($this->items as $item) {
            if ((int) $item['product_id'] === (int) $product->id) {
                return;
            }
        }

        $defaultPrice = $overridePrice ?? $this->resolveDefaultPurchasePrice($product);

        $displayName = $product->parent
            ? ($product->parent->name.' ['.$product->name.']')
            : $product->name;

        $this->items[] = [
            'product_id' => (int) $product->id,
            'name' => $displayName,
            'sku' => $product->sku ?? '',
            'options' => $product->options ? $product->options->pluck('name')->toArray() : [],
            'price' => $defaultPrice,
            'quantity' => max(1, $defaultQty),
            'stock_count' => (int) ($product->stock_count ?? 0),
            'avg_cost' => (float) ($product->average_purchase_price ?? 0),
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function fullRefund(): void
    {
        $this->refund_amount = round($this->total_amount, 2);
    }

    public function fullDueAdjustment(): void
    {
        $this->refund_amount = 0;
    }

    public function getTotalQuantityProperty(): int
    {
        return (int) collect($this->items)->sum(fn (array $item): int => (int) ($item['quantity'] ?? 0));
    }

    public function getTotalAmountProperty(): float
    {
        return round((float) collect($this->items)->sum(
            fn (array $item): float => (float) ($item['price'] ?? 0) * (int) ($item['quantity'] ?? 0)
        ), 2);
    }

    public function getRefundAmountValueProperty(): float
    {
        return round(min($this->total_amount, max(0.0, (float) ($this->refund_amount ?? 0))), 2);
    }

    public function getDueAdjustedProperty(): float
    {
        return round(max(0.0, $this->total_amount - $this->refund_amount_value), 2);
    }

    protected function initDefaultRefundAccount(): void
    {
        if (! config('accounting.enabled', false)) {
            return;
        }

        $defaultAccount = Account::where('type', Account::TYPE_ASSET)
            ->where('is_active', true)
            ->whereNotIn('code', ['1004', '1005', '1006'])
            ->orderByRaw("CASE WHEN code = '1001' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->first();

        if ($defaultAccount) {
            $this->refund_account_id = (int) $defaultAccount->id;
        }
    }

    protected function validateRefundAccountIfNeeded(): bool
    {
        if ($this->refund_amount_value > 0 && config('accounting.enabled', false) && ! $this->refund_account_id) {
            $this->addError('refund_account_id', 'Please select the account where the supplier refund was received.');

            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formViewData(): array
    {
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $selectedSupplier = $this->supplier_id ? Supplier::find($this->supplier_id) : null;

        $supplierPurchases = $this->supplier_id
            ? Purchase::where('supplier_id', $this->supplier_id)
                ->latest('purchase_date')
                ->latest('id')
                ->take(30)
                ->get()
            : collect();

        $accounts = config('accounting.enabled', false)
            ? Account::where('type', Account::TYPE_ASSET)
                ->where('is_active', true)
                ->whereNotIn('code', ['1004', '1005', '1006'])
                ->orderBy('name')
                ->get()
            : collect();

        return [
            'suppliers' => $suppliers,
            'selectedSupplier' => $selectedSupplier,
            'supplierPurchases' => $supplierPurchases,
            'accounts' => $accounts,
            'totalQuantity' => $this->total_quantity,
            'totalAmount' => $this->total_amount,
            'refundAmountValue' => $this->refund_amount_value,
            'dueAdjusted' => $this->due_adjusted,
        ];
    }

    private function resolveDefaultPurchasePrice(Product $product): ?float
    {
        if ($this->purchase_id) {
            $fromPurchase = ProductPurchase::where('purchase_id', $this->purchase_id)
                ->where('product_id', $product->id)
                ->value('price');

            if ($fromPurchase !== null) {
                return round((float) $fromPurchase, 2);
            }
        }

        if ($this->supplier_id) {
            $fromSupplier = ProductPurchase::where('product_id', $product->id)
                ->whereHas('purchase', fn ($q) => $q->where('supplier_id', $this->supplier_id))
                ->orderByDesc('id')
                ->value('price');

            if ($fromSupplier !== null) {
                return round((float) $fromSupplier, 2);
            }
        }

        $latestPurchasePrice = ProductPurchase::where('product_id', $product->id)
            ->orderByDesc('id')
            ->value('price');

        if ($latestPurchasePrice !== null) {
            return round((float) $latestPurchasePrice, 2);
        }

        $avgCost = $product->average_purchase_price ?? $product->parent?->average_purchase_price;

        return $avgCost !== null && (float) $avgCost > 0 ? round((float) $avgCost, 2) : null;
    }
}
