<?php

namespace App\Http\Middleware;

use App\Services\StoreMigrationExporter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMigrationExportAuth
{
    public function __construct(public StoreMigrationExporter $exporter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $validSignature = $request->routeIs('api.migration.media')
            ? $request->hasValidSignature()
            : $request->hasValidSignatureWhileIgnoring(['preview', 'include_orders', 'include_integrations']);

        if (! $validSignature) {
            return response()->json(['message' => 'Invalid or expired signed migration URL.'], 401);
        }

        $grant = (string) $request->query('grant', '');
        if ($grant === '' || ! $this->exporter->verifyGrant($grant)) {
            return response()->json(['message' => 'This migration link is invalid or has expired. Generate a new link with php artisan hotashkom:migration-link.'], 401);
        }

        return $next($request);
    }
}
