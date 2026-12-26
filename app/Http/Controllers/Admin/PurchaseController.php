<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductPurchase;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\AccountingService;
use App\Services\PurchaseStockService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    /**
     * Display a listing of purchases with stock reports.
     */
    public function index(Request $request): View
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        $reportData = $this->buildPurchaseReportData($request);
        $stockStats = Product::stockStatistics();

        return view('admin.purchases.index', array_merge($stockStats, $reportData));
    }

    /**
     * Display monthly & product-wise purchase report.
     */
    public function report(Request $request): View
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        return view('admin.purchases.report', $this->buildPurchaseReportData($request));
    }

    /**
     * Build shared purchase report data (KPI stats, max 3-month breakdown, product summary, PO list).
     *
     * @return array<string, mixed>
     */
    private function buildPurchaseReportData(Request $request): array
    {
        $supplierId = $request->filled('supplier_id') ? (int) $request->input('supplier_id') : null;
        $showAll = $request->boolean('all');
        $selectedMonth = null;

        if ($showAll) {
            $firstPurchaseDate = Purchase::min('purchase_date');
            $startDate = $firstPurchaseDate ? Carbon::parse($firstPurchaseDate)->toDateString() : now()->startOfMonth()->toDateString();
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

        $monthlyOrderStats = Purchase::query()
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->whereBetween('purchase_date', [$monthlyStart, $monthlyEnd])
            ->selectRaw("DATE_FORMAT(purchase_date, '%Y-%m') as month_key, COUNT(*) as po_count, SUM(total_amount) as total_amount, SUM(paid_amount) as total_paid, SUM(due_amount) as total_due")
            ->groupByRaw("DATE_FORMAT(purchase_date, '%Y-%m')")
            ->orderByDesc('month_key')
            ->limit(3)
            ->get()
            ->keyBy('month_key');

        $monthlyItemQty = ProductPurchase::query()
            ->join('purchases', 'purchases.id', '=', 'product_purchase.purchase_id')
            ->when($supplierId, fn ($q) => $q->where('purchases.supplier_id', $supplierId))
            ->whereBetween('purchases.purchase_date', [$monthlyStart, $monthlyEnd])
            ->selectRaw("DATE_FORMAT(purchases.purchase_date, '%Y-%m') as month_key, SUM(product_purchase.quantity) as total_qty")
            ->groupByRaw("DATE_FORMAT(purchases.purchase_date, '%Y-%m')")
            ->pluck('total_qty', 'month_key');

        $monthlyBreakdown = $monthlyOrderStats->map(function ($row, string $monthKey) use ($monthlyItemQty): array {
            return [
                'month' => $monthKey,
                'month_label' => Carbon::parse($monthKey.'-01')->format('F Y'),
                'count' => (int) $row->po_count,
                'total_qty' => (int) ($monthlyItemQty->get($monthKey) ?? 0),
                'total_amount' => round((float) $row->total_amount, 2),
                'total_paid' => round((float) $row->total_paid, 2),
                'total_due' => round((float) $row->total_due, 2),
            ];
        });

        $monthTotals = [
            'count' => (int) $monthlyBreakdown->sum('count'),
            'total_qty' => (int) $monthlyBreakdown->sum('total_qty'),
            'total_amount' => round((float) $monthlyBreakdown->sum('total_amount'), 2),
            'total_paid' => round((float) $monthlyBreakdown->sum('total_paid'), 2),
            'total_due' => round((float) $monthlyBreakdown->sum('total_due'), 2),
        ];

        // Period purchases with items for product-wise breakdown
        $purchases = Purchase::query()
            ->with(['supplier', 'admin', 'productPurchases.product.parent'])
            ->when(! $showAll, fn ($q) => $q->whereBetween('purchase_date', [$startDate, $endDate]))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->latest('purchase_date')
            ->latest('id')
            ->get();

        $productMap = [];
        $totalQty = 0;

        foreach ($purchases as $purchase) {
            foreach ($purchase->productPurchases as $pp) {
                $qty = (int) $pp->quantity;
                $rawSubtotal = (float) $pp->subtotal;
                $subtotal = $rawSubtotal > 0 ? $rawSubtotal : ((float) $pp->price * $qty);
                $totalQty += $qty;

                $productId = (int) $pp->product_id;
                if (! isset($productMap[$productId])) {
                    $product = $pp->product;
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
                        'po_count' => 0,
                    ];
                }

                $productMap[$productId]['total_qty'] += $qty;
                $productMap[$productId]['total_cost'] += $subtotal;
                $productMap[$productId]['po_count']++;
            }
        }

        $productSummary = collect($productMap)->map(function (array $row): array {
            $row['avg_price'] = $row['total_qty'] > 0 ? round($row['total_cost'] / $row['total_qty'], 2) : 0.0;

            return $row;
        })->sortByDesc('total_qty')->values();

        $periodStats = [
            'count' => $purchases->count(),
            'unique_products' => $productSummary->count(),
            'total_qty' => $totalQty,
            'total_amount' => round((float) $purchases->sum('total_amount'), 2),
            'total_paid' => round((float) $purchases->sum('paid_amount'), 2),
            'total_due' => round((float) $purchases->sum('due_amount'), 2),
        ];

        $suppliers = Supplier::orderBy('name')->get(['id', 'name', 'company_name']);

        return compact(
            'purchases',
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
        );
    }

    /**
     * Show the form for creating a new purchase.
     */
    public function create()
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        return view('admin.purchases.create');
    }

    /**
     * Store a newly created purchase.
     */
    public function store()
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        // This will be handled by the Livewire component
        return to_route('admin.purchases.index');
    }

    /**
     * Display the specified purchase.
     */
    public function show(Purchase $purchase)
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        $purchase->load(['returns.items', 'productPurchases.product', 'admin']);

        return view('admin.purchases.show', compact('purchase'));
    }

    /**
     * Show the form for editing the specified purchase.
     */
    public function edit(Purchase $purchase)
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        return view('admin.purchases.edit', compact('purchase'));
    }

    /**
     * Update the specified purchase.
     */
    public function update(Request $request, Purchase $purchase)
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        // This will be handled by the Livewire component
        return to_route('admin.purchases.index');
    }

    /**
     * Remove the specified purchase from storage.
     */
    public function destroy(Purchase $purchase)
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');

        DB::transaction(function () use ($purchase): void {
            // Delete linked accounting journal entry if any
            $linkedEntry = JournalEntry::where('source_type', Purchase::class)
                ->where('source_id', $purchase->id)
                ->first();
            if ($linkedEntry) {
                app(AccountingService::class)->deleteJournalEntry($linkedEntry);
            }

            // Use service to revert stock changes
            $stockService = new PurchaseStockService;
            $stockService->revertStockChanges($purchase);

            // Delete linked payments & recalculate supplier due
            $supplierId = $purchase->supplier_id;
            $purchase->payments()->delete();
            if ($supplierId && ($supplier = Supplier::find($supplierId))) {
                $supplier->recalculateDue();
            }

            // Delete the purchase
            $purchase->delete();
        });

        return to_route('admin.purchases.index')
            ->with('success', 'Purchase record deleted and accounting ledger updated successfully!');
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
