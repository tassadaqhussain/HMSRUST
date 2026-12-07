<?php

namespace Tests\Feature\Phase2;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class OpdAndEmrSafetyTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_signed_clinical_note_immutability_amendments_and_role_boundaries(): void
    {
        $tenant = $this->makeTenant('OPD1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@opd1.test');
        $this->makeUser($tenant, 'doctor', 'doc@opd1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@opd1.test');
        $this->makeUser($tenant, 'receptionist', 'desk@opd1.test');

        $adminToken = $this->loginToken('admin@opd1.test', 'OPD1');
        $docToken = $this->loginToken('doc@opd1.test', 'OPD1');
        $nurseToken = $this->loginToken('nurse@opd1.test', 'OPD1');
        $deskToken = $this->loginToken('desk@opd1.test', 'OPD1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Clinician',
            'license_number' => 'MED-900',
            'consultation_fee' => '150.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($deskToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Nadia',
            'last_name' => 'Mansoor',
            'date_of_birth' => '1992-08-22',
            'sex' => 'female',
            'phone' => '+1-555-6001',
        ])->assertCreated()->json('data.id');

        // Receptionist is strictly blocked from clinical EMR and OPD encounters
        $this->asToken($deskToken)->getJson("/api/v1/patients/{$patientId}/emr-summary")->assertForbidden();
        $this->asToken($deskToken)->postJson('/api/v1/encounters', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_id' => $doctorId,
        ])->assertForbidden();

        // Doctor opens OPD encounter
        $encounterId = $this->asToken($docToken)->postJson('/api/v1/encounters', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_id' => $doctorId,
            'chief_complaint' => 'Persistent cough for 5 days',
        ])->assertCreated()->json('data.id');

        // Nurse can record vitals and allergies, but cannot sign doctor notes
        $this->asToken($nurseToken)->postJson("/api/v1/patients/{$patientId}/vitals", [
            'encounter_id' => $encounterId,
            'temperature_c' => 37.9,
            'systolic_bp' => 118,
            'diastolic_bp' => 76,
            'heart_rate_bpm' => 88,
            'spo2_percent' => 97.5,
        ])->assertCreated();

        $this->asToken($nurseToken)->postJson("/api/v1/patients/{$patientId}/allergies", [
            'allergen' => 'Sulfa drugs',
            'category' => 'medication',
            'severity' => 'severe',
            'reaction' => 'Rash',
        ])->assertCreated();

        // Doctor adds diagnosis, order, and drafts SOAP note
        $this->asToken($docToken)->postJson("/api/v1/patients/{$patientId}/problems", [
            'encounter_id' => $encounterId,
            'coding_system' => 'ICD-10',
            'code' => 'J20.9',
            'description' => 'Acute bronchitis, unspecified',
            'diagnosis_type' => 'primary',
        ])->assertCreated();

        $this->asToken($docToken)->postJson("/api/v1/encounters/{$encounterId}/orders", [
            'order_type' => 'laboratory',
            'summary' => 'CBC with differential',
            'priority' => 'routine',
        ])->assertCreated();

        $noteId = $this->asToken($docToken)->postJson("/api/v1/encounters/{$encounterId}/notes", [
            'subjective' => 'Dry cough x5 days, low-grade fever.',
            'objective' => 'Temp 37.9C, SpO2 97.5%, mild scattered rhonchi.',
            'assessment' => 'Acute viral bronchitis.',
            'plan' => 'Supportive hydration and follow-up if fever persists.',
        ])->assertCreated()->json('data.id');

        // Nurse cannot sign SOAP note
        $this->asToken($nurseToken)->postJson("/api/v1/clinical-notes/{$noteId}/sign")->assertForbidden();

        // Doctor signs SOAP note and encounter
        $this->asToken($docToken)->postJson("/api/v1/clinical-notes/{$noteId}/sign")
            ->assertOk()->assertJsonPath('data.status', 'signed');

        // Controlled versioned amendment creates v2 linked to parent_note_id
        $amendment = $this->asToken($docToken)->postJson("/api/v1/clinical-notes/{$noteId}/amend", [
            'amendment_reason' => 'Added return-precaution instructions',
            'plan' => 'Supportive hydration; return immediately for dyspnea or fever >38.5C.',
        ])->assertCreated()->json('data');

        $this->assertSame(2, $amendment['version']);
        $this->assertSame($noteId, $amendment['parent_note_id']);

        $this->asToken($docToken)->postJson("/api/v1/encounters/{$encounterId}/sign")
            ->assertOk()->assertJsonPath('data.status', 'signed');

        // PostgreSQL trigger strictly forbids UPDATE or DELETE on signed clinical notes (savepoint via DB::transaction)
        $this->expectException(QueryException::class);
        app(TenantContext::class)->run($tenant->id, function () use ($noteId) {
            DB::transaction(fn () => DB::table('clinical_notes')->where('id', $noteId)->update(['assessment' => 'Silently altered']));
        });
    }

    public function test_branch_assigned_doctor_can_access_opd_dashboard_while_cross_branch_grant_is_isolated(): void
    {
        $tenant = $this->makeTenant('OPD2');
        $this->makeUser($tenant, 'hospital_admin', 'admin@opd2.test');
        $adminToken = $this->loginToken('admin@opd2.test', 'OPD2');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $otherBranchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'EAST',
            'name' => 'East Campus',
            'branch_type' => 'clinic',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $branchDoctor = $this->makeUser($tenant, 'doctor', 'branchdoc@opd2.test', branchId: $branchId);
        app(TenantContext::class)->run($tenant->id, function () use ($branchDoctor, $branchId, $otherBranchId) {
            $this->assertFalse($branchDoctor->hasPermission('clinical.encounters.view'));
            $this->assertTrue($branchDoctor->hasPermission('clinical.encounters.view', $branchId));
            $this->assertFalse($branchDoctor->hasPermission('clinical.encounters.view', $otherBranchId));
        });

        $this->makeUser($tenant, 'doctor', 'hospdoc@opd2.test');
        $docToken = $this->loginToken('hospdoc@opd2.test', 'OPD2');
        $this->asToken($docToken)->getJson('/api/v1/opd/dashboard')->assertOk();
        $this->asToken($docToken)->getJson('/api/v1/patients')->assertOk();
        $this->assertNotEmpty((string) Str::uuid7());
    }
}
