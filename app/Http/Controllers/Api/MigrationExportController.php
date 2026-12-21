<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreMigrationExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MigrationExportController extends Controller
{
    public function __construct(public StoreMigrationExporter $exporter) {}

    public function manifest(Request $request): JsonResponse|StreamedResponse
    {
        if ($request->boolean('preview')) {
            return response()->json($this->exporter->summary())
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $includeOrders = $request->boolean('include_orders', true);
        $includeIntegrations = $request->boolean('include_integrations', true);
        $grant = (string) $request->query('grant', '');
        $expires = (int) $request->query('expires', 0);

        $manifestPath = $this->exporter->writeManifestToTempFile(
            $includeOrders,
            $includeIntegrations,
            true,
            $grant,
            $expires > 0 ? $expires : null,
        );
        $size = filesize($manifestPath);

        return response()->stream(function () use ($manifestPath): void {
            $handle = fopen($manifestPath, 'rb');
            try {
                if ($handle !== false) {
                    fpassthru($handle);
                }
            } finally {
                if (is_resource($handle)) {
                    fclose($handle);
                }
                @unlink($manifestPath);
            }
        }, 200, array_filter([
            'Content-Type' => 'application/json',
            'Content-Length' => $size !== false ? (string) $size : null,
            'Cache-Control' => 'private, no-store, max-age=0',
        ]));
    }

    public function media(Request $request): BinaryFileResponse|JsonResponse
    {
        $path = (string) $request->query('path', '');
        $file = $this->exporter->resolveLocalMediaPath($path);

        if ($file === null) {
            return response()->json(['message' => 'Media file not found.'], 404);
        }

        $mime = mime_content_type($file) ?: 'application/octet-stream';

        return response()->file($file, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
