<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Services\PurchaseReturnService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseReturnController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(request()->user()->is('admin'), 403);

        $supplierId = $request->filled('supplier_id') ? (int) $request->input('supplier_id') : null;
        $showAll = $request->boolean('all');
        $selectedMonth = null;

        if ($showAll) {
            $firstReturnDate = PurchaseReturn::min('return_date');
            $startDate = $firstReturnDate ? Carbon::parse($firstReturnDate)->toDateString() : now()->startOfMonth()->toDateString();
            $endDate = now()->endOfMonth()->toDateString();
        } elseif ($request->filled('month')) {
            $selectedMonth = (string) $request->input('month');
            $startDate = Carbon::parse($selectedMonth.'-01')->startOfMonth()->toDateString();
            $endDate = Carbon::parse($selectedMonth.'-01')->endOfMonth()->toDateString();
        } elseif ($request->filled('start_d') || $request->filled('end_d')) {
            $startDate = $this->dateValue($request->input('start_d'), now()->startOfMonth());
            $endDate = $this->dateValue($request->input('end_d'), now()->endOfMonth());
        } else {
            $selectedMonth = now()->format('Y-m');
            $startDate = now()->startOfMonth()->toDateString();
            $endDate = now()->endOfMonth()->toDateString();
        }

        // Monthly breakdown capped to current month and previous 2 months (max 3 months)
        $monthlyStart = now()->startOfMonth()->subMonthsNoOverflow(2)->toDateString();
        $monthlyEnd = now()->endOfMonth()->toDateString();

        $allReturns = PurchaseReturn::query()
            ->withSum('items as items_qty', 'quantity')
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->whereBetween('return_date', [$monthlyStart, $monthlyEnd])
            ->orderByDesc('return_date')
            ->get();

        $monthlyBreakdown = $allReturns->groupBy(function (PurchaseReturn $ret): string {
            return $ret->return_date ? $ret->return_date->format('Y-m') : 'unknown';
        })->reject(fn ($group, $key): bool => $key === 'unknown')
            ->sortKeysDesc()
            ->take(3)
            ->map(function ($group, string $monthKey): array {
                return [
                    'month' => $monthKey,
                    'month_label' => Carbon::parse($monthKey.'-01')->format('F Y'),
                    'count' => $group->count(),
                    'total_qty' => (int) $group->sum('items_qty'),
                    'total_amount' => (float) $group->sum('total_amount'),
                    'refund_amount' => (float) $group->sum('refund_amount'),
                    'due_adjusted' => (float) $group->sum('due_adjusted'),
                ];
            });

        $monthTotals = [
            'count' => (int) $monthlyBreakdown->sum('count'),
            'total_qty' => (int) $monthlyBreakdown->sum('total_qty'),
            'total_amount' => (float) $monthlyBreakdown->sum('total_amount'),
            'refund_amount' => (float) $monthlyBreakdown->sum('refund_amount'),
            'due_adjusted' => (float) $monthlyBreakdown->sum('due_adjusted'),
        ];

        // Selected period returns with full product details
        $returns = PurchaseReturn::query()
            ->with(['supplier', 'purchase', 'refundAccount', 'admin', 'items.product.parent'])
            ->when(! $showAll, fn ($q) => $q->whereBetween('return_date', [$startDate, $endDate]))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->latest('return_date')
            ->latest('id')
            ->get();

        // Product-wise summary across selected period
        $productMap = [];
        $totalQty = 0;

        foreach ($returns as $return) {
            foreach ($return->items as $item) {
                $qty = (int) $item->quantity;
                $subtotal = (float) $item->subtotal;
                $totalQty += $qty;

                $productId = (int) $item->product_id;
                if (! isset($productMap[$productId])) {
                    $product = $item->product;
                    $productName = $product
                        ? ($product->parent ? $product->parent->name.' ['.$product->name.']' : $product->name)
                        : 'Product #'.$productId;

                    $productMap[$productId] = [
                        'product_id' => $productId,
                        'edit_id' => $product ? (int) ($product->parent_id ?: $product->id) : $productId,
                        'product_name' => $productName,
                        'sku' => $product?->sku ?? '—',
                        'total_qty' => 0,
                        'total_cost' => 0.0,
                        'batches_count' => 0,
                    ];
                }

                $productMap[$productId]['total_qty'] += $qty;
                $productMap[$productId]['total_cost'] += $subtotal;
                $productMap[$productId]['batches_count']++;
            }
        }

        $productSummary = collect($productMap)->map(function (array $row): array {
            $row['avg_price'] = $row['total_qty'] > 0 ? round($row['total_cost'] / $row['total_qty'], 2) : 0.0;

            return $row;
        })->sortByDesc('total_qty')->values();

        $periodStats = [
            'count' => $returns->count(),
            'unique_products' => $productSummary->count(),
            'total_qty' => $totalQty,
            'total_amount' => (float) $returns->sum('total_amount'),
            'refund_amount' => (float) $returns->sum('refund_amount'),
            'due_adjusted' => (float) $returns->sum('due_adjusted'),
        ];

        $suppliers = Supplier::orderBy('name')->get(['id', 'name', 'company_name']);

        return view('admin.purchase-returns.index', compact(
            'returns',
            'productSummary',
            'monthlyBreakdown',
            'monthTotals',
            'periodStats',
            'suppliers',
            'supplierId',
            'selectedMonth',
            'startDate',
            'endDate',
            'showAll'
        ));
    }

    public function create(Request $request): View
    {
        abort_unless(request()->user()->is('admin'), 403);

        $supplierId = $request->filled('supplier_id') ? (int) $request->input('supplier_id') : null;
        $purchaseId = $request->filled('purchase_id') ? (int) $request->input('purchase_id') : null;

        return view('admin.purchase-returns.create', compact('supplierId', 'purchaseId'));
    }

    public function show(PurchaseReturn $purchaseReturn): View
    {
        abort_unless(request()->user()->is('admin'), 403);

        $purchaseReturn->load(['supplier', 'purchase', 'refundAccount', 'admin', 'items.product.parent', 'items.product.options']);

        $journalEntry = JournalEntry::with('items.account')
            ->where('source_type', PurchaseReturn::class)
            ->where('source_id', $purchaseReturn->id)
            ->first();

        return view('admin.purchase-returns.show', compact('purchaseReturn', 'journalEntry'));
    }

    public function edit(PurchaseReturn $purchaseReturn): View
    {
        abort_unless(request()->user()->is('admin'), 403);

        return view('admin.purchase-returns.edit', compact('purchaseReturn'));
    }

    public function destroy(PurchaseReturn $purchaseReturn, PurchaseReturnService $purchaseReturnService): RedirectResponse
    {
        abort_unless(request()->user()->is('admin'), 403);

        $returnNumber = $purchaseReturn->return_number ?: ('PR-#'.$purchaseReturn->id);
        $purchaseReturnService->delete($purchaseReturn);

        $message = "Purchase Return {$returnNumber} deleted. Stock, supplier balance, and accounting ledger have been restored.";

        if (str_contains((string) url()->previous(), '/suppliers/')) {
            return back()->with('success', $message);
        }

        return to_route('admin.purchase-returns.index')->with('success', $message);
    }

    private function dateValue(mixed $value, Carbon $fallback): string
    {
        try {
            return is_string($value) && $value !== ''
                ? Carbon::parse($value)->toDateString()
                : $fallback->toDateString();
        } catch (\Throwable) {
            return $fallback->toDateString();
        }
    }
}
