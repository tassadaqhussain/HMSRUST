<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Services\AuditService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('audit.logs.view');
        $request->validate(['per_page' => ['integer', 'between:1,100']]);
        $page = AuditLog::query()->orderByDesc('seq')->paginate($request->integer('per_page', 50));

        return response()->json($page->through(fn ($l) => $l->only([
            'seq', 'id', 'actor_id', 'action', 'entity_type', 'entity_id', 'metadata', 'occurred_at', 'entry_hash',
        ])));
    }

    public function verify(AuditService $audit, TenantContext $ctx): JsonResponse
    {
        Gate::authorize('audit.logs.verify');
        $broken = $audit->firstBrokenEntry($ctx->tenantId());

        return response()->json(['data' => ['intact' => $broken === null, 'first_broken_seq' => $broken]]);
    }
}
