<?php

namespace Tests\Feature\Phase3;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class WardBedAndAdtTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_ward_bed_adt_lifecycle_collision_prevention_immutability_and_rls_isolation(): void
    {
        $tenant = $this->makeTenant('IPD1');
        $otherTenant = $this->makeTenant('IPD2');
        $this->makeUser($tenant, 'hospital_admin', 'admin@ipd1.test');
        $this->makeUser($tenant, 'doctor', 'doc@ipd1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@ipd1.test');
        $this->makeUser($otherTenant, 'hospital_admin', 'admin@ipd2.test');

        $adminToken = $this->loginToken('admin@ipd1.test', 'IPD1');
        $docToken = $this->loginToken('doc@ipd1.test', 'IPD1');
        $nurseToken = $this->loginToken('nurse@ipd1.test', 'IPD1');
        $otherToken = $this->loginToken('admin@ipd2.test', 'IPD2');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Arthur Pendelton, MD',
            'license_number' => 'MD-IPD-101',
            'consultation_fee' => '200.00',
            'follow_up_fee' => '120.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $p1 = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Alice',
            'last_name' => 'Inpatient',
            'date_of_birth' => '1980-02-10',
            'sex' => 'female',
            'phone' => '+1-555-3001',
        ])->assertCreated()->json('data.id');

        $p2 = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Bob',
            'last_name' => 'Collision',
            'date_of_birth' => '1979-08-21',
            'sex' => 'male',
            'phone' => '+1-555-3002',
        ])->assertCreated()->json('data.id');

        // Ward -> Room (exact string decimal) -> 2 Beds
        $wardId = $this->asToken($adminToken)->postJson('/api/v1/wards', [
            'branch_id' => $branchId,
            'code' => 'WARD-A',
            'name' => 'Medical Ward A',
            'ward_type' => 'general',
        ])->assertCreated()->json('data.id');

        $roomId = $this->asToken($adminToken)->postJson("/api/v1/wards/{$wardId}/rooms", [
            'room_number' => 'A-101',
            'room_type' => 'standard',
            'daily_rate' => '320.00',
        ])->assertCreated()->assertJsonPath('data.daily_rate', '320.00')->json('data.id');

        $bed1Id = $this->asToken($adminToken)->postJson("/api/v1/rooms/{$roomId}/beds", [
            'bed_number' => 'A-101-1',
            'bed_type' => 'electric',
            'has_oxygen' => true,
            'has_monitor' => true,
        ])->assertCreated()->json('data.id');

        $bed2Id = $this->asToken($adminToken)->postJson("/api/v1/rooms/{$roomId}/beds", [
            'bed_number' => 'A-101-2',
            'bed_type' => 'standard',
            'has_oxygen' => true,
            'has_monitor' => false,
        ])->assertCreated()->json('data.id');

        // Request admission -> Approve -> Admit to Bed 1
        $adm1Id = $this->asToken($docToken)->postJson('/api/v1/admissions', [
            'branch_id' => $branchId,
            'patient_id' => $p1,
            'attending_doctor_id' => $doctorId,
            'admission_type' => 'elective',
            'admission_reason' => 'Community acquired pneumonia needing IV therapy',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm1Id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm1Id}/admit", ['bed_id' => $bed1Id])
            ->assertOk()->assertJsonPath('data.status', 'admitted')->assertJsonPath('data.current_bed_id', $bed1Id);

        // Second patient cannot be allocated already occupied Bed 1 (409)
        $adm2Id = $this->asToken($docToken)->postJson('/api/v1/admissions', [
            'branch_id' => $branchId,
            'patient_id' => $p2,
            'attending_doctor_id' => $doctorId,
            'admission_type' => 'emergency',
            'admission_reason' => 'Syncope workup',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm2Id}/admit", ['bed_id' => $bed1Id])->assertStatus(409);

        // Cannot manually flip occupied bed status via turnover endpoint (409)
        $this->asToken($nurseToken)->patchJson("/api/v1/beds/{$bed1Id}/status", ['status' => 'available'])->assertStatus(409);

        // Transfer P1 from Bed 1 -> Bed 2; old bed flips to cleaning
        $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm1Id}/transfer", [
            'to_bed_id' => $bed2Id,
            'reason' => 'Moving near nursing station for continuous pulse oximetry',
        ])->assertOk()->assertJsonPath('data.status', 'transferred')->assertJsonPath('data.current_bed_id', $bed2Id);

        $board = $this->asToken($docToken)->getJson('/api/v1/wards/board')->assertOk()->json('data');
        $this->assertSame(1, $board['metrics']['occupied_beds']);
        $this->assertSame(1, $board['metrics']['cleaning_beds']);

        // Turnover cleaning Bed 1 -> available
        $this->asToken($nurseToken)->patchJson("/api/v1/beds/{$bed1Id}/status", ['status' => 'available'])
            ->assertOk()->assertJsonPath('data.status', 'available');

        // Discharge workflow: request -> clear -> complete discharge (Bed 2 moves to cleaning)
        $this->asToken($docToken)->postJson("/api/v1/admissions/{$adm1Id}/request-discharge")->assertOk()->assertJsonPath('data.status', 'discharge_requested');
        $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm1Id}/clear-discharge")->assertOk()->assertJsonPath('data.status', 'cleared');
        $this->asToken($docToken)->postJson("/api/v1/admissions/{$adm1Id}/discharge", [
            'discharge_type' => 'normal',
            'discharge_summary' => 'Afebrile x 48h, transitioned to oral regimen.',
        ])->assertOk()->assertJsonPath('data.status', 'discharged');

        // IPD note role boundary: nurse can draft, cannot sign (403); doctor signs (immutable) and amends (v2)
        $noteId = $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$adm1Id}/notes", [
            'note_type' => 'ward_round',
            'clinical_findings' => 'Lungs clear, SpO2 97% RA.',
            'care_plan' => 'Finalize discharge prescriptions.',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/ipd-notes/{$noteId}/sign")->assertForbidden();
        $this->asToken($docToken)->postJson("/api/v1/ipd-notes/{$noteId}/sign")->assertOk()->assertJsonPath('data.status', 'signed');

        $amend = $this->asToken($docToken)->postJson("/api/v1/ipd-notes/{$noteId}/amend", [
            'amendment_reason' => 'Clarified repeat CXR schedule at 4 weeks',
            'care_plan' => 'Repeat outpatient CXR in 4 weeks.',
        ])->assertCreated()->json('data');
        $this->assertSame(2, $amend['version']);
        $this->assertSame($noteId, $amend['parent_note_id']);

        // Cross-tenant RLS isolation: tenant IPD2 sees zero wards and cannot view admission from IPD1
        $this->asToken($otherToken)->getJson('/api/v1/wards/board')->assertOk()->assertJsonCount(0, 'data.wards');
        $this->asToken($otherToken)->getJson("/api/v1/admissions/{$adm1Id}")->assertNotFound();

        // PostgreSQL immutability triggers block UPDATE on bed_transfers & signed ipd_progress_notes
        app(TenantContext::class)->run($tenant->id, function () use ($adm1Id, $noteId) {
            try {
                DB::transaction(fn () => DB::table('bed_transfers')->where('admission_id', $adm1Id)->update(['reason' => 'tampered']));
                $this->fail('Expected QueryException on bed_transfers UPDATE');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }

            try {
                DB::transaction(fn () => DB::table('ipd_progress_notes')->where('id', $noteId)->update(['clinical_findings' => 'altered']));
                $this->fail('Expected QueryException on signed ipd_progress_notes UPDATE');
            } catch (QueryException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
        });
    }
}
