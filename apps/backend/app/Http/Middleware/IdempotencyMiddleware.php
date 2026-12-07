<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');
        if (! $key) {
            return $next($request);
        }

        $tenantId = app(TenantContext::class)->tenantId();
        $userId = $request->user()?->id;
        $path = '/'.$request->path();

        $existing = DB::table('idempotency_keys')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('key', $key)
            ->where('method', $request->method())
            ->where('path', $path)
            ->where('expires_at', '>', now())
            ->first();

        if ($existing) {
            $body = $existing->response_body ? json_decode($existing->response_body, true) : null;

            return response()->json($body, (int) $existing->response_status)
                ->header('Idempotency-Replayed', 'true');
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            $content = $response->getContent();
            $decoded = is_string($content) ? json_decode($content, true) : null;
            DB::table('idempotency_keys')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'key' => substr($key, 0, 128),
                'method' => $request->method(),
                'path' => substr($path, 0, 255),
                'response_status' => $response->getStatusCode(),
                'response_body' => $decoded !== null ? json_encode($decoded) : null,
                'expires_at' => now()->addHours(24),
                'created_at' => now(),
            ]);
        }

        return $response;
    }
}
