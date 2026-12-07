<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\SupportTicket;
use App\Modules\Platform\Models\SupportTicketComment;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PlatformSupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('support.tickets.view');
        $q = SupportTicket::with('comments')->orderByDesc('created_at');
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        $page = $q->paginate($request->integer('per_page', 25));
        $tenantNames = Tenant::pluck('name', 'id');

        return response()->json($page->through(fn (SupportTicket $t) => array_merge($t->toArray(), [
            'tenant_name' => $tenantNames[$t->tenant_id] ?? 'Unknown',
        ])));
    }

    public function update(Request $request, SupportTicket $supportTicket, AuditService $audit): JsonResponse
    {
        Gate::authorize('support.tickets.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
        ]);
        if (($data['status'] ?? null) === 'resolved') {
            $data['resolved_at'] = now();
        }
        $supportTicket->fill($data)->save();
        $audit->record('platform.support_ticket_updated', 'support_ticket', $supportTicket->id, $data);

        return response()->json(['data' => $supportTicket->load('comments')]);
    }

    public function addComment(Request $request, SupportTicket $supportTicket, AuditService $audit): JsonResponse
    {
        Gate::authorize('support.tickets.manage');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);
        $comment = SupportTicketComment::create([
            'ticket_id' => $supportTicket->id,
            'author_id' => Auth::id(),
            'author_name' => Auth::user()?->name ?? 'Platform Support',
            'body' => $data['body'],
            'is_internal' => $data['is_internal'] ?? false,
        ]);
        $audit->record('platform.support_ticket_commented', 'support_ticket', $supportTicket->id);

        return response()->json(['data' => $comment], 201);
    }
}
