<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreMigrationExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MigrationExportController extends Controller
{
    public function __construct(public StoreMigrationExporter $exporter) {}

    public function manifest(Request $request): JsonResponse
    {
        if ($request->boolean('preview')) {
            return response()->json($this->exporter->summary())
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $includeOrders = $request->boolean('include_orders', true);
        $includeIntegrations = $request->boolean('include_integrations', true);
        $grant = (string) $request->query('grant', '');
        $expires = (int) $request->query('expires', 0);

        return response()->json(
            $this->exporter->export($includeOrders, $includeIntegrations, true, $grant, $expires > 0 ? $expires : null),
            200,
            ['Cache-Control' => 'private, no-store, max-age=0'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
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
