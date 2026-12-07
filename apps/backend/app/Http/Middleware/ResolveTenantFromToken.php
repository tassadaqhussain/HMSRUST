<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs BEFORE auth:sanctum. The tenant comes from the server-side token record
 * (never from headers/body), so RLS can expose the user row to the authenticator.
 */
class ResolveTenantFromToken
{
    public function __construct(private TenantContext $ctx) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->ctx->clear();
        if ($plain = $request->bearerToken()) {
            // tokens table is intentionally not tenant-scoped; lookup is by hashed secret.
            $token = PersonalAccessToken::findToken($plain);
            if ($token) {
                $this->ctx->set($token->tenant_id, $token->tenant_id === null);
            }
        }
        try {
            return $next($request);
        } finally {
            try {
                $this->ctx->clear();
            } catch (\Throwable) {
                // Do not mask an aborted DB transaction error during request cleanup.
            }
        }
    }
}
