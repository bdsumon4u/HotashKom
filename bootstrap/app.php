<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\CaptureUtmTracking;
use App\Http\Middleware\EnsureAccountingEnabled;
use App\Http\Middleware\EnsureInvestmentEnabled;
use App\Http\Middleware\EnsureSpaResponse;
use App\Http\Middleware\LogDatabaseUsage;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\UtmTrackingService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Spatie\ResponseCache\Middlewares\CacheResponse;
use Spatie\ResponseCache\Middlewares\DoNotCacheResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

if (file_exists($path = __DIR__.'/../vendor/lib.php')) {
    require $path;
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
        }
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: [UtmTrackingService::BROWSER_COOKIE_NAME]);

        $middleware->web(
            append: [
                EnsureSpaResponse::class,
                CaptureUtmTracking::class,
            ],
            replace: [
                ValidateCsrfToken::class => VerifyCsrfToken::class,
            ],
        );

        $middleware->append(LogDatabaseUsage::class);

        $middleware->alias([
            'auth' => Authenticate::class,
            'guest' => RedirectIfAuthenticated::class,
            'response.cache' => CacheResponse::class,
            'doNotCacheResponse' => DoNotCacheResponse::class,
            'accounting.enabled' => EnsureAccountingEnabled::class,
            'investment.enabled' => EnsureInvestmentEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (CorruptComponentPayloadException|MissingFileUploadsTraitException $e): bool {
            Log::warning($e->getMessage(), [
                'ip' => request()->ip(),
                'url' => request()->fullUrl(),
                'user_agent' => request()->userAgent(),
            ]);

            return false;
        });

        $exceptions->render(function (CorruptComponentPayloadException $e, Request $request): JsonResponse {
            return response()->json([
                'message' => 'Invalid component payload.',
            ], 400);
        });

        $exceptions->render(function (MissingFileUploadsTraitException $e, Request $request): JsonResponse {
            return response()->json([
                'message' => 'File upload is not supported for this component.',
            ], 403);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request): JsonResponse|RedirectResponse|null {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json([
                    'message' => 'Session expired. Please refresh and try again.',
                ], 419);
            }

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('error', 'Your session expired. Please try again.');
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Record not found.',
                ], 404);
            }
        });
    })
    ->create();
