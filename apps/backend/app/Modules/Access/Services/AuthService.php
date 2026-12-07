<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    public function __construct(private TenantContext $ctx, private AuditService $audit) {}

    /**
     * @return array{token: string, user: User}
     *
     * @throws ValidationException generic message for every credential failure (no enumeration)
     */
    public function login(?string $tenantCode, string $email, string $password, ?string $otp, string $deviceName = 'Web Browser'): array
    {
        $tenant = null;
        if ($tenantCode !== null) {
            $tenant = Tenant::where('code', $tenantCode)->whereIn('status', ['trial', 'active'])->first();
            if (! $tenant) {
                $this->fail();
            }
        }
        $this->ctx->set($tenant?->id, $tenant === null);

        $user = User::where('email', strtolower($email))
            ->where('user_type', $tenant ? '!=' : '=', 'platform_admin')->first();

        if (! $user) {
            Hash::check($password, self::dummyHash()); // equalize timing with the real-user path
            $this->audit->record('auth.login_failed', 'user', null, ['reason' => 'unknown_account']);
            $this->fail();
        }

        if ($user->status !== 'active' || ($user->locked_until && $user->locked_until->isFuture())) {
            $this->audit->record('auth.login_blocked', 'user', $user->id, ['reason' => 'locked_or_disabled']);
            $this->fail();
        }

        if (! Hash::check($password, $user->password)) {
            $this->registerFailure($user, 'bad_password');
            $this->fail();
        }

        if ($user->mfa_confirmed_at) {
            if ($otp === null || ! Totp::verify($user->mfa_secret_encrypted, $otp)) {
                $this->registerFailure($user, 'bad_otp');
                throw ValidationException::withMessages(['otp' => ['A valid authentication code is required.']]);
            }
        }

        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        $new = $user->createToken($deviceName);
        $expiresAt = now()->addMinutes(config('sanctum.expiration'));
        $new->accessToken->forceFill(['tenant_id' => $user->tenant_id, 'expires_at' => $expiresAt])->save();
        DB::table('user_sessions')->insert([
            'id' => (string) Str::uuid7(),
            'user_id' => $user->id,
            'token_id' => $new->accessToken->id,
            'device_name' => substr($deviceName, 0, 120),
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 512),
            'last_active_at' => now(),
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->audit->record('auth.login_succeeded', 'user', $user->id);

        return ['token' => $new->plainTextToken, 'user' => $user];
    }

    private static ?string $dummy = null;

    private static function dummyHash(): string
    {
        return self::$dummy ??= Hash::make(bin2hex(random_bytes(16)));
    }

    private function registerFailure(User $user, string $reason): void
    {
        $attempts = $user->failed_login_attempts + 1;
        $user->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $attempts >= self::MAX_ATTEMPTS ? now()->addMinutes(self::LOCK_MINUTES) : null,
        ])->save();
        $this->audit->record('auth.login_failed', 'user', $user->id, ['reason' => $reason, 'attempts' => $attempts]);
    }

    private function fail(): never
    {
        $this->ctx->clear();
        throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();
        if ($token) {
            DB::table('user_sessions')->where('token_id', $token->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
            $token->delete();
        }
        $this->audit->record('auth.logout', 'user', $user->id);
    }
}
