<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $code): Tenant
    {
        $t = new Tenant(['code' => $code, 'name' => "Hospital {$code}", 'currency' => 'USD']);
        $t->save();

        return $t;
    }

    private function ctx(): TenantContext
    {
        return app(TenantContext::class);
    }

    public function test_branches_are_invisible_across_tenants_via_eloquent_and_rls(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        $this->ctx()->run($a->id, fn () => Branch::create(['code' => 'MAIN', 'name' => 'A Main']));
        $this->ctx()->run($b->id, fn () => Branch::create(['code' => 'MAIN', 'name' => 'B Main']));

        $this->ctx()->set($a->id);
        $this->assertSame(['A Main'], Branch::pluck('name')->all());
        // Bypass Eloquent scope: RLS alone must still hide tenant B.
        $this->assertSame(1, DB::table('branches')->count());
        $this->assertSame(0, DB::table('branches')->where('tenant_id', $b->id)->count());
    }

    public function test_no_context_fails_closed(): void
    {
        $a = $this->tenant('a');
        $this->ctx()->run($a->id, fn () => Branch::create(['code' => 'MAIN', 'name' => 'A Main']));

        $this->ctx()->clear();
        $this->assertSame(0, Branch::count());
        $this->assertSame(0, DB::table('branches')->count());
        $this->expectException(LogicException::class);
        Branch::create(['code' => 'X', 'name' => 'x']);
    }

    public function test_client_supplied_tenant_id_is_ignored_and_rls_blocks_forced_cross_tenant_write(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        $this->ctx()->set($a->id);

        $branch = new Branch(['code' => 'EVIL', 'name' => 'Evil', 'tenant_id' => $b->id]);
        $branch->save();
        $this->assertSame($a->id, $branch->tenant_id); // tenant_id is guarded and overridden

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('branches')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $b->id, 'code' => 'RAW', 'name' => 'Raw',
            'branch_type' => 'main', 'is_active' => true,
        ]));
    }

    public function test_same_branch_code_allowed_in_different_tenants_but_not_within_one(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        $this->ctx()->run($a->id, fn () => Branch::create(['code' => 'MAIN', 'name' => 'A']));
        $this->ctx()->run($b->id, fn () => Branch::create(['code' => 'MAIN', 'name' => 'B']));

        $this->expectException(QueryException::class);
        $this->ctx()->run($a->id, fn () => DB::transaction(fn () => Branch::create(['code' => 'MAIN', 'name' => 'dup'])));
    }

    public function test_platform_admin_user_has_no_tenant_and_staff_requires_one(): void
    {
        $a = $this->tenant('a');
        $this->ctx()->set(null, true);
        $admin = new User(['name' => 'Root', 'email' => 'root@example.test', 'password' => 'secret-pass-1']);
        $admin->user_type = 'platform_admin';
        $admin->save();
        $this->assertNull($admin->fresh()->tenant_id);

        $staff = new User(['name' => 'S', 'email' => 's@example.test', 'password' => 'secret-pass-1']);
        $staff->user_type = 'staff';
        $staff->tenant_id = $a->id;
        $this->ctx()->set(null, false);
        $this->expectException(LogicException::class); // no tenant context and not platform admin
        $staff->save();
    }

    public function test_tenant_user_cannot_see_platform_admin_or_other_tenant_users(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        foreach ([$a, $b] as $t) {
            $this->ctx()->run($t->id, function () use ($t) {
                $u = new User(['name' => "U {$t->code}", 'email' => 'u@example.test', 'password' => 'secret-pass-1']);
                $u->user_type = 'staff';
                $u->save();
            });
        }
        $this->ctx()->run(null, function () {
            $u = new User(['name' => 'Root', 'email' => 'root@example.test', 'password' => 'secret-pass-1']);
            $u->user_type = 'platform_admin';
            $u->save();
        }, true);

        $this->ctx()->set($a->id);
        $this->assertSame(['U a'], User::pluck('name')->all());
        $this->assertSame(1, DB::table('users')->count());
    }
}
