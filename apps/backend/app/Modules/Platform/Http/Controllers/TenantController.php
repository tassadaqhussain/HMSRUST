<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Models\TenantModuleLicense;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('platform.tenants.view');
        $q = Tenant::query()->orderByDesc('created_at');
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }
        $page = $q->paginate($request->integer('per_page', 25));

        $tenantIds = $page->getCollection()->pluck('id');
        $plans = SubscriptionPlan::pluck('name', 'id');
        $branchCounts = DB::table('branches')->whereIn('tenant_id', $tenantIds)->select('tenant_id', DB::raw('count(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id');
        $userCounts = DB::table('users')->whereIn('tenant_id', $tenantIds)->select('tenant_id', DB::raw('count(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id');

        return response()->json($page->through(fn (Tenant $t) => array_merge($t->toArray(), [
            'plan_name' => $t->subscription_plan_id ? ($plans[$t->subscription_plan_id] ?? null) : null,
            'branches_count' => (int) ($branchCounts[$t->id] ?? 0),
            'users_count' => (int) ($userCounts[$t->id] ?? 0),
        ])));
    }

    public function show(Tenant $tenant): JsonResponse
    {
        Gate::authorize('platform.tenants.view');
        $licenses = TenantModuleLicense::where('tenant_id', $tenant->id)->orderBy('module_code')->get();
        $plan = $tenant->subscription_plan_id ? SubscriptionPlan::find($tenant->subscription_plan_id) : null;

        return response()->json([
            'data' => array_merge($tenant->toArray(), [
                'plan' => $plan,
                'module_licenses' => $licenses,
            ]),
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', 'unique:tenants,code'],
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['required', 'email', 'max:180'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', 'string', 'size:3'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'subscription_plan_id' => ['nullable', 'uuid', 'exists:subscription_plans,id'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:12'],
        ]);

        $tenant = DB::transaction(function () use ($data) {
            $plan = ! empty($data['subscription_plan_id'])
                ? SubscriptionPlan::find($data['subscription_plan_id'])
                : SubscriptionPlan::where('is_active', true)->first();

            $tenant = new Tenant();
            $tenant->forceFill([
                'code' => $data['code'],
                'name' => $data['name'],
                'legal_name' => $data['legal_name'] ?? null,
                'contact_email' => $data['contact_email'],
                'contact_phone' => $data['contact_phone'] ?? null,
                'timezone' => $data['timezone'],
                'currency' => strtoupper($data['currency']),
                'locale' => $data['locale'] ?? 'en',
                'subscription_plan_id' => $plan?->id,
                'status' => 'pending',
                'branding' => ['primary' => '#2563EB', 'hospitalShortName' => $data['code']],
                'settings' => [],
            ])->save();

            app(TenantContext::class)->run($tenant->id, function () use ($tenant, $plan, $data) {
                $modules = $plan?->included_modules ?? ['hospital_admin', 'audit'];
                foreach ($modules as $mod) {
                    TenantModuleLicense::create([
                        'tenant_id' => $tenant->id,
                        'module_code' => $mod,
                        'is_enabled' => true,
                        'enabled_at' => now(),
                    ]);
                }

                Branch::create([
                    'code' => 'MAIN',
                    'name' => $data['name'].' — Main Campus',
                    'branch_type' => 'main',
                    'timezone' => $data['timezone'],
                    'is_active' => true,
                ]);

                $admin = new User();
                $admin->forceFill([
                    'tenant_id' => $tenant->id,
                    'user_type' => 'staff',
                    'name' => $data['admin_name'],
                    'email' => $data['admin_email'],
                    'password' => $data['admin_password'],
                    'status' => 'active',
                    'email_verified_at' => now(),
                ])->save();

                $role = Role::withoutGlobalScopes()->whereNull('tenant_id')->where('code', 'hospital_admin')->first();
                if ($role) {
                    DB::table('user_roles')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenant->id,
                        'user_id' => $admin->id,
                        'role_id' => $role->id,
                        'branch_id' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

            return $tenant;
        });

        $audit->record('platform.tenant_onboarded', 'tenant', $tenant->id, ['code' => $tenant->code]);

        return response()->json(['data' => $tenant], 201);
    }

    public function update(Request $request, Tenant $tenant, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:180'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'subscription_plan_id' => ['nullable', 'uuid', 'exists:subscription_plans,id'],
            'timezone' => ['sometimes', 'timezone:all'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ]);
        $tenant->fill($data)->save();
        $audit->record('platform.tenant_updated', 'tenant', $tenant->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $tenant]);
    }

    public function approve(Request $request, Tenant $tenant, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'trial'])],
            'trial_days' => ['sometimes', 'integer', 'between:1,90'],
        ]);
        $target = $data['status'] ?? 'active';
        $tenant->forceFill([
            'status' => $target,
            'trial_ends_at' => $target === 'trial' ? now()->addDays($data['trial_days'] ?? 14) : null,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        $audit->record('platform.tenant_approved', 'tenant', $tenant->id, ['status' => $target]);

        return response()->json(['data' => $tenant]);
    }

    public function suspend(Request $request, Tenant $tenant, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $tenant->forceFill([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => $data['reason'],
        ])->save();

        DB::table('personal_access_tokens')->where('tenant_id', $tenant->id)->delete();
        $audit->record('platform.tenant_suspended', 'tenant', $tenant->id, ['reason' => $data['reason']]);

        return response()->json(['data' => $tenant]);
    }

    public function reactivate(Tenant $tenant, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $tenant->forceFill([
            'status' => 'active',
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();
        $audit->record('platform.tenant_reactivated', 'tenant', $tenant->id);

        return response()->json(['data' => $tenant]);
    }

    public function updateModules(Request $request, Tenant $tenant, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.tenants.manage');
        $data = $request->validate([
            'modules' => ['required', 'array', 'min:1'],
            'modules.*.module_code' => ['required', 'string', 'max:64'],
            'modules.*.is_enabled' => ['required', 'boolean'],
        ]);

        foreach ($data['modules'] as $item) {
            TenantModuleLicense::updateOrCreate(
                ['tenant_id' => $tenant->id, 'module_code' => $item['module_code']],
                [
                    'is_enabled' => $item['is_enabled'],
                    'enabled_at' => $item['is_enabled'] ? now() : null,
                ]
            );
        }

        $audit->record('platform.tenant_modules_updated', 'tenant', $tenant->id);

        return response()->json(['data' => TenantModuleLicense::where('tenant_id', $tenant->id)->orderBy('module_code')->get()]);
    }
}
