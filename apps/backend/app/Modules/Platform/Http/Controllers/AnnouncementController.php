<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\SystemAnnouncement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('platform.tenants.view');

        return response()->json(SystemAnnouncement::orderByDesc('created_at')->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.announcements.manage');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:2000'],
            'severity' => ['required', Rule::in(['info', 'warning', 'critical'])],
            'target_tenant_id' => ['nullable', 'uuid', 'exists:tenants,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $row = SystemAnnouncement::create(array_merge($data, ['created_by' => Auth::id()]));
        $audit->record('platform.announcement_created', 'system_announcement', $row->id);

        return response()->json(['data' => $row], 201);
    }

    public function update(Request $request, SystemAnnouncement $announcement, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.announcements.manage');
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:180'],
            'body' => ['sometimes', 'string', 'max:2000'],
            'severity' => ['sometimes', Rule::in(['info', 'warning', 'critical'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $announcement->fill($data)->save();
        $audit->record('platform.announcement_updated', 'system_announcement', $announcement->id);

        return response()->json(['data' => $announcement]);
    }

    public function destroy(SystemAnnouncement $announcement, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.announcements.manage');
        $id = $announcement->id;
        $announcement->delete();
        $audit->record('platform.announcement_deleted', 'system_announcement', $id);

        return response()->json(['data' => ['deleted' => true]]);
    }
}
