<?php

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Services\AuthService;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'tenant_code' => ['nullable', 'string', 'max:64'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'otp' => ['nullable', 'string', 'digits:6'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);
        $result = $auth->login(
            $data['tenant_code'] ?? null,
            $data['email'],
            $data['password'],
            $data['otp'] ?? null,
            $data['device_name'] ?? 'Web Browser',
        );

        return response()->json(['data' => ['token' => $result['token'], 'user' => $this->userPayload($result['user'])]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request, AuthService $auth): JsonResponse
    {
        $auth->logout($request->user());

        return response()->json(null, 204);
    }

    public function mfaSetup(Request $request, AuditService $audit): JsonResponse
    {
        $user = $request->user();
        abort_if($user->mfa_confirmed_at, 409, 'MFA is already enabled.');
        $secret = Totp::generateSecret();
        $user->forceFill(['mfa_secret_encrypted' => $secret])->save();
        $audit->record('auth.mfa_setup_started', 'user', $user->id);

        return response()->json(['data' => ['secret' => $secret, 'otpauth_uri' => Totp::uri($secret, $user->email, config('app.name'))]]);
    }

    public function mfaConfirm(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        abort_if($user->mfa_confirmed_at || ! $user->mfa_secret_encrypted, 409, 'No pending MFA setup.');
        if (! Totp::verify($user->mfa_secret_encrypted, $data['code'])) {
            throw ValidationException::withMessages(['code' => ['Invalid code.']]);
        }
        $recovery = array_map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)), range(1, 6));
        $user->forceFill([
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes_encrypted' => $recovery,
        ])->save();
        $audit->record('auth.mfa_enabled', 'user', $user->id);

        return response()->json(['data' => ['mfa_enabled' => true, 'recovery_codes' => $recovery]]);
    }

    public function mfaDisable(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['Current password is incorrect.']]);
        }
        $user->forceFill([
            'mfa_confirmed_at' => null,
            'mfa_secret_encrypted' => null,
            'mfa_recovery_codes_encrypted' => null,
        ])->save();
        $audit->record('auth.mfa_disabled', 'user', $user->id);

        return response()->json(['data' => ['mfa_enabled' => false]]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()?->id;

        $rows = DB::table('user_sessions')
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'device_name' => $s->device_name,
                'ip_address' => $s->ip_address,
                'user_agent' => $s->user_agent,
                'last_active_at' => $s->last_active_at,
                'expires_at' => $s->expires_at,
                'is_current' => (int) $s->token_id === (int) $currentTokenId,
                'revoked_at' => $s->revoked_at,
            ]);

        return response()->json(['data' => $rows]);
    }

    public function revokeSession(Request $request, string $id, AuditService $audit): JsonResponse
    {
        $user = $request->user();
        $session = DB::table('user_sessions')
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();
        abort_unless($session, 404, 'Session not found.');

        DB::table('user_sessions')->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        DB::table('personal_access_tokens')->where('id', $session->token_id)->delete();
        $audit->record('auth.session_revoked', 'user_session', $id);

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function forgotPassword(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'tenant_code' => ['nullable', 'string', 'max:64'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $tenant = null;
        if (! empty($data['tenant_code'])) {
            $tenant = Tenant::where('code', $data['tenant_code'])->first();
        }
        $ctx->set($tenant?->id, $tenant === null);

        $user = User::where('email', strtolower($data['email']))
            ->where('user_type', $tenant ? '!=' : '=', 'platform_admin')
            ->first();

        $devToken = null;
        if ($user) {
            $plainToken = Str::random(40);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => strtolower($data['email'])],
                ['token' => Hash::make($plainToken), 'created_at' => now()]
            );
            $audit->record('auth.password_reset_requested', 'user', $user->id);
            if (app()->environment('local', 'testing')) {
                $devToken = $plainToken;
            }
        }
        $ctx->clear();

        return response()->json([
            'data' => array_filter([
                'message' => 'If an account matches those details, reset instructions have been issued.',
                'dev_reset_token' => $devToken,
            ], fn ($v) => $v !== null),
        ]);
    }

    public function resetPassword(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'tenant_code' => ['nullable', 'string', 'max:64'],
            'email' => ['required', 'email'],
            'token' => ['required', 'string', 'min:10'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $record = DB::table('password_reset_tokens')->where('email', strtolower($data['email']))->first();
        if (! $record || ! Hash::check($data['token'], $record->token)) {
            throw ValidationException::withMessages(['token' => ['Invalid or expired password reset token.']]);
        }

        $tenant = ! empty($data['tenant_code']) ? Tenant::where('code', $data['tenant_code'])->first() : null;
        $ctx->set($tenant?->id, $tenant === null);

        $user = User::where('email', strtolower($data['email']))
            ->where('user_type', $tenant ? '!=' : '=', 'platform_admin')
            ->firstOrFail();

        $user->forceFill([
            'password' => $data['password'],
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        DB::table('password_reset_tokens')->where('email', strtolower($data['email']))->delete();
        $audit->record('auth.password_reset_completed', 'user', $user->id);
        $ctx->clear();

        return response()->json(['data' => ['reset' => true]]);
    }

    private function userPayload(User $user): array
    {
        $perms = DB::table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $user->id)->distinct()->pluck('p.code');

        $roles = DB::table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)
            ->get(['r.id', 'r.code', 'r.name', 'r.scope', 'ur.branch_id']);

        $tenant = $user->tenant_id ? Tenant::find($user->tenant_id) : null;
        $branches = $user->tenant_id ? Branch::orderBy('code')->get(['id', 'code', 'name', 'branch_type', 'timezone', 'is_active']) : collect();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'user_type' => $user->user_type,
            'status' => $user->status,
            'tenant_id' => $user->tenant_id,
            'mfa_enabled' => (bool) $user->mfa_confirmed_at,
            'roles' => $roles->values(),
            'permissions' => $perms->values(),
            'branches' => $branches->values(),
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'code' => $tenant->code,
                'name' => $tenant->name,
                'legal_name' => $tenant->legal_name,
                'status' => $tenant->status,
                'timezone' => $tenant->timezone,
                'currency' => $tenant->currency,
                'locale' => $tenant->locale,
                'branding' => $tenant->branding ?? [],
                'settings' => $tenant->settings ?? [],
            ] : null,
        ];
    }
}
