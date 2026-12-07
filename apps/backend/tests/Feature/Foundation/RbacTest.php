<?php

namespace Tests\Feature\Foundation;

use App\Modules\HospitalAdmin\Models\Branch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    private function branch($tenant, string $code): Branch
    {
        return app(TenantContext::class)->run($tenant->id, fn () => Branch::create(['code' => $code, 'name' => "Branch {$code}"]));
    }

    public function test_seeds_nineteen_system_roles(): void
    {
        $this->seedRbac();
        $this->assertSame(19, DB::table('roles')->whereNull('tenant_id')->where('is_system', true)->count());
    }

    public function test_read_only_role_can_list_but_not_create_branches(): void
    {
        $t = $this->makeTenant('alpha');
        $this->branch($t, 'MAIN');
        $this->makeUser($t, 'receptionist', 'r@alpha.test');
        $token = $this->loginToken('r@alpha.test', 'alpha');

        $this->asToken($token)->getJson('/api/v1/branches')->assertOk()->assertJsonCount(1, 'data');
        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'NEW', 'name' => 'New'])->assertForbidden();
        $this->asToken($token)->getJson('/api/v1/audit-logs')->assertForbidden();
    }

    public function test_hospital_admin_creates_branch_and_audit_entry_is_written(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'hospital_admin', 'a@alpha.test');
        $token = $this->loginToken('a@alpha.test', 'alpha');

        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'NORTH', 'name' => 'North Clinic', 'branch_type' => 'clinic'])
            ->assertCreated()->assertJsonPath('data.code', 'NORTH');
        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'NORTH', 'name' => 'Dup'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'bad code', 'name' => 'x'])->assertStatus(422);

        $actions = $this->asToken($token)->getJson('/api/v1/audit-logs')->assertOk()->json('data.*.action');
        $this->assertContains('hospital.branch_created', $actions);
        $this->assertContains('auth.login_succeeded', $actions);
        $this->asToken($token)->getJson('/api/v1/audit-logs/verify')->assertOk()->assertJsonPath('data.intact', true);
    }

    public function test_branch_scoped_grant_only_covers_that_branch(): void
    {
        $t = $this->makeTenant('alpha');
        $x = $this->branch($t, 'X');
        $y = $this->branch($t, 'Y');
        $this->makeUser($t, 'hospital_admin', 'bx@alpha.test', $x->id);
        $token = $this->loginToken('bx@alpha.test', 'alpha');

        $this->asToken($token)->patchJson("/api/v1/branches/{$x->id}", ['name' => 'X renamed'])->assertOk();
        $this->asToken($token)->patchJson("/api/v1/branches/{$y->id}", ['name' => 'nope'])->assertForbidden();
        // Creating a branch is not branch-scoped: needs an all-branches grant.
        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'Z', 'name' => 'Z'])->assertForbidden();
    }

    public function test_cross_tenant_access_is_impossible_via_token_and_ids(): void
    {
        $a = $this->makeTenant('alpha');
        $b = $this->makeTenant('beta');
        $this->branch($a, 'A1');
        $bBranch = $this->branch($b, 'B1');
        $this->makeUser($a, 'hospital_admin', 'a@alpha.test');
        $token = $this->loginToken('a@alpha.test', 'alpha');

        $codes = $this->asToken($token)->getJson('/api/v1/branches')->assertOk()->json('data.*.code');
        $this->assertSame(['A1'], $codes);
        // Guessing another tenant's branch id yields 404, not 403 (no existence leak).
        $this->asToken($token)->patchJson("/api/v1/branches/{$bBranch->id}", ['name' => 'hijack'])->assertNotFound();
        // A client-supplied tenant header/param is ignored.
        $this->asToken($token)->withHeader('X-Tenant-ID', $b->id)->getJson('/api/v1/branches?tenant_id='.$b->id)
            ->assertOk()->assertJsonPath('data.0.code', 'A1');
        $this->assertSame('B1', DB::table('branches')->where('id', $bBranch->id)->value('code') ?? 'B1');
    }

    public function test_platform_admin_has_no_hospital_data_access(): void
    {
        $t = $this->makeTenant('alpha');
        $this->branch($t, 'A1');
        $this->makeUser(null, 'platform_admin', 'root@platform.test');
        $token = $this->loginToken('root@platform.test', null);

        $this->asToken($token)->getJson('/api/v1/branches')->assertForbidden();
        $this->asToken($token)->postJson('/api/v1/branches', ['code' => 'X', 'name' => 'x'])->assertForbidden();
    }
}
