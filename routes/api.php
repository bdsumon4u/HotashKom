<?php

use App\Http\Controllers\Api\AddToCartTrackingController;
use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\ContactTrackingController;
use App\Http\Controllers\Api\ImageController;
use App\Http\Controllers\Api\LivewireCheckoutController;
use App\Http\Controllers\Api\MenuItemSortController;
use App\Http\Controllers\Api\MigrationExportController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ResellerController;
use App\Http\Controllers\Api\ResellerOrderController;
use App\Http\Controllers\Api\StorefrontController;
use App\Http\Controllers\Api\ViewContentTrackingController;
use App\Http\Middleware\VerifyMigrationExportAuth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::group(['as' => 'api.'], function (): void {
    Route::get('products', ProductController::class)->name('products');
    Route::get('images', [ImageController::class, 'index'])->name('images.index');
    Route::get('images/single', [ImageController::class, 'single'])->name('images.single');
    Route::get('images/multiple', [ImageController::class, 'multiple'])->name('images.multiple');
    Route::post('menu/{menu}/sort-items', [MenuItemSortController::class])->name('menu-items.sort');
    Route::get('orders', OrderController::class)->name('orders');
    Route::get('orders/{order}/admin-notes', [OrderController::class, 'adminNotes'])->name('orders.admin-notes');
    Route::get('purchases', PurchaseController::class)->name('purchases');
    Route::get('purchases/products', [PurchaseController::class, 'getProducts'])->name('purchases.products');
    Route::get('purchases/suppliers', [PurchaseController::class, 'getSuppliers'])->name('purchases.suppliers');

    Route::get('shop', [App\Http\Controllers\ProductController::class, 'index']);
    Route::get('menus', [ApiController::class, 'menus']);
    Route::get('search/suggestions.json', [ApiController::class, 'searchSuggestions']);
    Route::get('page/{page:slug}', [ApiController::class, 'page']);
    Route::get('slides', [ApiController::class, 'slides']);
    Route::get('services', [ApiController::class, 'services']);
    Route::get('sections', [ApiController::class, 'sections']);
    Route::get('sections/{section}/products', [ApiController::class, 'sectionProducts']);
    Route::get('shop/products', [ApiController::class, 'shopProducts']);
    Route::get('products/{slug}.json', [ApiController::class, 'product'])->name('product');
    Route::get('products/{product}/related.json', [ApiController::class, 'relatedProducts']);
    Route::get('areas/{city_id}', [ApiController::class, 'areas']);
    Route::get('categories', [ApiController::class, 'categories']);
    Route::get('categories/{slug}.json', [ApiController::class, 'category']);
    Route::get('products/{search}', [ApiController::class, 'products']);
    Route::get('settings', [ApiController::class, 'settings']);
    Route::get('pending-count/{admin}', [ApiController::class, 'pendingCount']);
    Route::post('pathao-webhook', [ApiController::class, 'pathaoWebhook']);
    Route::post('steadfast-webhook', [ApiController::class, 'steadfastWebhook']);
    Route::post('redx-webhook', [ApiController::class, 'redxWebhook']);
    Route::post('paperfly-webhook', [ApiController::class, 'paperflyWebhook']);
    Route::post('checkout', LivewireCheckoutController::class);
    Route::get('orders/{order}', [ApiController::class, 'order']);
    Route::post('track-contact', ContactTrackingController::class)->name('track-contact');
    Route::post('track-add-to-cart', AddToCartTrackingController::class)->name('track-add-to-cart');
    Route::post('track-view-content', ViewContentTrackingController::class)->name('track-view-content');
    Route::get('resellers', ResellerController::class)->name('resellers');
    Route::put('resellers/{id}', [ResellerController::class, 'update'])->name('resellers.update');
    Route::delete('resellers/{id}', [ResellerController::class, 'destroy'])->name('resellers.destroy');
    Route::post('resellers/{id}/toggle-verify', [ResellerController::class, 'toggleVerify'])->name('resellers.toggle-verify');
    Route::post('reseller/orders/place', [ResellerOrderController::class, 'placeOrder'])
        ->name('api.reseller.orders.place');

    Route::prefix('migration')->name('migration.')->middleware(VerifyMigrationExportAuth::class)->group(function (): void {
        Route::get('manifest', [MigrationExportController::class, 'manifest'])->name('manifest');
        Route::get('media', [MigrationExportController::class, 'media'])->name('media');
    });

    // Storefront API (for Stylon Next.js frontend)
    Route::prefix('storefront')->name('storefront.')->middleware('response.cache')->group(function (): void {
        Route::get('settings', [StorefrontController::class, 'settings'])->name('settings');
        Route::get('slides', [StorefrontController::class, 'slides'])->name('slides');
        Route::get('categories', [StorefrontController::class, 'categories'])->name('categories');
        Route::get('categories/nested', [StorefrontController::class, 'categoriesNested'])->name('categories.nested');
        Route::get('products', [StorefrontController::class, 'products'])->name('products');
        Route::get('products/{slug}', [StorefrontController::class, 'product'])->name('product');
        Route::get('products/{slug}/related', [StorefrontController::class, 'relatedProducts'])->name('product.related');
        Route::get('products/{product:slug}/reviews', [StorefrontController::class, 'reviews'])->name('product.reviews');
        Route::post('products/{product:slug}/reviews', [StorefrontController::class, 'submitReview'])->name('product.reviews.store');
        Route::post('checkout', [StorefrontController::class, 'checkout'])->name('checkout');
        Route::post('save-checkout-progress', [StorefrontController::class, 'saveCheckoutProgress'])->name('save-checkout-progress');
        Route::get('pages/{slug}', [StorefrontController::class, 'page'])->name('page');
        Route::get('menus', [StorefrontController::class, 'menus'])->name('menus');
        Route::get('home-sections', [StorefrontController::class, 'homeSections'])->name('home-sections');
        Route::get('home-sections/{section}/products', [StorefrontController::class, 'homeSectionProducts'])->name('home-sections.products');
    });
});
