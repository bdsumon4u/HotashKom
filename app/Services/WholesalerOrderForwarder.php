<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends this shop's orders to its wholesaler. The request names the orders, which is all a
 * HotashKom wholesaler reads, and also carries them in full for an EcomBooster wholesaler,
 * which has no access to this database. The signature key is this shop's database password:
 * the wholesaler already holds it for this reseller, so shops need no new setting.
 */
class WholesalerOrderForwarder
{
    /**
     * An order that could not be sent gets its source_id cleared, so it can be sent again.
     *
     * @param  list<int>  $orderIds
     */
    public function forward(array $orderIds, string $domain): void
    {
        $orderIds = array_values(array_map('intval', $orderIds));
        $body = json_encode([
            'order_id' => $orderIds,
            'domain' => preg_replace('/^www\./', '', $domain),
            'orders' => Order::query()->whereKey($orderIds)->get()->map(fn (Order $order): array => $this->describe($order))->values()->all(),
        ], JSON_THROW_ON_ERROR);
        $endpoint = config('app.oninda_url').'/api/reseller/orders/place';
        $password = (string) config('database.connections.'.config('database.default').'.password');

        info('Calling Oninda order API: '.$endpoint, ['order_id' => $orderIds, 'domain' => $domain]);

        try {
            $response = Http::withHeaders(['X-Shop-Signature' => hash_hmac('sha256', $body, $password)])
                ->withBody($body, 'application/json')
                ->acceptJson()
                ->withOptions(['allow_redirects' => ['strict' => true]])
                ->post($endpoint);

            info('Oninda order API response', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            $response->throw();
        } catch (\Exception $e) {
            $this->release($orderIds);

            throw $e;
        }

        // A HotashKom wholesaler answers without numbers and writes them into this database itself.
        $numbers = $response->json('orders');
        if (! is_array($numbers)) {
            return;
        }
        foreach ($numbers as $orderId => $wholesaleId) {
            DB::table('orders')->where('id', (int) $orderId)->update(['source_id' => (int) $wholesaleId]);
        }

        $refused = (array) $response->json('errors');
        if ($refused !== []) {
            $this->release(array_keys($refused));

            throw new RuntimeException(collect($refused)->map(fn (string $reason, int|string $id): string => 'Order #'.$id.': '.$reason)->implode(' '));
        }
    }

    /**
     * @param  list<int|string>  $orderIds
     */
    private function release(array $orderIds): void
    {
        DB::table('orders')->whereIntegerInRaw('id', $orderIds)->where('source_id', 0)->update(['source_id' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Order $order): array
    {
        $lines = collect((array) $order->products)->map(fn ($line): array => (array) $line);
        $sources = Product::query()->whereKey($lines->pluck('id')->filter()->all())->pluck('source_id', 'id');
        $data = (array) $order->data;

        return [
            'id' => $order->id,
            'status' => $order->status,
            'name' => $order->name,
            'phone' => $order->phone,
            'email' => $order->email,
            'address' => $order->address,
            'note' => $order->note,
            'shipping_area' => $data['shipping_area'] ?? '',
            'shipping_cost' => (float) ($data['shipping_cost'] ?? 0),
            'advanced' => (float) ($data['advanced'] ?? 0),
            'discount' => (float) ($data['discount'] ?? 0) + (float) ($data['coupon_discount'] ?? 0),
            'items' => $lines->map(fn (array $line): array => [
                // Null for a product of this shop's own, which the wholesaler does not supply.
                'source_id' => ($line['source_id'] ?? $sources[$line['id'] ?? 0] ?? null) ?: null,
                'name' => (string) ($line['name'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'price' => (float) ($line['price'] ?? 0),
            ])->values()->all(),
        ];
    }
}
