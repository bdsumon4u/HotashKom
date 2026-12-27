<?php

use App\Services\WholesalerOrderForwarder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['app.oninda_url' => 'https://wholesaler.test', 'database.connections.sqlite.password' => 'shop-db-password']);
});

function shopOrder(): int
{
    return (int) DB::table('orders')->insertGetId([
        'name' => 'Buyer', 'phone' => '+8801810000001', 'address' => 'Dhaka', 'status' => 'CONFIRMED', 'status_at' => now(), 'source_id' => 0,
        'products' => json_encode(['3' => ['id' => 3, 'source_id' => 700, 'name' => 'Shirt', 'quantity' => 2, 'price' => 150]]),
        'data' => json_encode(['shipping_area' => 'Inside Dhaka', 'shipping_cost' => 70, 'discount' => 10, 'coupon_discount' => 5]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function savedNumber(int $orderId): ?int
{
    return DB::table('orders')->where('id', $orderId)->value('source_id');
}

it('sends the signed order and saves the number the wholesaler gives it', function (): void {
    $id = shopOrder();
    Http::fake(['wholesaler.test/*' => Http::response(['order_id' => [$id], 'orders' => [$id => 901]])]);

    app(WholesalerOrderForwarder::class)->forward([$id], 'www.shop.test');

    expect(savedNumber($id))->toBe(901);
    Http::assertSent(function (Request $request) use ($id): bool {
        return $request->header('X-Shop-Signature')[0] === hash_hmac('sha256', $request->body(), 'shop-db-password')
            && $request['order_id'] === [$id] && $request['domain'] === 'shop.test'
            && $request['orders'][0]['discount'] === 15
            && $request['orders'][0]['items'][0] === ['source_id' => 700, 'name' => 'Shirt', 'quantity' => 2, 'price' => 150];
    });
});

it('leaves the number to a HotashKom wholesaler, which writes it itself', function (): void {
    $id = shopOrder();
    Http::fake(['wholesaler.test/*' => Http::response(['message' => 'Order placement initiated successfully', 'order_id' => [$id]])]);

    app(WholesalerOrderForwarder::class)->forward([$id], 'shop.test');

    expect(savedNumber($id))->toBe(0);
});

it('frees an order that was not accepted so it can be sent again', function (array $body, int $status): void {
    $id = shopOrder();
    Http::fake(['wholesaler.test/*' => Http::response($status === 200 ? ['orders' => [], 'errors' => [$id => 'Out of stock.']] : $body, $status)]);

    expect(fn () => app(WholesalerOrderForwarder::class)->forward([$id], 'shop.test'))->toThrow(Exception::class);
    expect(savedNumber($id))->toBeNull();
})->with([
    'refused order' => [[], 200],
    'failed request' => [['message' => 'No'], 422],
]);
