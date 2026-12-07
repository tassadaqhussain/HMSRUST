<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\SupportTicket;
use App\Modules\Platform\Models\SystemAnnouncement;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantSupportController extends Controller
{
    public function announcements(TenantContext $ctx): JsonResponse
    {
        Gate::authorize('hospital.profile.view');
        $tenantId = $ctx->tenantId();
        $rows = SystemAnnouncement::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('target_tenant_id')->orWhere('target_tenant_id', $tenantId))
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function tickets(Request $request): JsonResponse
    {
        Gate::authorize('support.tickets.view');
        $q = SupportTicket::with('comments')->orderByDesc('created_at');

        return response()->json($q->paginate($request->integer('per_page', 25)));
    }

    public function createTicket(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('support.tickets.manage');
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:4000'],
            'category' => ['required', 'string', 'max:60'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
        ]);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-'.strtoupper(Str::random(6)),
            'created_by' => Auth::id(),
            'subject' => $data['subject'],
            'description' => $data['description'],
            'category' => $data['category'],
            'priority' => $data['priority'],
            'status' => 'open',
        ]);

        $audit->record('support.ticket_created', 'support_ticket', $ticket->id, ['ticket_number' => $ticket->ticket_number]);

        return response()->json(['data' => $ticket], 201);
    }
}
