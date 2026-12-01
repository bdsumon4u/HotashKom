<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class PurchaseReturnService
{
    public function __construct(
        public AccountingService $accountingService,
        public PurchaseStockService $purchaseStockService
    ) {}

    /**
     * Create a new Purchase Return and synchronize stock, supplier balance, and accounting ledger.
     *
     * @param  array{
     *     admin_id?: ?int,
     *     supplier_id: int,
     *     purchase_id?: ?int,
     *     refund_account_id?: ?int,
     *     return_number?: ?string,
     *     return_date: string,
     *     reference?: ?string,
     *     notes?: ?string,
     *     refund_amount?: float|int|string|null,
     *     items: array<int, array{product_id: int, name?: string, sku?: ?string, price: float|int|string, quantity: int}>
     * }  $data
     */
    public function create(array $data): PurchaseReturn
    {
        return DB::transaction(function () use ($data): PurchaseReturn {
            $returnDate = Carbon::parse($data['return_date'] ?? now());
            $returnNumber = ! empty($data['return_number'])
                ? (string) $data['return_number']
                : $this->generateReturnNumber($returnDate);

            [$totalAmount, $refundAmount, $dueAdjusted, $itemRows, $details] = $this->prepareItemsAndTotals($data['items'], (float) ($data['refund_amount'] ?? 0));

            $purchaseReturn = PurchaseReturn::create([
                'admin_id' => $data['admin_id'] ?? auth('admin')->id(),
                'supplier_id' => (int) $data['supplier_id'],
                'purchase_id' => ! empty($data['purchase_id']) ? (int) $data['purchase_id'] : null,
                'refund_account_id' => $refundAmount > 0 && ! empty($data['refund_account_id']) ? (int) $data['refund_account_id'] : null,
                'return_number' => $returnNumber,
                'return_date' => $returnDate->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'total_amount' => $totalAmount,
                'refund_amount' => $refundAmount,
                'due_adjusted' => $dueAdjusted,
            ]);

            $purchaseReturn->items()->createMany($itemRows);

            if ($supplier = Supplier::find($purchaseReturn->supplier_id)) {
                $supplier->recalculateDue();
            }

            if (config('accounting.enabled', false)) {
                $this->accountingService->syncPurchaseReturnJournalEntry($purchaseReturn, $details);
            }

            $this->purchaseStockService->applyPurchaseReturnStockChanges($purchaseReturn);

            return $purchaseReturn;
        });
    }

    /**
     * Update an existing Purchase Return and synchronize stock, supplier balance, and accounting ledger.
     *
     * @param  array{
     *     supplier_id: int,
     *     purchase_id?: ?int,
     *     refund_account_id?: ?int,
     *     return_number?: ?string,
     *     return_date: string,
     *     reference?: ?string,
     *     notes?: ?string,
     *     refund_amount?: float|int|string|null,
     *     items: array<int, array{product_id: int, name?: string, sku?: ?string, price: float|int|string, quantity: int}>
     * }  $data
     */
    public function update(PurchaseReturn $purchaseReturn, array $data): PurchaseReturn
    {
        return DB::transaction(function () use ($purchaseReturn, $data): PurchaseReturn {
            $oldSupplierId = (int) $purchaseReturn->supplier_id;
            $oldItems = $purchaseReturn->items->map(fn ($item): array => [
                'product_id' => (int) $item->product_id,
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
            ])->all();

            [$totalAmount, $refundAmount, $dueAdjusted, $itemRows, $details] = $this->prepareItemsAndTotals($data['items'], (float) ($data['refund_amount'] ?? 0));

            $returnDate = Carbon::parse($data['return_date'] ?? $purchaseReturn->return_date);

            $purchaseReturn->update([
                'supplier_id' => (int) $data['supplier_id'],
                'purchase_id' => ! empty($data['purchase_id']) ? (int) $data['purchase_id'] : null,
                'refund_account_id' => $refundAmount > 0 && ! empty($data['refund_account_id']) ? (int) $data['refund_account_id'] : null,
                'return_number' => ! empty($data['return_number']) ? (string) $data['return_number'] : $purchaseReturn->return_number,
                'return_date' => $returnDate->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'total_amount' => $totalAmount,
                'refund_amount' => $refundAmount,
                'due_adjusted' => $dueAdjusted,
            ]);

            $purchaseReturn->items()->delete();
            $purchaseReturn->items()->createMany($itemRows);

            if ($oldSupplierId !== (int) $purchaseReturn->supplier_id && ($oldSupplier = Supplier::find($oldSupplierId))) {
                $oldSupplier->recalculateDue();
            }

            if ($supplier = Supplier::find($purchaseReturn->supplier_id)) {
                $supplier->recalculateDue();
            }

            if (config('accounting.enabled', false)) {
                $this->accountingService->syncPurchaseReturnJournalEntry($purchaseReturn->fresh(), $details);
            }

            $newItems = collect($itemRows)->map(fn (array $row): array => [
                'product_id' => (int) $row['product_id'],
                'price' => (float) $row['price'],
                'quantity' => (int) $row['quantity'],
            ])->all();

            $this->purchaseStockService->updatePurchaseReturnStockChanges($purchaseReturn, $oldItems, $newItems);

            return $purchaseReturn->fresh();
        });
    }

    /**
     * Delete a Purchase Return and fully revert stock, supplier due, and accounting ledger entries.
     */
    public function delete(PurchaseReturn $purchaseReturn, bool $deleteLinkedJournalEntry = true): void
    {
        DB::transaction(function () use ($purchaseReturn, $deleteLinkedJournalEntry): void {
            if ($deleteLinkedJournalEntry) {
                $linkedEntry = JournalEntry::where('source_type', PurchaseReturn::class)
                    ->where('source_id', $purchaseReturn->id)
                    ->first();

                if ($linkedEntry) {
                    $this->accountingService->deleteJournalEntry($linkedEntry);
                }
            }

            $this->purchaseStockService->revertPurchaseReturnStockChanges($purchaseReturn);

            $supplierId = (int) $purchaseReturn->supplier_id;
            $purchaseReturn->delete();

            if ($supplier = Supplier::find($supplierId)) {
                $supplier->recalculateDue();
            }
        });
    }

    private function generateReturnNumber(Carbon $date): string
    {
        $prefix = 'PR-'.$date->format('Ymd').'-';
        $count = PurchaseReturn::whereDate('return_date', $date->toDateString())->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = PurchaseReturn::where('return_number', $candidate)->exists();
            $count++;
        } while ($exists);

        return $candidate;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{0: float, 1: float, 2: float, 3: array<int, array<string, mixed>>, 4: array<int, array<string, mixed>>}
     */
    private function prepareItemsAndTotals(array $items, float $requestedRefund): array
    {
        $itemRows = [];
        $details = [];
        $totalAmount = 0.0;

        foreach ($items as $item) {
            $price = round((float) ($item['price'] ?? 0), 2);
            $quantity = (int) ($item['quantity'] ?? 0);
            $subtotal = round($price * $quantity, 2);
            $totalAmount += $subtotal;

            $itemRows[] = [
                'product_id' => (int) $item['product_id'],
                'price' => $price,
                'quantity' => $quantity,
                'subtotal' => $subtotal,
            ];

            $details[] = [
                'product_id' => (int) $item['product_id'],
                'product_name' => (string) ($item['name'] ?? 'Product #'.$item['product_id']),
                'sku' => ! empty($item['sku']) ? (string) $item['sku'] : null,
                'quantity' => $quantity,
                'purchase_price' => $price,
                'line_purchase_total' => $subtotal,
            ];
        }

        $totalAmount = round($totalAmount, 2);
        $refundAmount = round(min($totalAmount, max(0.0, $requestedRefund)), 2);
        $dueAdjusted = round(max(0.0, $totalAmount - $refundAmount), 2);

        return [$totalAmount, $refundAmount, $dueAdjusted, $itemRows, $details];
    }
}
