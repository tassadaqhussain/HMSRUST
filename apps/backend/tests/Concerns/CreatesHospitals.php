<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Synthetic fixtures only; never real PHI. */
trait CreatesHospitals
{
    protected const PASSWORD = 'Synthetic-Pass-123!';

    /** Seed inside the test transaction (rolled back afterwards); migrate-time seeding is unreliable across test classes. */
    protected function seedRbac(): void
    {
        if (DB::table('roles')->doesntExist()) {
            $this->seed(RbacSeeder::class);
        }
    }

    protected function makeTenant(string $code, string $status = 'active'): Tenant
    {
        $this->seedRbac();
        $t = new Tenant(['code' => $code, 'name' => "Hospital {$code}", 'currency' => 'USD']);
        $t->status = $status;
        $t->save();

        return $t;
    }

    protected function makeUser(?Tenant $tenant, string $role, string $email, ?string $branchId = null): User
    {
        $this->seedRbac();

        return app(TenantContext::class)->run($tenant?->id, function () use ($tenant, $role, $email, $branchId) {
            $u = new User(['name' => ucfirst($role).' Test', 'email' => $email, 'password' => self::PASSWORD]);
            $u->user_type = $tenant ? 'staff' : 'platform_admin';
            $u->save();
            DB::table('user_roles')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $tenant?->id, 'user_id' => $u->id,
                'role_id' => DB::table('roles')->whereNull('tenant_id')->where('code', $role)->value('id'),
                'branch_id' => $branchId,
            ]);

            return $u;
        }, $tenant === null);
    }

    protected function loginToken(string $email, ?string $tenantCode, ?string $otp = null): string
    {
        $res = $this->postJson('/api/v1/auth/login', array_filter([
            'tenant_code' => $tenantCode, 'email' => $email, 'password' => self::PASSWORD, 'otp' => $otp,
        ]))->assertOk();

        return $res->json('data.token');
    }

    /** Fresh guard per request: the test app is reused, so a cached user would leak between calls. */
    protected function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
