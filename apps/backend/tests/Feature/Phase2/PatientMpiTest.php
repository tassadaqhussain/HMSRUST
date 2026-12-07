<?php

namespace Tests\Feature\Phase2;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class PatientMpiTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_patient_registration_duplicates_merge_access_logs_and_rls_isolation(): void
    {
        $tenantA = $this->makeTenant('MGH2');
        $tenantB = $this->makeTenant('HCC2');
        $this->makeUser($tenantA, 'hospital_admin', 'admin@mgh2.test');
        $this->makeUser($tenantB, 'hospital_admin', 'admin@hcc2.test');
        $this->makeUser(null, 'platform_admin', 'super@hms-platform.test');

        $tokenA = $this->loginToken('admin@mgh2.test', 'MGH2');
        $tokenB = $this->loginToken('admin@hcc2.test', 'HCC2');
        $platformToken = $this->loginToken('super@hms-platform.test', null);

        // Platform admin is forbidden from clinical/patient records
        $this->asToken($platformToken)->getJson('/api/v1/patients')->assertForbidden();

        // Register first patient
        $p1 = $this->asToken($tokenA)->postJson('/api/v1/patients', [
            'first_name' => 'Evelyn',
            'last_name' => 'Hartford',
            'date_of_birth' => '1980-05-10',
            'sex' => 'female',
            'blood_group' => 'O+',
            'phone' => '+1-555-7001',
            'national_id_number' => 'NAT-9901',
            'emergency_contact' => ['name' => 'John Hartford', 'relationship' => 'Spouse', 'phone' => '+1-555-7002'],
            'insurance' => ['payer_name' => 'BlueCross', 'policy_number' => 'BC-101'],
            'treatment_consent_granted' => true,
        ])->assertCreated()->json('data');

        $this->assertNotEmpty($p1['patient_code']);
        $this->assertNotEmpty($p1['mrn']);

        // Duplicate detection flags matching phone / national ID / DOB
        $dups = $this->asToken($tokenA)->postJson('/api/v1/patients/check-duplicates', [
            'first_name' => 'Evelyn',
            'last_name' => 'Hartford',
            'date_of_birth' => '1980-05-10',
            'phone' => '+1-555-7001',
        ])->assertOk()->json('data');

        $this->assertNotEmpty($dups);
        $this->assertSame($p1['id'], $dups[0]['patient']['id']);
        $this->assertGreaterThanOrEqual(70, $dups[0]['score']);

        // Register duplicate record and merge into primary
        $p2 = $this->asToken($tokenA)->postJson('/api/v1/patients', [
            'first_name' => 'Evelyn',
            'last_name' => 'Hartford',
            'date_of_birth' => '1980-05-10',
            'sex' => 'female',
            'phone' => '+1-555-7001',
        ])->assertCreated()->json('data');

        $this->asToken($tokenA)->postJson("/api/v1/patients/{$p2['id']}/contacts", [
            'name' => 'Secondary Contact',
            'relationship' => 'Sibling',
            'phone' => '+1-555-7099',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/v1/patients/merge', [
            'source_patient_id' => $p2['id'],
            'target_patient_id' => $p1['id'],
            'reason' => 'Confirmed duplicate MPI entry via phone and DOB match',
        ])->assertOk();

        // View primary patient -> logs access entry and shows merged contact
        $profile = $this->asToken($tokenA)->getJson("/api/v1/patients/{$p1['id']}")->assertOk()->json('data');
        $this->assertCount(2, $profile['contacts']);

        $logs = $this->asToken($tokenA)->getJson("/api/v1/patients/{$p1['id']}/access-logs")->assertOk()->json('data');
        $this->assertNotEmpty($logs);

        // Cross-tenant isolation: Tenant B cannot view or mutate Tenant A patient
        $this->asToken($tokenB)->getJson('/api/v1/patients')->assertOk()->assertJsonCount(0, 'data');
        $this->asToken($tokenB)->getJson("/api/v1/patients/{$p1['id']}")->assertNotFound();

        // Patient access log is immutable at PostgreSQL trigger level (savepoint via DB::transaction)
        $this->expectException(QueryException::class);
        app(TenantContext::class)->run($tenantA->id, function () use ($logs) {
            DB::transaction(fn () => DB::table('patient_access_logs')->where('id', $logs[0]['id'])->delete());
        });
    }
}
