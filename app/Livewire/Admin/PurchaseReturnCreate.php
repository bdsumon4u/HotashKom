<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\ManagesPurchaseReturnForm;
use App\Models\Purchase;
use App\Services\PurchaseReturnService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class PurchaseReturnCreate extends Component
{
    use ManagesPurchaseReturnForm;

    public function mount(?int $supplierId = null, ?int $purchaseId = null): void
    {
        $this->return_date = now()->toDateString();
        $this->initDefaultRefundAccount();

        if ($purchaseId && ($purchase = Purchase::find($purchaseId))) {
            $this->purchase_id = (int) $purchase->id;
            $this->supplier_id = $purchase->supplier_id ? (int) $purchase->supplier_id : $supplierId;
            $this->loadPurchaseItems();
        } elseif ($supplierId) {
            $this->supplier_id = $supplierId;
        }
    }

    public function save(PurchaseReturnService $purchaseReturnService): void
    {
        $this->validate();

        if (! $this->validateRefundAccountIfNeeded()) {
            return;
        }

        $purchaseReturn = $purchaseReturnService->create([
            'admin_id' => Auth::guard('admin')->id(),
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
                'Purchase Return %s recorded! Stock, supplier balance, and accounting ledger have been updated.',
                $purchaseReturn->return_number
            )
        );

        $this->redirectRoute('admin.purchase-returns.show', $purchaseReturn);
    }

    public function render(): View
    {
        return view('livewire.admin.purchase-return-create', $this->formViewData());
    }
}
