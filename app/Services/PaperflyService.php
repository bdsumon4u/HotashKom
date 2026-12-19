<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class PaperflyService
{
    private const ORDER_CREATE_URL = 'https://api.paperfly.com.bd/merchant/api/service/new_order_v2.php';

    private const DEFAULT_PAPERFLY_KEY = 'Paperfly_~La?Rj73FcLm';

    /**
     * Create a parcel order in Paperfly and update the local order with tracking details.
     *
     * @return array<string, mixed>
     */
    public function createOrder(Order $order, float $collectionAmount): array
    {
        $paperfly = setting('Paperfly');

        if (! config('paperfly.enabled') || ! ($paperfly->enabled ?? false)) {
            throw new RuntimeException('Paperfly courier is not enabled.');
        }

        if (empty($paperfly->username) || empty($paperfly->password) || empty($paperfly->store_name)) {
            throw new RuntimeException('Paperfly credentials are not configured.');
        }

        $paperflyKey = ! empty($paperfly->key) ? (string) $paperfly->key : self::DEFAULT_PAPERFLY_KEY;

        $payload = [
            'merchantOrderReference' => $this->merchantOrderReference($order),
            'storeName' => (string) $paperfly->store_name,
            'productBrief' => $this->buildProductBrief($order),
            'packagePrice' => (string) $collectionAmount,
            'max_weight' => (string) ($order->data['weight'] ?? 0.5),
            'customerName' => $order->name ?: 'N/A',
            'customerAddress' => $order->address ?: 'N/A',
            'customerPhone' => $this->formatPhone((string) $order->phone),
        ];

        $response = Http::withBasicAuth((string) $paperfly->username, (string) $paperfly->password)
            ->withHeaders([
                'paperflykey' => $paperflyKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->timeout(15)
            ->post(self::ORDER_CREATE_URL, $payload);

        $data = $response->json() ?? [];
        $trackingNumber = data_get($data, 'success.tracking_number');

        if ($response->failed() || (int) data_get($data, 'response_code') !== 200 || empty($trackingNumber)) {
            Log::error('Paperfly API Error', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'body' => $response->body(),
                'decoded' => $data,
            ]);

            $errorMessage = data_get($data, 'error.message')
                ?? data_get($data, 'message')
                ?? 'Paperfly order creation failed.';

            throw new RuntimeException((string) $errorMessage);
        }

        $order->update([
            'status' => 'SHIPPING',
            'shipped_at' => now()->toDateTimeString(),
            'status_at' => now()->toDateTimeString(),
            'data' => array_filter([
                'consignment_id' => (string) $trackingNumber,
                'tracking_code' => data_get($data, 'success.tracking_barcode'),
            ], fn ($value): bool => $value !== null && $value !== ''),
        ]);

        return $data;
    }

    public function merchantOrderReference(Order $order): string
    {
        return (string) (setting('show_option')->invoice_prefix ?? '').$order->id;
    }

    protected function buildProductBrief(Order $order): string
    {
        $brief = collect((array) $order->products)
            ->map(function ($product): string {
                $name = trim((string) ($product->name ?? ''));
                if ($name === '') {
                    return '';
                }

                return ((int) ($product->quantity ?? 1)).'x '.$name;
            })
            ->filter()
            ->implode(', ');

        if ($brief === '') {
            return 'Order #'.$order->id;
        }

        return Str::limit($brief, 250, '');
    }

    protected function formatPhone(string $phone): string
    {
        if (Str::startsWith($phone, '+88')) {
            return Str::after($phone, '+88');
        }

        return $phone;
    }
}
