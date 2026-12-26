<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductPurchase;
use App\Models\Purchase;
use App\Models\PurchaseReturnItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class ProductMovementReportService
{
    /**
     * Build monthly breakdown, period product summary, and period entries for JournalEntry movements
     * (Shipment, CourierReturn, CourierPayout).
     *
     * @return array{
     *     monthlyBreakdown: Collection<string, array<string, mixed>>,
     *     monthTotals: array<string, int|float>,
     *     productSummary: Collection<int, array<string, mixed>>,
     *     periodEntries: Collection<int, JournalEntry>,
     *     periodStats: array<string, int|float>
     * }
     */
    public function buildMovementHistory(string $sourceType, string $startDate, string $endDate, bool $showAll = false): array
    {
        $monthlyStart = now()->startOfMonth()->subMonthsNoOverflow(2)->toDateString();
        $monthlyEnd = now()->endOfMonth()->toDateString();

        $allEntries = JournalEntry::query()
            ->where('source_type', $sourceType)
            ->with('items.account')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();

        $monthlyBreakdown = $allEntries
            ->filter(function (JournalEntry $entry) use ($monthlyStart, $monthlyEnd): bool {
                $date = $entry->entry_date?->format('Y-m-d');

                return $date !== null && $date >= $monthlyStart && $date <= $monthlyEnd;
            })
            ->groupBy(fn (JournalEntry $entry): string => $entry->entry_date ? $entry->entry_date->format('Y-m') : 'unknown')
            ->reject(fn (Collection $group, string $key): bool => $key === 'unknown')
            ->sortKeysDesc()
            ->take(3)
            ->map(function (Collection $group, string $monthKey) use ($sourceType): array {
                $totalQty = 0;
                $totalCost = 0.0;
                $totalSales = 0.0;

                foreach ($group as $entry) {
                    $details = $entry->resolvedDetails();
                    $totalQty += (int) collect($details)->sum(fn (array $d): int => (int) ($d['quantity'] ?? 0));
                    $totalCost += $entry->movementPurchaseCost();

                    if ($sourceType === 'CourierPayout') {
                        $totalSales += $this->resolvePayoutEntrySales($entry, $details);
                    }
                }

                return [
                    'month' => $monthKey,
                    'month_label' => Carbon::parse($monthKey.'-01')->format('F Y'),
                    'count' => $group->count(),
                    'total_qty' => $totalQty,
                    'total_cost' => round($totalCost, 2),
                    'total_sales' => round($totalSales, 2),
                ];
            });

        $monthTotals = [
            'count' => (int) $monthlyBreakdown->sum('count'),
            'total_qty' => (int) $monthlyBreakdown->sum('total_qty'),
            'total_cost' => round((float) $monthlyBreakdown->sum('total_cost'), 2),
            'total_sales' => round((float) $monthlyBreakdown->sum('total_sales'), 2),
        ];

        $periodEntries = $showAll
            ? $allEntries
            : $allEntries->filter(function (JournalEntry $entry) use ($startDate, $endDate): bool {
                $date = $entry->entry_date?->format('Y-m-d');

                return $date !== null && $date >= $startDate && $date <= $endDate;
            })->values();

        $nameLookup = $this->productNameLookupForEntries($periodEntries);
        $productMap = [];
        $periodSalesTotal = 0.0;
        $periodCostTotal = 0.0;

        foreach ($periodEntries as $entry) {
            $details = $entry->resolvedDetails();
            $periodCostTotal += $entry->movementPurchaseCost();

            if ($sourceType === 'CourierPayout') {
                $periodSalesTotal += $this->resolvePayoutEntrySales($entry, $details);
            }

            foreach ($details as $d) {
                $qty = (int) ($d['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $rawName = trim((string) ($d['product_name'] ?? 'Unknown Product'));
                $matchedProduct = empty($d['product_id']) ? ($nameLookup[mb_strtolower($rawName)] ?? null) : null;
                $resolvedProductId = ! empty($d['product_id'])
                    ? (int) $d['product_id']
                    : ($matchedProduct ? (int) $matchedProduct->id : null);

                $key = $resolvedProductId ? 'id:'.$resolvedProductId : 'name:'.mb_strtolower($rawName);

                $purchasePrice = array_key_exists('purchase_price', $d) ? (float) $d['purchase_price'] : null;
                $lineTotal = array_key_exists('line_purchase_total', $d)
                    ? (float) $d['line_purchase_total']
                    : ($purchasePrice !== null ? round($purchasePrice * $qty, 2) : 0.0);

                $sellPrice = array_key_exists('selling_price', $d) ? (float) $d['selling_price'] : null;
                $lineSales = $sellPrice !== null ? round($sellPrice * $qty, 2) : 0.0;

                if (! isset($productMap[$key])) {
                    $productMap[$key] = [
                        'product_id' => $resolvedProductId,
                        'product_name' => $rawName !== '' ? $rawName : ($matchedProduct?->name ?? 'Unknown Product'),
                        'sku' => ($d['sku'] ?? null) ?: ($matchedProduct?->sku ?? '—'),
                        'purchase_price' => $purchasePrice ?? 0.0,
                        'total_qty' => 0,
                        'costed_qty' => 0,
                        'priced_sales_qty' => 0,
                        'total_cost' => 0.0,
                        'total_sales' => 0.0,
                        'shipment_count' => 0,
                        'has_cost_data' => false,
                    ];
                }

                $productMap[$key]['total_qty'] += $qty;
                $productMap[$key]['total_cost'] += $lineTotal;
                $productMap[$key]['total_sales'] += $lineSales;
                $productMap[$key]['shipment_count']++;

                if ($purchasePrice !== null || array_key_exists('line_purchase_total', $d)) {
                    $productMap[$key]['has_cost_data'] = true;
                    $productMap[$key]['costed_qty'] += $qty;
                }

                if ($sellPrice !== null) {
                    $productMap[$key]['priced_sales_qty'] += $qty;
                }
            }
        }

        // Enrich canonical SKU & avg prices from DB products where product_id is known
        $resolvedIds = collect($productMap)->pluck('product_id')->filter()->unique()->values()->all();
        if ($resolvedIds !== []) {
            $dbProducts = Product::withoutGlobalScopes()
                ->with('parent:id,name')
                ->whereIn('id', $resolvedIds)
                ->get(['id', 'parent_id', 'name', 'sku'])
                ->keyBy('id');

            foreach ($productMap as &$row) {
                if ($row['product_id'] && ($prod = $dbProducts->get($row['product_id']))) {
                    $row['edit_id'] = (int) ($prod->parent_id ?: $prod->id);
                    $row['product_name'] = $prod->parent ? $prod->parent->name.' ['.$prod->name.']' : $prod->name;
                    if ($row['sku'] === '—' && $prod->sku) {
                        $row['sku'] = $prod->sku;
                    }
                }
            }
            unset($row);
        }

        $productSummary = collect($productMap)->map(function (array $row): array {
            $row['purchase_price'] = $row['costed_qty'] > 0
                ? round($row['total_cost'] / $row['costed_qty'], 2)
                : 0.0;
            $row['avg_sell_price'] = $row['priced_sales_qty'] > 0
                ? round($row['total_sales'] / $row['priced_sales_qty'], 2)
                : 0.0;

            return $row;
        })->sortByDesc('total_qty')->values();

        $periodStats = [
            'count' => $periodEntries->count(),
            'total_qty' => (int) $productSummary->sum('total_qty'),
            'total_cost' => round($periodCostTotal, 2),
            'line_cost_total' => round((float) $productSummary->sum('total_cost'), 2),
            'total_sales' => round($periodSalesTotal, 2),
            'line_sales_total' => round((float) $productSummary->sum('total_sales'), 2),
            'unique_products' => $productSummary->count(),
        ];

        return [
            'monthlyBreakdown' => $monthlyBreakdown,
            'monthTotals' => $monthTotals,
            'productSummary' => $productSummary,
            'periodEntries' => $periodEntries,
            'periodStats' => $periodStats,
        ];
    }

    /**
     * Build the unified all-product movement report across Purchases, Purchase Returns,
     * Courier Shipments, Courier Payout Settlements, Courier Returns, and Stock Adjustments.
     *
     * @return array{
     *     products: Collection<int, array<string, mixed>>,
     *     periodTotals: array<string, int|float>,
     *     monthlyBreakdown: Collection<string, array<string, mixed>>,
     *     monthTotals: array<string, int|float>
     * }
     */
    public function buildUnifiedProductsReport(string $startDate, string $endDate, bool $showAll = false, ?string $search = null): array
    {
        $monthlyStart = now()->startOfMonth()->subMonthsNoOverflow(2)->toDateString();
        $monthlyEnd = now()->endOfMonth()->toDateString();

        $monthlyMap = [];

        // 1. Latest 3 months aggregation for Purchases
        $allPurchaseRows = ProductPurchase::query()
            ->join('purchases', 'purchases.id', '=', 'product_purchase.purchase_id')
            ->whereBetween('purchases.purchase_date', [$monthlyStart, $monthlyEnd])
            ->selectRaw("DATE_FORMAT(purchases.purchase_date, '%Y-%m') as month_key, SUM(product_purchase.quantity) as qty, SUM(product_purchase.subtotal) as amount")
            ->groupByRaw("DATE_FORMAT(purchases.purchase_date, '%Y-%m')")
            ->get();

        foreach ($allPurchaseRows as $row) {
            $m = (string) $row->month_key;
            if ($m === '') {
                continue;
            }
            $this->ensureMonthRow($monthlyMap, $m);
            $monthlyMap[$m]['purchased_qty'] += (int) $row->qty;
            $monthlyMap[$m]['purchased_amount'] += (float) $row->amount;
        }

        // 2. Latest 3 months aggregation for Purchase Returns
        $allReturnRows = PurchaseReturnItem::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->whereBetween('purchase_returns.return_date', [$monthlyStart, $monthlyEnd])
            ->selectRaw("DATE_FORMAT(purchase_returns.return_date, '%Y-%m') as month_key, SUM(purchase_return_items.quantity) as qty, SUM(purchase_return_items.subtotal) as amount")
            ->groupByRaw("DATE_FORMAT(purchase_returns.return_date, '%Y-%m')")
            ->get();

        foreach ($allReturnRows as $row) {
            $m = (string) $row->month_key;
            if ($m === '') {
                continue;
            }
            $this->ensureMonthRow($monthlyMap, $m);
            $monthlyMap[$m]['purchase_return_qty'] += (int) $row->qty;
            $monthlyMap[$m]['purchase_return_amount'] += (float) $row->amount;
        }

        // 3. JournalEntry movements (Shipment, CourierPayout, CourierReturn, StockAdjustment)
        $movementTypes = ['Shipment', 'CourierPayout', 'CourierReturn', 'StockAdjustment'];
        $allMovements = JournalEntry::query()
            ->whereIn('source_type', $movementTypes)
            ->with('items.account')
            ->orderByDesc('entry_date')
            ->get();

        foreach ($allMovements as $entry) {
            if (! $entry->entry_date) {
                continue;
            }
            $entryDate = $entry->entry_date->format('Y-m-d');
            if ($entryDate < $monthlyStart || $entryDate > $monthlyEnd) {
                continue;
            }
            $m = $entry->entry_date->format('Y-m');
            $this->ensureMonthRow($monthlyMap, $m);

            $details = $entry->resolvedDetails();
            $qty = (int) collect($details)->sum(fn (array $d): int => (int) ($d['quantity'] ?? 0));
            $cost = $entry->movementPurchaseCost();

            if ($entry->source_type === 'Shipment') {
                $monthlyMap[$m]['shipped_qty'] += $qty;
                $monthlyMap[$m]['shipped_cost'] += $cost;
            } elseif ($entry->source_type === 'CourierPayout') {
                $monthlyMap[$m]['payout_qty'] += $qty;
                $monthlyMap[$m]['payout_cost'] += $cost;
                $monthlyMap[$m]['payout_sales'] += $this->resolvePayoutEntrySales($entry, $details);
            } elseif ($entry->source_type === 'CourierReturn') {
                $monthlyMap[$m]['courier_return_qty'] += $qty;
                $monthlyMap[$m]['courier_return_cost'] += $cost;
            } elseif ($entry->source_type === 'StockAdjustment') {
                $monthlyMap[$m]['adjustment_qty'] += $qty;
                $monthlyMap[$m]['adjustment_cost'] += $cost;
            }
        }

        krsort($monthlyMap);

        $monthlyBreakdown = collect($monthlyMap)->take(3)->map(function (array $row, string $monthKey): array {
            $row['month'] = $monthKey;
            $row['month_label'] = Carbon::parse($monthKey.'-01')->format('F Y');

            return $row;
        });

        $monthTotals = [
            'purchased_qty' => (int) $monthlyBreakdown->sum('purchased_qty'),
            'purchased_amount' => round((float) $monthlyBreakdown->sum('purchased_amount'), 2),
            'purchase_return_qty' => (int) $monthlyBreakdown->sum('purchase_return_qty'),
            'purchase_return_amount' => round((float) $monthlyBreakdown->sum('purchase_return_amount'), 2),
            'shipped_qty' => (int) $monthlyBreakdown->sum('shipped_qty'),
            'shipped_cost' => round((float) $monthlyBreakdown->sum('shipped_cost'), 2),
            'payout_qty' => (int) $monthlyBreakdown->sum('payout_qty'),
            'payout_cost' => round((float) $monthlyBreakdown->sum('payout_cost'), 2),
            'payout_sales' => round((float) $monthlyBreakdown->sum('payout_sales'), 2),
            'courier_return_qty' => (int) $monthlyBreakdown->sum('courier_return_qty'),
            'courier_return_cost' => round((float) $monthlyBreakdown->sum('courier_return_cost'), 2),
            'adjustment_qty' => (int) $monthlyBreakdown->sum('adjustment_qty'),
            'adjustment_cost' => round((float) $monthlyBreakdown->sum('adjustment_cost'), 2),
        ];

        // Now aggregate per-product metrics for the selected date range
        $productMap = [];

        // Period Purchases
        $periodPurchaseItems = ProductPurchase::query()
            ->join('purchases', 'purchases.id', '=', 'product_purchase.purchase_id')
            ->when(! $showAll, fn ($q) => $q->whereBetween('purchases.purchase_date', [$startDate, $endDate]))
            ->select([
                'product_purchase.product_id',
                'product_purchase.quantity',
                'product_purchase.price',
                'product_purchase.subtotal',
            ])
            ->get();

        foreach ($periodPurchaseItems as $item) {
            $key = 'id:'.(int) $item->product_id;
            $this->ensureProductRow($productMap, $key, (int) $item->product_id);
            $qty = (int) $item->quantity;
            $rawSubtotal = (float) $item->subtotal;
            $amount = $rawSubtotal > 0 ? $rawSubtotal : ((float) $item->price * $qty);
            $productMap[$key]['purchased_qty'] += $qty;
            $productMap[$key]['purchased_amount'] += $amount;
        }

        // Period Purchase Returns
        $periodReturnItems = PurchaseReturnItem::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->when(! $showAll, fn ($q) => $q->whereBetween('purchase_returns.return_date', [$startDate, $endDate]))
            ->select([
                'purchase_return_items.product_id',
                'purchase_return_items.quantity',
                'purchase_return_items.price',
                'purchase_return_items.subtotal',
            ])
            ->get();

        foreach ($periodReturnItems as $item) {
            $key = 'id:'.(int) $item->product_id;
            $this->ensureProductRow($productMap, $key, (int) $item->product_id);
            $qty = (int) $item->quantity;
            $rawSubtotal = (float) $item->subtotal;
            $amount = $rawSubtotal > 0 ? $rawSubtotal : ((float) $item->price * $qty);
            $productMap[$key]['purchase_return_qty'] += $qty;
            $productMap[$key]['purchase_return_amount'] += $amount;
        }

        // Period Journal Movements
        $periodMovements = $showAll
            ? $allMovements
            : $allMovements->filter(function (JournalEntry $entry) use ($startDate, $endDate): bool {
                $date = $entry->entry_date?->format('Y-m-d');

                return $date !== null && $date >= $startDate && $date <= $endDate;
            })->values();

        $nameLookup = $this->productNameLookupForEntries($periodMovements);

        foreach ($periodMovements as $entry) {
            $details = $entry->resolvedDetails();

            foreach ($details as $d) {
                $qty = (int) ($d['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $rawName = trim((string) ($d['product_name'] ?? 'Unknown Product'));
                $matchedProduct = empty($d['product_id']) ? ($nameLookup[mb_strtolower($rawName)] ?? null) : null;
                $resolvedProductId = ! empty($d['product_id'])
                    ? (int) $d['product_id']
                    : ($matchedProduct ? (int) $matchedProduct->id : null);

                $key = $resolvedProductId ? 'id:'.$resolvedProductId : 'name:'.mb_strtolower($rawName);
                $this->ensureProductRow(
                    $productMap,
                    $key,
                    $resolvedProductId,
                    $rawName !== '' ? $rawName : ($matchedProduct?->name ?? 'Unknown Product'),
                    ($d['sku'] ?? null) ?: ($matchedProduct?->sku ?? '—')
                );

                $purchasePrice = array_key_exists('purchase_price', $d) ? (float) $d['purchase_price'] : null;
                $lineCost = array_key_exists('line_purchase_total', $d)
                    ? (float) $d['line_purchase_total']
                    : ($purchasePrice !== null ? round($purchasePrice * $qty, 2) : 0.0);
                $lineSales = array_key_exists('selling_price', $d) ? round((float) $d['selling_price'] * $qty, 2) : 0.0;

                if ($entry->source_type === 'Shipment') {
                    $productMap[$key]['shipped_qty'] += $qty;
                    $productMap[$key]['shipped_cost'] += $lineCost;
                } elseif ($entry->source_type === 'CourierPayout') {
                    $productMap[$key]['payout_qty'] += $qty;
                    $productMap[$key]['payout_cost'] += $lineCost;
                    $productMap[$key]['payout_sales'] += $lineSales;
                } elseif ($entry->source_type === 'CourierReturn') {
                    $productMap[$key]['courier_return_qty'] += $qty;
                    $productMap[$key]['courier_return_cost'] += $lineCost;
                } elseif ($entry->source_type === 'StockAdjustment') {
                    $productMap[$key]['adjustment_qty'] += $qty;
                    $productMap[$key]['adjustment_cost'] += $lineCost;
                }
            }
        }

        // Enrich all products from DB
        $productIds = collect($productMap)->pluck('product_id')->filter()->unique()->values()->all();
        if ($productIds !== []) {
            $dbProducts = Product::withoutGlobalScopes()
                ->with('parent:id,name,average_purchase_price')
                ->whereIn('id', $productIds)
                ->get(['id', 'parent_id', 'name', 'sku', 'stock_count', 'average_purchase_price', 'selling_price'])
                ->keyBy('id');

            foreach ($productMap as &$row) {
                if ($row['product_id'] && ($prod = $dbProducts->get($row['product_id']))) {
                    $row['product_name'] = $prod->parent ? $prod->parent->name.' ['.$prod->name.']' : $prod->name;
                    $row['sku'] = $prod->sku ?: ($row['sku'] ?: '—');
                    $row['current_stock'] = (int) ($prod->stock_count ?? 0);
                    $row['edit_id'] = (int) ($prod->parent_id ?: $prod->id);
                    $avgPrice = $prod->average_purchase_price ?? $prod->parent?->average_purchase_price;
                    $row['avg_purchase_price'] = $avgPrice !== null ? round((float) $avgPrice, 2) : 0.0;
                }
            }
            unset($row);
        }

        $products = collect($productMap)->map(function (array $row): array {
            $row['total_activity_qty'] = $row['purchased_qty']
                + $row['purchase_return_qty']
                + $row['shipped_qty']
                + $row['payout_qty']
                + $row['courier_return_qty']
                + $row['adjustment_qty'];

            return $row;
        });

        if ($search !== null && trim($search) !== '') {
            $needle = mb_strtolower(trim($search));
            $products = $products->filter(function (array $row) use ($needle): bool {
                return str_contains(mb_strtolower((string) $row['product_name']), $needle)
                    || str_contains(mb_strtolower((string) $row['sku']), $needle);
            });
        }

        $products = $products->sortByDesc('total_activity_qty')->values();

        // Period totals (track item-level sums so views can disclose any GL override/legacy difference)
        $periodTotals = [
            'unique_products' => $products->count(),
            'purchased_qty' => (int) $products->sum('purchased_qty'),
            'purchased_amount' => round((float) $products->sum('purchased_amount'), 2),
            'purchase_return_qty' => (int) $products->sum('purchase_return_qty'),
            'purchase_return_amount' => round((float) $products->sum('purchase_return_amount'), 2),
            'shipped_qty' => (int) $products->sum('shipped_qty'),
            'shipped_cost' => round((float) $products->sum('shipped_cost'), 2),
            'shipped_line_cost' => round((float) $products->sum('shipped_cost'), 2),
            'payout_qty' => (int) $products->sum('payout_qty'),
            'payout_cost' => round((float) $products->sum('payout_cost'), 2),
            'payout_line_cost' => round((float) $products->sum('payout_cost'), 2),
            'payout_sales' => round((float) $products->sum('payout_sales'), 2),
            'payout_line_sales' => round((float) $products->sum('payout_sales'), 2),
            'courier_return_qty' => (int) $products->sum('courier_return_qty'),
            'courier_return_cost' => round((float) $products->sum('courier_return_cost'), 2),
            'courier_return_line_cost' => round((float) $products->sum('courier_return_cost'), 2),
            'adjustment_qty' => (int) $products->sum('adjustment_qty'),
            'adjustment_cost' => round((float) $products->sum('adjustment_cost'), 2),
            'adjustment_line_cost' => round((float) $products->sum('adjustment_cost'), 2),
        ];

        // If user is not filtering by a search query, reflect full posted GL totals (covers legacy entries and overrides)
        if ($search === null || trim($search) === '') {
            $periodTotals['shipped_cost'] = round((float) $periodMovements->where('source_type', 'Shipment')->sum(fn (JournalEntry $e): float => $e->movementPurchaseCost()), 2);
            $periodTotals['payout_cost'] = round((float) $periodMovements->where('source_type', 'CourierPayout')->sum(fn (JournalEntry $e): float => $e->movementPurchaseCost()), 2);
            $periodTotals['payout_sales'] = round((float) $periodMovements->where('source_type', 'CourierPayout')->sum(fn (JournalEntry $e): float => $this->resolvePayoutEntrySales($e, $e->resolvedDetails())), 2);
            $periodTotals['courier_return_cost'] = round((float) $periodMovements->where('source_type', 'CourierReturn')->sum(fn (JournalEntry $e): float => $e->movementPurchaseCost()), 2);
            $periodTotals['adjustment_cost'] = round((float) $periodMovements->where('source_type', 'StockAdjustment')->sum(fn (JournalEntry $e): float => $e->movementPurchaseCost()), 2);
        }

        return [
            'products' => $products,
            'periodTotals' => $periodTotals,
            'monthlyBreakdown' => $monthlyBreakdown,
            'monthTotals' => $monthTotals,
        ];
    }

    /**
     * Resolve gross sales revenue for a CourierPayout entry.
     * Always prefers posted General Ledger account #4001 (Credit - Debit) over catalog selling prices in JSON details.
     *
     * @param  array<int, array<string, mixed>>  $details
     */
    private function resolvePayoutEntrySales(JournalEntry $entry, array $details): float
    {
        $salesItems = $entry->items->filter(fn ($i): bool => $i->account?->code === '4001');

        if ($salesItems->isNotEmpty()) {
            return round((float) $salesItems->sum(fn ($i): float => (float) $i->credit - (float) $i->debit), 2);
        }

        $hasSellingPrice = collect($details)->contains(fn (array $d): bool => array_key_exists('selling_price', $d));

        if ($hasSellingPrice) {
            return round((float) collect($details)->sum(
                fn (array $d): float => (float) ($d['selling_price'] ?? 0) * (int) ($d['quantity'] ?? 0)
            ), 2);
        }

        return 0.0;
    }

    /**
     * Lookup DB products by name for legacy entries missing product_id.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, Product>
     */
    private function productNameLookupForEntries(Collection $entries): array
    {
        $missingIdNames = [];

        foreach ($entries as $entry) {
            foreach ($entry->resolvedDetails() as $d) {
                if (empty($d['product_id']) && ! empty($d['product_name'])) {
                    $missingIdNames[] = trim((string) $d['product_name']);
                }
            }
        }

        $missingIdNames = array_values(array_unique(array_filter($missingIdNames)));
        if ($missingIdNames === []) {
            return [];
        }

        $exactNames = [];
        $parentNames = [];

        foreach ($missingIdNames as $rawName) {
            $exactNames[] = $rawName;
            if (preg_match('/^(.+?)\s*\[(.+?)\]$/u', $rawName, $parts) === 1) {
                $parentNames[] = trim($parts[1]);
                $exactNames[] = trim($parts[2]);
            }
        }

        $exactNames = array_values(array_unique(array_filter($exactNames)));
        $parentNames = array_values(array_unique(array_filter($parentNames)));

        $lookup = [];
        $candidates = Product::withoutGlobalScopes()
            ->with('parent:id,name')
            ->where(function ($q) use ($exactNames, $parentNames): void {
                if ($exactNames !== []) {
                    $q->whereIn('name', $exactNames);
                }
                if ($parentNames !== []) {
                    $q->orWhereHas('parent', fn ($pq) => $pq->whereIn('name', $parentNames));
                }
            })
            ->get(['id', 'parent_id', 'name', 'sku']);

        foreach ($candidates as $prod) {
            $fullName = $prod->parent ? $prod->parent->name.' ['.$prod->name.']' : $prod->name;
            $lookup[mb_strtolower($fullName)] = $prod;
            if (! $prod->parent_id && ! isset($lookup[mb_strtolower($prod->name)])) {
                $lookup[mb_strtolower($prod->name)] = $prod;
            }
        }

        return $lookup;
    }

    /**
     * @param  array<string, array<string, mixed>>  $monthlyMap
     */
    private function ensureMonthRow(array &$monthlyMap, string $monthKey): void
    {
        if (isset($monthlyMap[$monthKey])) {
            return;
        }

        $monthlyMap[$monthKey] = [
            'purchased_qty' => 0,
            'purchased_amount' => 0.0,
            'purchase_return_qty' => 0,
            'purchase_return_amount' => 0.0,
            'shipped_qty' => 0,
            'shipped_cost' => 0.0,
            'payout_qty' => 0,
            'payout_cost' => 0.0,
            'payout_sales' => 0.0,
            'courier_return_qty' => 0,
            'courier_return_cost' => 0.0,
            'adjustment_qty' => 0,
            'adjustment_cost' => 0.0,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $productMap
     */
    private function ensureProductRow(
        array &$productMap,
        string $key,
        ?int $productId,
        string $name = 'Unknown Product',
        string $sku = '—'
    ): void {
        if (isset($productMap[$key])) {
            return;
        }

        $productMap[$key] = [
            'product_id' => $productId,
            'edit_id' => $productId,
            'product_name' => $name,
            'sku' => $sku,
            'current_stock' => null,
            'avg_purchase_price' => 0.0,
            'purchased_qty' => 0,
            'purchased_amount' => 0.0,
            'purchase_return_qty' => 0,
            'purchase_return_amount' => 0.0,
            'shipped_qty' => 0,
            'shipped_cost' => 0.0,
            'payout_qty' => 0,
            'payout_cost' => 0.0,
            'payout_sales' => 0.0,
            'courier_return_qty' => 0,
            'courier_return_cost' => 0.0,
            'adjustment_qty' => 0,
            'adjustment_cost' => 0.0,
        ];
    }
}
