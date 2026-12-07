<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\SupportTicket;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redis;

class PlatformDashboardController extends Controller
{
    public function show(): JsonResponse
    {
        Gate::authorize('platform.tenants.view');

        $dbHealthy = true;
        try {
            DB::select('SELECT 1');
        } catch (\Throwable) {
            $dbHealthy = false;
        }

        $redisHealthy = true;
        try {
            Redis::connection()->ping();
        } catch (\Throwable) {
            $redisHealthy = false;
        }

        $maintenance = DB::table('platform_settings')->where('key', 'maintenance_mode')->first();
        $maintenanceVal = $maintenance ? json_decode($maintenance->value, true) : ['enabled' => false];

        return response()->json([
            'data' => [
                'metrics' => [
                    'total_tenants' => Tenant::count(),
                    'active_tenants' => Tenant::where('status', 'active')->count(),
                    'pending_tenants' => Tenant::where('status', 'pending')->count(),
                    'trial_tenants' => Tenant::where('status', 'trial')->count(),
                    'suspended_tenants' => Tenant::where('status', 'suspended')->count(),
                    'open_support_tickets' => SupportTicket::whereIn('status', ['open', 'in_progress', 'waiting_customer'])->count(),
                    'active_plans' => SubscriptionPlan::where('is_active', true)->count(),
                ],
                'health' => [
                    'database' => $dbHealthy ? 'healthy' : 'degraded',
                    'redis' => $redisHealthy ? 'healthy' : 'degraded',
                    'maintenance_mode' => (bool) ($maintenanceVal['enabled'] ?? false),
                ],
                'recent_tenants' => Tenant::orderByDesc('created_at')->limit(6)->get(),
                'recent_audit_logs' => AuditLog::orderByDesc('seq')->limit(8)->get([
                    'seq', 'id', 'tenant_id', 'actor_id', 'action', 'entity_type', 'entity_id', 'occurred_at',
                ]),
            ],
        ]);
    }
}
