<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $cid = $request->header('X-Correlation-ID') ?: $request->header('X-Correlation-Id') ?: (string) Str::uuid7();
        $request->headers->set('X-Correlation-ID', $cid);

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $cid);

        return $response;
    }
}
