<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

// tenant_id and user_type are never mass-assignable: they come from provisioning code only.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'mfa_secret_encrypted', 'mfa_recovery_codes_encrypted'])]
class User extends Authenticatable
{
    use BelongsToTenant, HasApiTokens, HasUuids, Notifiable;

    /** @var array<string, list<string|null>>|null permission code => branch ids (null = all branches) */
    private ?array $grants = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'mfa_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret_encrypted' => 'encrypted',
            'mfa_recovery_codes_encrypted' => 'encrypted:array',
        ];
    }

    public function allowsNullTenant(): bool
    {
        return $this->user_type === 'platform_admin';
    }

    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = strtolower($value);
    }

    /** Backend authorization: role grants, optionally restricted to a branch. No implicit superuser. */
    public function hasPermission(string $code, ?string $branchId = null): bool
    {
        $this->grants ??= DB::table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $this->id)
            ->get(['p.code', 'ur.branch_id'])
            ->groupBy('code')->map(fn ($rows) => $rows->pluck('branch_id')->all())->all();

        $branches = $this->grants[$code] ?? null;
        if ($branches === null) {
            return false;
        }

        return in_array(null, $branches, true) || ($branchId !== null && in_array($branchId, $branches, true));
    }

    public function isPlatformAdmin(): bool
    {
        return $this->user_type === 'platform_admin';
    }
}
