<?php

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Models\Role;
use App\Modules\Audit\Services\AuditService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('access.users.view');
        $q = User::query()->where('user_type', '!=', 'platform_admin')->orderBy('name');
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('email', 'ilike', "%{$s}%"));
        }
        $page = $q->paginate($request->integer('per_page', 25));

        $userIds = $page->getCollection()->pluck('id');
        $roleMap = DB::table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->whereIn('ur.user_id', $userIds)
            ->get(['ur.user_id', 'r.id', 'r.code', 'r.name', 'r.scope', 'ur.branch_id'])
            ->groupBy('user_id');

        $transformed = $page->through(fn (User $u) => [
            'id' => $u->id,
            'tenant_id' => $u->tenant_id,
            'name' => $u->name,
            'email' => $u->email,
            'user_type' => $u->user_type,
            'status' => $u->status,
            'mfa_enabled' => (bool) $u->mfa_confirmed_at,
            'roles' => ($roleMap->get($u->id) ?? collect())->values(),
            'created_at' => $u->created_at?->toIso8601String(),
        ]);

        return response()->json($transformed);
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.users.manage');
        $tenantId = $ctx->tenantId();
        abort_unless($tenantId, 403, 'Tenant context required.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->where('tenant_id', $tenantId)],
            'password' => ['required', 'string', 'min:12'],
            'user_type' => ['sometimes', Rule::in(['staff'])],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['uuid'],
            'branch_id' => ['nullable', 'uuid'],
        ]);

        $user = DB::transaction(function () use ($data, $tenantId) {
            $user = new User();
            $user->forceFill([
                'tenant_id' => $tenantId,
                'user_type' => $data['user_type'] ?? 'staff',
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'status' => 'active',
            ])->save();

            foreach ($data['role_ids'] as $roleId) {
                $role = Role::withoutGlobalScopes()
                    ->where('id', $roleId)
                    ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
                    ->where('code', '!=', 'platform_admin')
                    ->firstOrFail();

                DB::table('user_roles')->insertOrIgnore([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'branch_id' => $data['branch_id'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $user;
        });

        $audit->record('access.user_created', 'user', $user->id, ['role_count' => count($data['role_ids'])]);

        return response()->json(['data' => [
            'id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'name' => $user->name,
            'email' => $user->email,
            'user_type' => $user->user_type,
            'status' => $user->status,
            'mfa_enabled' => false,
            'roles' => [],
        ]], 201);
    }

    public function update(Request $request, User $user, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.users.manage');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in(['active', 'disabled', 'locked'])],
        ]);
        $user->forceFill($data)->save();
        $audit->record('access.user_updated', 'user', $user->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
        ]]);
    }

    public function assignRoles(Request $request, User $user, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.users.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['uuid'],
            'branch_id' => ['nullable', 'uuid'],
        ]);

        DB::transaction(function () use ($user, $data, $tenantId) {
            DB::table('user_roles')->where('user_id', $user->id)->delete();
            foreach ($data['role_ids'] as $roleId) {
                $role = Role::withoutGlobalScopes()
                    ->where('id', $roleId)
                    ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
                    ->where('code', '!=', 'platform_admin')
                    ->firstOrFail();

                DB::table('user_roles')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'branch_id' => $data['branch_id'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $audit->record('access.user_roles_updated', 'user', $user->id, ['role_ids' => $data['role_ids']]);

        return response()->json(['data' => ['updated' => true]]);
    }

    public function revokeSessions(User $user, AuditService $audit): JsonResponse
    {
        Gate::authorize('access.users.manage');
        $count = DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->where('tokenable_type', User::class)
            ->delete();
        DB::table('user_sessions')
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        $audit->record('access.user_sessions_revoked', 'user', $user->id, ['revoked_count' => $count]);

        return response()->json(['data' => ['revoked_count' => $count]]);
    }
}
