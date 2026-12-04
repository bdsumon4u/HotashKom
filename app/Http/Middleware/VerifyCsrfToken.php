<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as Middleware;
use Illuminate\Http\Request;

class VerifyCsrfToken extends Middleware
{
    /**
     * Public storefront routes that may be submitted by unauthenticated guests
     * from proxy-cached or BFcache-restored pages (e.g., Varnish or Facebook In-App Browser).
     *
     * @var array<int, string>
     */
    protected array $guestStorefrontExcept = [
        'cart/add',
        'save-checkout-progress',
        'checkout',
        'lp/*/checkout',
        'leads',
        'products/*/reviews',
    ];

    /**
     * Public storefront Livewire components safe for unauthenticated guest updates.
     *
     * @var array<int, string>
     */
    protected array $guestStorefrontComponents = [
        'cart-count',
        'cart-box',
        'product-detail',
        'product-card',
        'filter-sidebar',
        'checkout',
        'fabricator.checkout',
    ];

    /**
     * Determine if the request has a URI that should be excluded from CSRF verification.
     *
     * @param  Request  $request
     */
    #[\Override]
    protected function inExceptArray($request): bool
    {
        if (parent::inExceptArray($request)) {
            return true;
        }

        if ($this->hasAuthenticatedSession()) {
            return false;
        }

        foreach ($this->guestStorefrontExcept as $except) {
            if ($request->fullUrlIs($except) || $request->is($except)) {
                return true;
            }
        }

        if ($request->is('livewire/update')) {
            return $this->isGuestStorefrontLivewireRequest($request);
        }

        return false;
    }

    /**
     * Determine if any session-backed guard is currently authenticated.
     */
    protected function hasAuthenticatedSession(): bool
    {
        return auth('admin')->check()
            || auth('user')->check()
            || auth('investor')->check();
    }

    /**
     * Allow unauthenticated Livewire updates only when every component belongs to the public storefront.
     */
    protected function isGuestStorefrontLivewireRequest(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $componentPayload) {
            if (! is_array($componentPayload) || ! is_string($componentPayload['snapshot'] ?? null)) {
                return false;
            }

            $snapshot = json_decode($componentPayload['snapshot'], true);
            $name = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;

            if (! is_string($name) || ! in_array($name, $this->guestStorefrontComponents, true)) {
                return false;
            }
        }

        return true;
    }
}
