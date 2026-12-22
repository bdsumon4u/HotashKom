<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Carbon;

final readonly class ProductReportService
{
    /**
     * Generate products report for orders with specific statuses
     */
    public function generateProductsReport(
        Carbon $startDate,
        Carbon $endDate,
        array $statuses,
        ?string $dateType = 'confirmed_at',
        ?int $staffId = null,
        ?Carbon $shippedAt = null
    ): array {
        $dateRange = [
            $startDate->copy()->startOfDay()->toDateTimeString(),
            $endDate->copy()->endOfDay()->toDateTimeString(),
        ];

        $orderQuery = Order::query()
            ->when(
                $dateType === 'shipped_at',
                fn ($q) => $q->whereNotNull('shipped_at')
            )
            ->when(
                $dateType === 'confirmed_at',
                fn ($q) => $q->where(fn ($subQuery) => $subQuery->whereBetween('created_at', $dateRange)->orWhereBetween('confirmed_at', $dateRange)),
                fn ($q) => $q->whereBetween($dateType ?? 'confirmed_at', $dateRange)
            );

        if ($staffId) {
            $orderQuery->where('admin_id', $staffId);
        }

        if ($shippedAt instanceof Carbon) {
            $orderQuery->whereNotNull('shipped_at')
                ->whereDate('shipped_at', $shippedAt);
        }

        $productInOrders = [];

        $products = (clone $orderQuery)->get()
            ->when(! empty($statuses), fn ($collection) => $collection->whereIn('status', $statuses))
            ->flatMap(function ($order) use (&$productInOrders) {
                $products = json_decode(json_encode($order->products, JSON_UNESCAPED_UNICODE), true);

                foreach ($products as $product) {
                    // Count unique orders for each product
                    $productInOrders[$product['name']][$order->id] = 1;
                }

                return $products;
            })
            ->groupBy('name') // Group by name instead of id to avoid duplicates
            ->mapWithKeys(fn ($item, $name): array => [$name => [
                'id' => $item->first()['id'] ?? null,
                'name' => $name,
                'slug' => $item->first()['slug'] ?? '',
                'quantity' => (int) $item->sum('quantity'),
                'total' => (float) $item->sum(function ($product) {
                    // Use retail amounts when retail pricing is enabled
                    if (isOninda() && ! config('app.resell')) {
                        // Fallback: if retail_price is not available, use wholesale total
                        return (isset($product['retail_price']) && $product['retail_price']) ?
                            (float) $product['retail_price'] * (int) ($product['quantity'] ?? 0) :
                            (float) ($product['total'] ?? 0);
                    }

                    // Otherwise use wholesale amounts (original behavior)
                    return (float) ($product['total'] ?? 0);
                }),
                'purchase_cost' => (float) $item->sum(fn ($product): int|float => (float) ((isset($product['purchase_price']) && $product['purchase_price']) ? $product['purchase_price'] : ($product['price'] ?? 0)) * (int) ($product['quantity'] ?? 0)),
            ]])
            ->sortByDesc('quantity')
            ->all();

        return [
            'products' => $products,
            'productInOrders' => $productInOrders,
        ];
    }
}
