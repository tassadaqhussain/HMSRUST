<?php

namespace Tests\Feature\Phase1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class AccessSessionsAndSecurityTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_sessions_user_role_management_password_reset_idempotency_and_headers(): void
    {
        $tenant = $this->makeTenant('SEC1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@sec1.test');
        $token = $this->loginToken('admin@sec1.test', 'SEC1');

        // Health, Ready, OpenAPI & Security headers
        $health = $this->getJson('/api/v1/health')->assertOk();
        $health->assertHeader('X-Content-Type-Options', 'nosniff');
        $health->assertHeader('X-Frame-Options', 'DENY');
        $health->assertHeader('X-Correlation-ID');

        $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0');

        // Sessions list & revoke
        $sessions = $this->asToken($token)->getJson('/api/v1/auth/sessions')->assertOk()->json('data');
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['is_current']);

        // Staff user creation & custom role creation (system role cannot be mutated)
        $doctorRoleId = DB::table('roles')->whereNull('tenant_id')->where('code', 'doctor')->value('id');
        $staffId = $this->asToken($token)->postJson('/api/v1/users', [
            'name' => 'Dr. Test Clinician',
            'email' => 'doc@sec1.test',
            'password' => 'DoctorPass#2026!',
            'role_ids' => [$doctorRoleId],
        ])->assertCreated()->json('data.id');

        $this->asToken($token)->patchJson("/api/v1/roles/{$doctorRoleId}", ['name' => 'Tampered'])->assertForbidden();

        $permId = DB::table('permissions')->where('code', 'hospital.branches.view')->value('id');
        $this->asToken($token)->postJson('/api/v1/roles', [
            'code' => 'clinical_auditor',
            'name' => 'Clinical Auditor',
            'scope' => 'hospital',
            'permission_ids' => [$permId],
        ])->assertCreated();

        $this->asToken($token)->postJson("/api/v1/users/{$staffId}/revoke-sessions")->assertOk();

        // Password reset flow
        $resetToken = $this->postJson('/api/v1/auth/password/forgot', [
            'tenant_code' => 'SEC1',
            'email' => 'doc@sec1.test',
        ])->assertOk()->json('data.dev_reset_token');

        $this->postJson('/api/v1/auth/password/reset', [
            'tenant_code' => 'SEC1',
            'email' => 'doc@sec1.test',
            'token' => $resetToken,
            'password' => 'NewDoctorPass#2026!',
            'password_confirmation' => 'NewDoctorPass#2026!',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'tenant_code' => 'SEC1',
            'email' => 'doc@sec1.test',
            'password' => 'NewDoctorPass#2026!',
        ])->assertOk();

        // Idempotency key replay returns exact original created payload without duplicating row
        $idem = 'idem-branch-001';
        $first = $this->asToken($token)->withHeader('Idempotency-Key', $idem)->postJson('/api/v1/branches', [
            'code' => 'IDEM1',
            'name' => 'Idempotent Clinic',
            'branch_type' => 'clinic',
            'timezone' => 'UTC',
        ])->assertCreated();

        $second = $this->asToken($token)->withHeader('Idempotency-Key', $idem)->postJson('/api/v1/branches', [
            'code' => 'IDEM1',
            'name' => 'Idempotent Clinic',
            'branch_type' => 'clinic',
            'timezone' => 'UTC',
        ])->assertCreated();

        $second->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
    }
}
