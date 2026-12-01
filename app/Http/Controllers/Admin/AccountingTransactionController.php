<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\TransactionCategory;
use App\Services\AccountingService;
use App\Services\PurchaseReturnService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountingTransactionController extends Controller
{
    public function __construct(public AccountingService $accountingService) {}

    public function index(Request $request)
    {
        abort_unless(request()->user()->is('admin'), 403);

        $rawStart = $request->input('start_d');
        $rawEnd = $request->input('end_d');

        try {
            $startDate = ! empty($rawStart) && is_string($rawStart) ? Carbon::parse($rawStart)->toDateString() : now()->startOfMonth()->toDateString();
        } catch (\Throwable) {
            $startDate = now()->startOfMonth()->toDateString();
        }

        try {
            $endDate = ! empty($rawEnd) && is_string($rawEnd) ? Carbon::parse($rawEnd)->toDateString() : now()->endOfMonth()->toDateString();
        } catch (\Throwable) {
            $endDate = now()->endOfMonth()->toDateString();
        }

        $rawAccountIds = $request->input('account_ids') ?? $request->input('account_id') ?? [];
        if (! is_array($rawAccountIds)) {
            $rawAccountIds = [$rawAccountIds];
        }

        $selectedAccountIds = array_values(array_unique(array_filter(
            array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, $rawAccountIds),
            fn ($id) => $id > 0
        )));

        $rawCategoryId = $request->input('category_id');
        $categoryId = filter_var($rawCategoryId, FILTER_VALIDATE_INT) !== false && (int) $rawCategoryId > 0 ? (int) $rawCategoryId : null;

        $query = JournalEntry::with(['items.account', 'items.category', 'admin'])
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->when(! empty($selectedAccountIds), function ($q) use ($selectedAccountIds): void {
                $q->whereHas('items', fn ($sub) => $sub->whereIn('account_id', $selectedAccountIds));
            })
            ->when($categoryId, function ($q) use ($categoryId): void {
                $q->whereHas('items', fn ($sub) => $sub->where('category_id', $categoryId));
            })
            ->latest('entry_date')
            ->latest('id');

        $entries = $query->paginate(30)->withQueryString();

        $accounts = Account::where('is_active', true)->orderBy('type')->orderBy('name')->get();
        $categories = TransactionCategory::where('is_active', true)->orderBy('name')->get();

        return view('admin.accounting.transactions.index', compact(
            'entries',
            'accounts',
            'categories',
            'startDate',
            'endDate',
            'selectedAccountIds'
        ));
    }

    public function create()
    {
        abort_unless(request()->user()->is('admin'), 403);

        $accounts = Account::where('is_active', true)->orderBy('name')->get();
        $categories = TransactionCategory::where('is_active', true)->orderBy('name')->get();

        $assetAccounts = $accounts->where('type', Account::TYPE_ASSET);
        $expenseAccounts = $accounts->where('type', Account::TYPE_EXPENSE);
        $incomeAccounts = $accounts->where('type', Account::TYPE_INCOME);
        $equityAccounts = $accounts->where('type', Account::TYPE_EQUITY);
        $liabilityAccounts = $accounts->where('type', Account::TYPE_LIABILITY);

        return view('admin.accounting.transactions.create', compact(
            'accounts',
            'assetAccounts',
            'expenseAccounts',
            'incomeAccounts',
            'equityAccounts',
            'liabilityAccounts',
            'categories'
        ));
    }

    public function store(Request $request)
    {
        abort_unless(request()->user()->is('admin'), 403);

        $type = $request->input('transaction_type', 'expense');

        if ($type === 'expense') {
            $fromAccountId = $request->from_account_id ?? $request->expense_from_account_id;
            $expenseAccountId = $request->to_account_id ?? $request->expense_account_id;
            $categoryId = $request->category_id ?? $request->expense_category_id;

            $request->merge([
                'from_account_id' => $fromAccountId,
                'expense_account_id' => $expenseAccountId,
                'category_id' => $categoryId,
            ]);

            $request->validate([
                'from_account_id' => ['required', 'exists:accounts,id'],
                'expense_account_id' => ['required', 'exists:accounts,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'category_id' => ['nullable', 'exists:transaction_categories,id'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
                'reference' => ['nullable', 'string'],
            ]);

            $this->accountingService->recordExpense(
                (int) $request->from_account_id,
                (int) $request->expense_account_id,
                (float) $request->amount,
                $categoryId ? (int) $categoryId : null,
                $request->entry_date,
                $request->description,
                $request->reference
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Expense recorded successfully.');
        }

        if ($type === 'income') {
            $toAccountId = $request->from_account_id ?? $request->income_to_account_id ?? $request->to_account_id;
            $incomeAccountId = $request->to_account_id ?? $request->income_account_id;
            $categoryId = $request->category_id ?? $request->income_category_id;

            $request->merge([
                'to_account_id' => $toAccountId,
                'income_account_id' => $incomeAccountId,
                'category_id' => $categoryId,
            ]);

            $request->validate([
                'to_account_id' => ['required', 'exists:accounts,id'],
                'income_account_id' => ['required', 'exists:accounts,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'category_id' => ['nullable', 'exists:transaction_categories,id'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
                'reference' => ['nullable', 'string'],
            ]);

            $this->accountingService->recordIncome(
                (int) $request->to_account_id,
                (int) $request->income_account_id,
                (float) $request->amount,
                $categoryId ? (int) $categoryId : null,
                $request->entry_date,
                $request->description,
                $request->reference
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Income recorded successfully.');
        }

        if ($type === 'transfer') {
            $fromAccountId = $request->from_account_id ?? $request->transfer_from_account_id;
            $toAccountId = $request->to_account_id ?? $request->transfer_to_account_id;

            $request->merge([
                'from_account_id' => $fromAccountId,
                'to_account_id' => $toAccountId,
            ]);

            $request->validate([
                'from_account_id' => ['required', 'exists:accounts,id', 'different:to_account_id'],
                'to_account_id' => ['required', 'exists:accounts,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
                'reference' => ['nullable', 'string'],
            ]);

            $this->accountingService->recordTransfer(
                (int) $request->from_account_id,
                (int) $request->to_account_id,
                (float) $request->amount,
                $request->entry_date,
                $request->description,
                $request->reference
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Transfer recorded successfully.');
        }

        if ($type === 'investment') {
            $toAccountId = $request->from_account_id ?? $request->to_account_id ?? $request->investment_to_account_id;
            $equityAccountId = $request->to_account_id ?? $request->equity_account_id ?? $request->investment_equity_account_id;

            $request->merge([
                'to_account_id' => $toAccountId,
                'equity_account_id' => $equityAccountId,
            ]);

            $request->validate([
                'to_account_id' => ['required', 'exists:accounts,id'],
                'equity_account_id' => ['required', 'exists:accounts,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
            ]);

            $this->accountingService->createJournalEntry(
                [
                    'entry_date' => $request->entry_date,
                    'reference' => $request->reference,
                    'description' => $request->description ?? 'Owner Investment / Capital Addition',
                ],
                [
                    [
                        'account_id' => (int) $request->to_account_id,
                        'debit' => (float) $request->amount,
                        'credit' => 0,
                        'notes' => 'Capital Received',
                    ],
                    [
                        'account_id' => (int) $request->equity_account_id,
                        'debit' => 0,
                        'credit' => (float) $request->amount,
                        'notes' => 'Owner Investment',
                    ],
                ]
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Investment recorded successfully.');
        }

        if ($type === 'withdrawal') {
            $fromAccountId = $request->from_account_id ?? $request->withdrawal_from_account_id;
            $equityAccountId = $request->to_account_id ?? $request->equity_account_id ?? $request->withdrawal_equity_account_id;

            $request->merge([
                'from_account_id' => $fromAccountId,
                'equity_account_id' => $equityAccountId,
            ]);

            $request->validate([
                'from_account_id' => ['required', 'exists:accounts,id'],
                'equity_account_id' => ['required', 'exists:accounts,id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
            ]);

            $this->accountingService->createJournalEntry(
                [
                    'entry_date' => $request->entry_date,
                    'reference' => $request->reference,
                    'description' => $request->description ?? 'Owner Drawing / Withdrawal',
                ],
                [
                    [
                        'account_id' => (int) $request->equity_account_id,
                        'debit' => (float) $request->amount,
                        'credit' => 0,
                        'notes' => 'Owner Drawing',
                    ],
                    [
                        'account_id' => (int) $request->from_account_id,
                        'debit' => 0,
                        'credit' => (float) $request->amount,
                        'notes' => 'Funds Withdrawn',
                    ],
                ]
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Withdrawal recorded successfully.');
        }

        if ($type === 'return_restock') {
            $inventoryAccountId = (int) ($request->to_account_id ?? Account::where('code', '1004')->value('id') ?? Account::where('type', Account::TYPE_ASSET)->value('id'));
            $cogsAccountId = (int) ($request->from_account_id ?? Account::where('code', '5001')->value('id') ?? Account::where('type', Account::TYPE_EXPENSE)->value('id'));

            $request->validate([
                'amount' => ['required', 'numeric', 'min:0.01'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
                'reference' => ['nullable', 'string'],
            ]);

            $this->accountingService->createJournalEntry(
                [
                    'entry_date' => $request->entry_date,
                    'reference' => $request->reference,
                    'description' => $request->description ?? 'Customer Product Return / Inventory Restock',
                ],
                [
                    [
                        'account_id' => $inventoryAccountId,
                        'category_id' => $request->category_id,
                        'debit' => (float) $request->amount,
                        'credit' => 0,
                        'notes' => 'Inventory Restocked from Return',
                    ],
                    [
                        'account_id' => $cogsAccountId,
                        'category_id' => $request->category_id,
                        'debit' => 0,
                        'credit' => (float) $request->amount,
                        'notes' => 'COGS Reversal from Return',
                    ],
                ]
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Customer return restock recorded successfully.');
        }

        if ($type === 'custom' || $type === 'adjustment') {
            $request->validate([
                'from_account_id' => ['required', 'exists:accounts,id'],
                'to_account_id' => ['required', 'exists:accounts,id', 'different:from_account_id'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'entry_date' => ['required', 'date'],
                'description' => ['nullable', 'string'],
                'reference' => ['nullable', 'string'],
            ]);

            $this->accountingService->createJournalEntry(
                [
                    'entry_date' => $request->entry_date,
                    'reference' => $request->reference,
                    'description' => $request->description ?? 'General Ledger Adjustment',
                ],
                [
                    [
                        'account_id' => (int) $request->to_account_id,
                        'category_id' => $request->category_id,
                        'debit' => (float) $request->amount,
                        'credit' => 0,
                        'notes' => $request->description ?? 'Debit Adjustment',
                    ],
                    [
                        'account_id' => (int) $request->from_account_id,
                        'category_id' => $request->category_id,
                        'debit' => 0,
                        'credit' => (float) $request->amount,
                        'notes' => $request->description ?? 'Credit Adjustment',
                    ],
                ]
            );

            return to_route('admin.accounting.transactions.index')->with('success', 'Journal entry recorded successfully.');
        }

        return back()->with('danger', 'Invalid transaction type.');
    }

    public function edit(JournalEntry|int|string $transaction)
    {
        abort_unless(request()->user()->is('admin'), 403);

        $entry = $transaction instanceof JournalEntry ? $transaction : JournalEntry::findOrFail($transaction);

        if ($entry->source_type === Purchase::class && $entry->source_id) {
            return redirect()->route('admin.purchases.edit', $entry->source_id)
                ->with('info', 'This transaction was automatically created by Purchase #'.$entry->source_id.'. Please edit the purchase to synchronize the ledger.');
        }

        if ($entry->source_type === PurchaseReturn::class && $entry->source_id) {
            return redirect()->route('admin.purchase-returns.edit', $entry->source_id)
                ->with('info', 'This transaction was automatically created by Purchase Return #'.$entry->source_id.'. Please edit the purchase return to synchronize stock and ledger.');
        }

        if ($entry->source_type === Supplier::class || $entry->source_type === PurchasePayment::class) {
            return redirect()->route('admin.suppliers.index')
                ->with('info', 'This transaction is linked to supplier payments. Please manage payments from the Suppliers section.');
        }

        if (in_array($entry->source_type, ['CourierPayout', 'Shipment', 'CourierReturn', 'StockAdjustment'], true) || count($entry->details ?? []) > 0) {
            return redirect()->route('admin.accounting.movements.show', $entry)
                ->with('info', 'This is a multi-legged itemized movement/settlement voucher. It cannot be edited with the simple 2-account form to prevent corrupting product cost tracking.');
        }

        $accounts = Account::where('is_active', true)->orderBy('name')->get();
        $categories = TransactionCategory::where('is_active', true)->orderBy('name')->get();

        $debitItem = $entry->items->where('debit', '>', 0)->first();
        $creditItem = $entry->items->where('credit', '>', 0)->first();

        $amount = (float) ($debitItem ? $debitItem->debit : ($creditItem ? $creditItem->credit : 0));
        $debitAccountId = $debitItem ? $debitItem->account_id : null;
        $creditAccountId = $creditItem ? $creditItem->account_id : null;
        $categoryId = $debitItem?->category_id ?? $creditItem?->category_id;

        return view('admin.accounting.transactions.edit', compact(
            'entry',
            'accounts',
            'categories',
            'amount',
            'debitAccountId',
            'creditAccountId',
            'categoryId'
        ));
    }

    public function update(Request $request, JournalEntry|int|string $transaction)
    {
        abort_unless(request()->user()->is('admin'), 403);

        $entry = $transaction instanceof JournalEntry ? $transaction : JournalEntry::findOrFail($transaction);

        if (in_array($entry->source_type, ['CourierPayout', 'Shipment', 'CourierReturn', 'StockAdjustment', PurchaseReturn::class], true) || count($entry->details ?? []) > 0) {
            if ($entry->source_type === PurchaseReturn::class && $entry->source_id) {
                return redirect()->route('admin.purchase-returns.edit', $entry->source_id)
                    ->with('danger', 'Purchase return journal entries must be edited from the Purchase Return page.');
            }

            return redirect()->route('admin.accounting.movements.show', $entry)
                ->with('danger', 'Multi-legged itemized movement/settlement vouchers cannot be modified with the simple transaction form.');
        }

        $validated = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'debit_account_id' => ['required', 'exists:accounts,id'],
            'credit_account_id' => ['required', 'exists:accounts,id', 'different:debit_account_id'],
            'category_id' => ['nullable', 'exists:transaction_categories,id'],
            'reference' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $amount = (float) $validated['amount'];
        $debitAccountId = (int) $validated['debit_account_id'];
        $creditAccountId = (int) $validated['credit_account_id'];
        $categoryId = ! empty($validated['category_id']) ? (int) $validated['category_id'] : null;

        $items = [
            [
                'account_id' => $debitAccountId,
                'category_id' => $categoryId,
                'debit' => $amount,
                'credit' => 0,
                'notes' => $validated['description'] ?? null,
            ],
            [
                'account_id' => $creditAccountId,
                'category_id' => null,
                'debit' => 0,
                'credit' => $amount,
                'notes' => $validated['description'] ?? null,
            ],
        ];

        $this->accountingService->updateJournalEntry(
            $entry,
            [
                'entry_date' => $validated['entry_date'],
                'reference' => $validated['reference'] ?? null,
                'description' => $validated['description'] ?? null,
            ],
            $items
        );

        return to_route('admin.accounting.transactions.index')
            ->with('success', 'Transaction updated and account balances recalculated successfully.');
    }

    public function destroy(JournalEntry|int|string $transaction)
    {
        abort_unless(request()->user()->is('admin'), 403);

        $entry = $transaction instanceof JournalEntry ? $transaction : JournalEntry::findOrFail($transaction);

        DB::transaction(function () use ($entry): void {
            if ($entry->source_type === PurchasePayment::class && $entry->source_id) {
                $payment = PurchasePayment::find($entry->source_id);
                if ($payment) {
                    if ($payment->purchase_id && ($purchase = $payment->purchase)) {
                        $purchase->paid_amount = max(0, (float) $purchase->paid_amount - (float) $payment->amount);
                        $purchase->due_amount = max(0, (float) $purchase->total_amount - (float) $purchase->paid_amount);
                        $purchase->payment_status = $purchase->paid_amount <= 0
                            ? Purchase::STATUS_UNPAID
                            : ($purchase->due_amount <= 0 ? Purchase::STATUS_PAID : Purchase::STATUS_PARTIAL);
                        $purchase->save();
                    }

                    $supplier = $payment->supplier;
                    $payment->delete();
                    $supplier?->recalculateDue();
                }
            } elseif ($entry->source_type === PurchaseReturn::class && $entry->source_id) {
                if ($purchaseReturn = PurchaseReturn::find($entry->source_id)) {
                    app(PurchaseReturnService::class)->delete($purchaseReturn, deleteLinkedJournalEntry: false);
                }
            } elseif ($entry->source_type === Supplier::class && $entry->source_id) {
                $supplier = Supplier::find($entry->source_id);
                if ($supplier) {
                    $creditItem = $entry->items->where('credit', '>', 0)->first();
                    $amount = (float) ($creditItem ? $creditItem->credit : 0);
                    $accountId = $creditItem?->account_id;

                    $payment = $supplier->purchasePayments()
                        ->whereDate('payment_date', $entry->entry_date)
                        ->where('amount', $amount)
                        ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
                        ->latest('id')
                        ->first();

                    if ($payment) {
                        if ($payment->purchase_id && ($purchase = $payment->purchase)) {
                            $purchase->paid_amount = max(0, (float) $purchase->paid_amount - (float) $payment->amount);
                            $purchase->due_amount = max(0, (float) $purchase->total_amount - (float) $purchase->paid_amount);
                            $purchase->payment_status = $purchase->paid_amount <= 0
                                ? Purchase::STATUS_UNPAID
                                : ($purchase->due_amount <= 0 ? Purchase::STATUS_PAID : Purchase::STATUS_PARTIAL);
                            $purchase->save();
                        }
                        $payment->delete();
                    }
                    $supplier->recalculateDue();
                }
            }

            $this->accountingService->deleteJournalEntry($entry);
        });

        return back()->with('success', 'Transaction deleted and account balances recalculated.');
    }
}
