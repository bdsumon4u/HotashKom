<?php

namespace App\Jobs;

use App\Services\WholesalerOrderForwarder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CallOnindaOrderApi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        protected int $orderId
    ) {}

    public function handle(): void
    {
        if (isOninda()) {
            return;
        }

        try {
            app(WholesalerOrderForwarder::class)->forward([$this->orderId], (string) parse_url((string) config('app.url'), PHP_URL_HOST));
        } catch (\Exception $e) {
            Log::warning('Order was not sent to the wholesaler.', ['order_id' => $this->orderId, 'reason' => $e->getMessage()]);
        }
    }
}
