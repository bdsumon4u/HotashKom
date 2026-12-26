<?php

use App\Jobs\CleanupDuplicateRelationships;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Schedule queue worker to run every minute
Schedule::command('queue:work --timeout=90 --tries=3 --sleep=1 --stop-when-empty')
    ->everyMinute()
    ->withoutOverlapping();

// Cleanup duplicate relationships command
Artisan::command('resellers:cleanup-duplicates {--product-id= : Clean up duplicates for a specific product ID}', function (): void {
    $productId = $this->option('product-id');

    $this->info('Starting cleanup of duplicate relationships...');

    if ($productId) {
        $this->info("Cleaning up duplicates for product ID: {$productId}");
        dispatch(new CleanupDuplicateRelationships((int) $productId));
    } else {
        $this->info('Cleaning up duplicates for all products...');
        dispatch(new CleanupDuplicateRelationships);
    }

    $this->info('Cleanup job dispatched successfully!');
    $this->info('Check the logs for progress and results.');
})->purpose('Clean up duplicate relationships in reseller databases');

// Schedule Oninda order API dispatch every 30 minutes
Schedule::command('oninda:dispatch-orders')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('sync:reseller-order-status --pending')
    ->everyFiveMinutes()
    ->when(fn (): bool => isOninda() && (bool) config('app.resell'))
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('sitemap:generate')
    ->daily()
    ->withoutOverlapping()
    ->runInBackground();

if (config('investment.enabled', false)) {
    Schedule::command('investment:process-installments')
        ->dailyAt('00:05')
        ->withoutOverlapping()
        ->runInBackground();
}
