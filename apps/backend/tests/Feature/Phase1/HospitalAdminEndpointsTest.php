<?php

namespace Tests\Feature\Phase1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class HospitalAdminEndpointsTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_hospital_admin_can_manage_organization_and_cross_tenant_is_isolated(): void
    {
        $tenantA = $this->makeTenant('MGH1');
        $tenantB = $this->makeTenant('HCC1');
        $this->makeUser($tenantA, 'hospital_admin', 'admin@mgh1.test');
        $this->makeUser($tenantB, 'hospital_admin', 'admin@hcc1.test');

        $tokenA = $this->loginToken('admin@mgh1.test', 'MGH1');
        $tokenB = $this->loginToken('admin@hcc1.test', 'HCC1');

        // Dashboard & profile
        $this->asToken($tokenA)->getJson('/api/v1/hospital/dashboard')->assertOk()->assertJsonPath('data.metrics.total_branches', 0);
        $this->asToken($tokenA)->patchJson('/api/v1/hospital/profile', [
            'name' => 'Meridian Flagship',
            'branding' => ['primary' => '#1D4ED8', 'hospitalShortName' => 'MGH'],
        ])->assertOk()->assertJsonPath('data.name', 'Meridian Flagship');

        // Branch & Department
        $branchId = $this->asToken($tokenA)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $deptId = $this->asToken($tokenA)->postJson('/api/v1/departments', [
            'branch_id' => $branchId,
            'code' => 'CARD',
            'name' => 'Cardiology',
            'category' => 'clinical',
            'cost_center_code' => 'CC-100',
        ])->assertCreated()->json('data.id');

        // Tenant B cannot see or mutate Tenant A department
        $this->asToken($tokenB)->getJson('/api/v1/departments')->assertOk()->assertJsonCount(0, 'data');
        $this->asToken($tokenB)->patchJson("/api/v1/departments/{$deptId}", ['name' => 'Hijacked'])->assertNotFound();

        // Specialties & Operating Hours & Holidays
        $this->asToken($tokenA)->postJson('/api/v1/specialties', ['code' => 'CARD', 'name' => 'Cardiology'])->assertCreated();

        $hours = array_map(fn ($d) => [
            'day_of_week' => $d,
            'opens_at' => $d === 0 ? null : '08:00',
            'closes_at' => $d === 0 ? null : '18:00',
            'is_closed' => $d === 0,
        ], range(0, 6));
        $this->asToken($tokenA)->putJson('/api/v1/operating-hours', ['branch_id' => $branchId, 'hours' => $hours])->assertOk()->assertJsonCount(7, 'data');

        $this->asToken($tokenA)->postJson('/api/v1/holidays', ['branch_id' => $branchId, 'name' => 'Founders Day', 'holiday_date' => '2026-09-01'])->assertCreated();

        // Service Catalog exact decimals
        $this->asToken($tokenA)->postJson('/api/v1/service-catalog', [
            'department_id' => $deptId,
            'code' => 'CONS-CARD',
            'name' => 'Cardiology Consult',
            'category' => 'consultation',
            'unit_price' => '-10.00',
            'currency' => 'USD',
        ])->assertUnprocessable();

        $this->asToken($tokenA)->postJson('/api/v1/service-catalog', [
            'department_id' => $deptId,
            'code' => 'CONS-CARD',
            'name' => 'Cardiology Consult',
            'category' => 'consultation',
            'unit_price' => '225.50',
            'tax_rate' => '0.00',
            'currency' => 'USD',
        ])->assertCreated()->assertJsonPath('data.unit_price', '225.50');

        // Policy approval & active policy immutability
        $policyId = $this->asToken($tokenA)->postJson('/api/v1/policies', [
            'code' => 'POL-01',
            'title' => 'Clinical Safety Protocol',
            'category' => 'clinical_safety',
            'content' => 'Two patient identifiers are mandatory before any procedure.',
        ])->assertCreated()->json('data.id');

        $this->asToken($tokenA)->postJson("/api/v1/policies/{$policyId}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->asToken($tokenA)->patchJson("/api/v1/policies/{$policyId}", ['title' => 'Silently Edited'])->assertConflict();

        // Numbering Sequence atomic generation
        $seqId = $this->asToken($tokenA)->postJson('/api/v1/numbering-sequences', [
            'entity_type' => 'patient',
            'prefix' => 'MGH-PT-',
            'padding_length' => 5,
            'reset_policy' => 'never',
        ])->assertCreated()->json('data.id');

        $this->asToken($tokenA)->postJson("/api/v1/numbering-sequences/{$seqId}/next")->assertOk()->assertJsonPath('data.generated_code', 'MGH-PT-00001');
        $this->asToken($tokenA)->postJson("/api/v1/numbering-sequences/{$seqId}/next")->assertOk()->assertJsonPath('data.generated_code', 'MGH-PT-00002');
    }
}
