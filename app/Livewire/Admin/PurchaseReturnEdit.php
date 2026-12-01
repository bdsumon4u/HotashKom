<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\ManagesPurchaseReturnForm;
use App\Models\PurchaseReturn;
use App\Services\PurchaseReturnService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PurchaseReturnEdit extends Component
{
    use ManagesPurchaseReturnForm;

    public PurchaseReturn $purchaseReturn;

    public function mount(PurchaseReturn $purchaseReturn): void
    {
        $this->purchaseReturn = $purchaseReturn->load(['items.product.options', 'items.product.parent']);
        $this->return_date = $purchaseReturn->return_date->toDateString();
        $this->return_number = (string) ($purchaseReturn->return_number ?? '');
        $this->supplier_id = (int) $purchaseReturn->supplier_id;
        $this->purchase_id = $purchaseReturn->purchase_id ? (int) $purchaseReturn->purchase_id : null;
        $this->refund_amount = (float) $purchaseReturn->refund_amount;
        $this->reference = (string) ($purchaseReturn->reference ?? '');
        $this->notes = (string) ($purchaseReturn->notes ?? '');

        if ($purchaseReturn->refund_account_id) {
            $this->refund_account_id = (int) $purchaseReturn->refund_account_id;
        } else {
            $this->initDefaultRefundAccount();
        }

        foreach ($purchaseReturn->items as $item) {
            $product = $item->product;
            if (! $product) {
                continue;
            }

            $displayName = $product->parent
                ? ($product->parent->name.' ['.$product->name.']')
                : $product->name;

            $this->items[] = [
                'product_id' => (int) $product->id,
                'name' => $displayName,
                'sku' => $product->sku ?? '',
                'options' => $product->options ? $product->options->pluck('name')->toArray() : [],
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
                'stock_count' => (int) ($product->stock_count ?? 0),
                'avg_cost' => (float) ($product->average_purchase_price ?? 0),
            ];
        }
    }

    public function save(PurchaseReturnService $purchaseReturnService): void
    {
        $this->validate();

        if (! $this->validateRefundAccountIfNeeded()) {
            return;
        }

        $updated = $purchaseReturnService->update($this->purchaseReturn, [
            'supplier_id' => (int) $this->supplier_id,
            'purchase_id' => $this->purchase_id,
            'refund_account_id' => $this->refund_account_id,
            'return_number' => $this->return_number ?: null,
            'return_date' => $this->return_date,
            'reference' => $this->reference ?: null,
            'notes' => $this->notes ?: null,
            'refund_amount' => $this->refund_amount_value,
            'items' => $this->items,
        ]);

        session()->flash(
            'success',
            sprintf(
                'Purchase Return %s updated! Stock, supplier balance, and accounting ledger synchronized.',
                $updated->return_number
            )
        );

        $this->redirectRoute('admin.purchase-returns.show', $updated);
    }

    public function render(): View
    {
        return view('livewire.admin.purchase-return-edit', $this->formViewData());
    }
}
