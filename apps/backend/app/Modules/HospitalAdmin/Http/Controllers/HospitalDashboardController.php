<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\Department;
use App\Modules\HospitalAdmin\Models\ServiceCatalogItem;
use App\Modules\Platform\Models\SystemAnnouncement;
use App\Modules\Platform\Models\TenantModuleLicense;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class HospitalDashboardController extends Controller
{
    public function show(TenantContext $ctx): JsonResponse
    {
        Gate::authorize('hospital.profile.view');
        $tenantId = $ctx->tenantId();
        abort_unless($tenantId, 403, 'Hospital context required.');

        $branches = Branch::orderBy('code')->get();
        $deptCounts = Department::select('branch_id', DB::raw('count(*) as count'))
            ->groupBy('branch_id')
            ->pluck('count', 'branch_id');

        $announcements = SystemAnnouncement::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('target_tenant_id')->orWhere('target_tenant_id', $tenantId))
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $recentAudit = AuditLog::orderByDesc('seq')->limit(8)->get([
            'seq', 'id', 'actor_id', 'action', 'entity_type', 'entity_id', 'occurred_at',
        ]);

        return response()->json([
            'data' => [
                'metrics' => [
                    'active_branches' => $branches->where('is_active', true)->count(),
                    'total_branches' => $branches->count(),
                    'active_departments' => Department::where('is_active', true)->count(),
                    'active_staff' => User::where('user_type', 'staff')->where('status', 'active')->count(),
                    'active_services' => ServiceCatalogItem::where('is_active', true)->count(),
                    'enabled_modules_count' => TenantModuleLicense::where('is_enabled', true)->count(),
                ],
                'branch_breakdown' => $branches->map(fn (Branch $b) => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'branch_type' => $b->branch_type,
                    'departments_count' => (int) ($deptCounts[$b->id] ?? 0),
                    'is_active' => $b->is_active,
                ])->values(),
                'announcements' => $announcements,
                'recent_audit_logs' => $recentAudit,
            ],
        ]);
    }
}
