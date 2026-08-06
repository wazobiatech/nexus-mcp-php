<?php

namespace Wazobia\NexusMcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Registers the three standard Nexus MCP endpoints on a Laravel router.
 *
 *   GET  /health          — K8s liveness probe (no HMAC)
 *   GET  /mcp/manifest    — Returns manifest JSON (HMAC-protected)
 *   POST /mcp/call        — Invoke a named tool (HMAC-protected)
 *
 * Usage in routes/api.php or a dedicated mcp.php route file:
 *
 *   McpRouter::register(
 *       manifest: $manifest,
 *       tools:    $tools,
 *       secret:   env('MCP_HMAC_SECRET'),
 *   );
 *
 * By default routes are prefixed with nothing (root level), but you can
 * pass a prefix:
 *
 *   McpRouter::register($manifest, $tools, $secret, prefix: 'api');
 */
class McpRouter
{
    /**
     * Register health, manifest, and tool-call routes.
     *
     * @param Manifest|array<string, mixed> $manifest    Service manifest — either the
     *                                                  typed Manifest DTO or a pre-built
     *                                                  associative array. The array form
     *                                                  lets callers include catalog fields
     *                                                  (does_not_own, emits, ...) without
     *                                                  constructing the typed DTO.
     * @param McpToolDefinition[]           $tools       Tool definitions with handlers
     * @param string                        $secret      HMAC secret (from MCP_HMAC_SECRET env var)
     * @param string                        $prefix      Optional route prefix (default: empty)
     * @param array                         $healthExtra Extra fields merged into the /health response.
     *                                                  e.g. ['server' => 'muse-mcp', 'version' => '1.0.0',
     *                                                         'timestamp' => now()->toISOString()]
     */
    public static function register(
        Manifest|array $manifest,
        array $tools,
        string $secret,
        string $prefix = '',
        array $healthExtra = [],
    ): void {
        $trimmedPrefix = trim($prefix, '/');

        // Health endpoint — OUTSIDE HMAC group (kubelet probes have no signature)
        $healthPath = $trimmedPrefix ? "/{$trimmedPrefix}/health" : '/health';
        Route::get($healthPath, function () use ($healthExtra): JsonResponse {
            return response()->json(array_merge(['status' => 'ok'], $healthExtra));
        });

        // Bind secret via container — avoids the middleware-param comma-truncation footgun
        // (Laravel's param parser splits on commas; hex/base64 secrets are safe today
        //  but an arbitrary secret containing a comma would be silently truncated).
        app()->singleton('nexus-mcp.hmac_secret', static fn () => $secret);

        // Build name→definition map once; avoids O(n) scan per request.
        $toolMap = [];
        foreach ($tools as $tool) {
            $toolMap[$tool->name] = $tool;
        }

        // Normalise the manifest to an array once — the route handler can
        // then return it as-is without re-serialising on every request.
        $manifestArray = $manifest instanceof Manifest ? $manifest->toArray() : $manifest;

        Route::middleware(HmacMiddleware::class)
            ->prefix($trimmedPrefix)
            ->group(function () use ($manifestArray, $toolMap): void {

                // GET /mcp/manifest
                Route::get('/mcp/manifest', function () use ($manifestArray): JsonResponse {
                    return response()->json($manifestArray);
                });

                // POST /mcp/call
                Route::post('/mcp/call', function (Request $request) use ($toolMap): JsonResponse {
                    $body      = $request->json()->all();
                    $toolName  = $body['tool'] ?? null;
                    $arguments = $body['arguments'] ?? [];

                    if (! $toolName) {
                        return response()->json(['error' => 'missing tool name'], 400);
                    }

                    $definition = $toolMap[$toolName] ?? null;

                    if ($definition === null) {
                        return response()->json(['error' => "tool not found: {$toolName}"], 404);
                    }

                    if (! is_callable($definition->handler)) {
                        return response()->json(
                            ['error' => "tool has no handler: {$toolName}"],
                            501,
                        );
                    }

                    try {
                        $result = ($definition->handler)($arguments, [
                            'headers' => $request->headers->all(),
                            'method'  => $request->method(),
                            'path'    => $request->getPathInfo(),
                        ]);

                        return response()->json(['result' => $result]);
                    } catch (\Throwable $e) {
                        // Log the full exception internally; never leak internals to the caller.
                        Log::error('MCP tool handler threw an exception', [
                            'tool'      => $toolName,
                            'exception' => $e,
                        ]);

                        return response()->json(['error' => 'internal server error'], 500);
                    }
                });
            });
    }
}
