<?php

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Audit\Services\AuditService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('access.roles.view');
        $roles = Role::query()->where('code', '!=', 'platform_admin')->orderBy('scope')->orderBy('name')->get();
        $roleIds = $roles->pluck('id');
        $permRows = DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', $roleIds)
            ->get(['rp.role_id', 'p.id', 'p.code', 'p.module'])
            ->groupBy('role_id');

        $payload = $roles->map(fn (Role $r) => [
            'id' => $r->id,
            'tenant_id' => $r->tenant_id,
            'code' => $r->code,
            'name' => $r->name,
            'scope' => $r->scope,
            'is_system' => $r->is_system,
            'permissions' => ($permRows->get($r->id) ?? collect())->values(),
        ]);

        return response()->json(['data' => $payload]);
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.roles.manage');
        $tenantId = $ctx->tenantId();
        abort_unless($tenantId, 403, 'Tenant context required.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'regex:/^[a-z0-9_]+$/', Rule::unique('roles', 'code')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:100'],
            'scope' => ['required', Rule::in(['hospital', 'branch', 'department'])],
            'permission_ids' => ['array'],
            'permission_ids.*' => ['uuid'],
        ]);

        $role = new Role();
        $role->forceFill([
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'scope' => $data['scope'],
            'is_system' => false,
        ])->save();

        foreach ($data['permission_ids'] ?? [] as $pid) {
            $perm = Permission::where('id', $pid)->where('module', '!=', 'platform')->firstOrFail();
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $perm->id]);
        }

        $audit->record('access.role_created', 'role', $role->id, ['code' => $role->code]);

        return response()->json(['data' => $role], 201);
    }

    public function update(Request $request, Role $role, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.roles.manage');
        abort_if($role->is_system, 403, 'System roles are immutable to tenants.');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['uuid'],
        ]);

        if (isset($data['name'])) {
            $role->update(['name' => $data['name']]);
        }

        if (array_key_exists('permission_ids', $data)) {
            DB::transaction(function () use ($role, $data) {
                DB::table('role_permissions')->where('role_id', $role->id)->delete();
                foreach ($data['permission_ids'] as $pid) {
                    $perm = Permission::where('id', $pid)->where('module', '!=', 'platform')->firstOrFail();
                    DB::table('role_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $perm->id]);
                }
            });
        }

        $audit->record('access.role_updated', 'role', $role->id);

        return response()->json(['data' => $role]);
    }

    public function permissions(): JsonResponse
    {
        Gate::authorize('access.roles.view');
        $perms = Permission::where('module', '!=', 'platform')->orderBy('module')->orderBy('code')->get();

        return response()->json(['data' => $perms]);
    }
}
