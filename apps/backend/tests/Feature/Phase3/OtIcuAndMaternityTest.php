<?php

namespace Tests\Feature\Phase3;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class OtIcuAndMaternityTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_ot_who_checklist_conflict_lock_icu_telemetry_and_maternity_newborn_mpi(): void
    {
        $tenant = $this->makeTenant('SPEC1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@spec1.test');
        $this->makeUser($tenant, 'doctor', 'doc@spec1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@spec1.test');

        $adminToken = $this->loginToken('admin@spec1.test', 'SPEC1');
        $docToken = $this->loginToken('doc@spec1.test', 'SPEC1');
        $nurseToken = $this->loginToken('nurse@spec1.test', 'SPEC1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Specialty Surgical Pavilion',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $surgeonId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Maya Surgeon, MD',
            'license_number' => 'SURG-441',
            'consultation_fee' => '300.00',
            'follow_up_fee' => '150.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $motherId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Elena',
            'last_name' => 'Mother',
            'date_of_birth' => '1994-03-19',
            'sex' => 'female',
            'phone' => '+1-555-8801',
        ])->assertCreated()->json('data.id');

        $icuPatientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Marcus',
            'last_name' => 'Critical',
            'date_of_birth' => '1965-07-04',
            'sex' => 'male',
            'phone' => '+1-555-8802',
        ])->assertCreated()->json('data.id');

        // 1. OT Theatre, Conflict Locking & WHO Checklist Enforcement
        $otId = $this->asToken($adminToken)->postJson('/api/v1/ot/theatres', [
            'branch_id' => $branchId,
            'code' => 'OT-MAJOR-1',
            'name' => 'Major Surgical Suite 1',
            'theatre_type' => 'major',
        ])->assertCreated()->json('data.id');

        $start = now('UTC')->toImmutable()->addDay()->setTime(10, 0);
        $surgeryId = $this->asToken($docToken)->postJson('/api/v1/ot/surgeries', [
            'branch_id' => $branchId,
            'operation_theatre_id' => $otId,
            'patient_id' => $icuPatientId,
            'lead_surgeon_id' => $surgeonId,
            'procedure_name' => 'Laparoscopic Cholecystectomy',
            'pre_op_diagnosis' => 'Symptomatic cholelithiasis',
            'priority' => 'elective',
            'scheduled_start' => $start->toIso8601String(),
            'scheduled_end' => $start->addHours(2)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        // Overlapping booking rejected (409)
        $this->asToken($docToken)->postJson('/api/v1/ot/surgeries', [
            'branch_id' => $branchId,
            'operation_theatre_id' => $otId,
            'patient_id' => $motherId,
            'lead_surgeon_id' => $surgeonId,
            'procedure_name' => 'Appendectomy',
            'pre_op_diagnosis' => 'Appendicitis',
            'priority' => 'elective',
            'scheduled_start' => $start->addMinutes(30)->toIso8601String(),
            'scheduled_end' => $start->addHours(2)->toIso8601String(),
        ])->assertStatus(409);

        // Elective surgery cannot enter in_progress without Sign-In + Time-Out
        $this->asToken($docToken)->postJson("/api/v1/ot/surgeries/{$surgeryId}/status", ['status' => 'in_progress'])->assertStatus(422);

        $this->asToken($nurseToken)->postJson("/api/v1/ot/surgeries/{$surgeryId}/checklist", [
            'sign_in_completed' => true,
            'time_out_completed' => true,
        ])->assertOk()->assertJsonPath('data.status', 'pre_op_ready');

        $this->asToken($docToken)->postJson("/api/v1/ot/surgeries/{$surgeryId}/status", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');

        // Sign-out + operative notes required for completion; completing moves theatre to cleaning
        $this->asToken($nurseToken)->postJson("/api/v1/ot/surgeries/{$surgeryId}/checklist", [
            'sign_out_completed' => true,
        ])->assertOk();

        $this->asToken($docToken)->postJson("/api/v1/ot/surgeries/{$surgeryId}/status", [
            'status' => 'completed',
            'operative_notes' => 'Procedure tolerated well; estimated blood loss minimal.',
        ])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.operation_theatre.status', 'cleaning');

        // 2. ICU Bedside Device Provenance, Conflict Check & Critical Alert Acknowledgment
        $icuWardId = $this->asToken($adminToken)->postJson('/api/v1/wards', [
            'branch_id' => $branchId,
            'code' => 'ICU-A',
            'name' => 'Surgical ICU',
            'ward_type' => 'icu',
        ])->assertCreated()->json('data.id');
        $icuRoomId = $this->asToken($adminToken)->postJson("/api/v1/wards/{$icuWardId}/rooms", [
            'room_number' => 'ICU-1',
            'room_type' => 'icu_bay',
            'daily_rate' => '950.00',
        ])->assertCreated()->json('data.id');
        $icuBedId = $this->asToken($adminToken)->postJson("/api/v1/rooms/{$icuRoomId}/beds", [
            'bed_number' => 'ICU-1A',
            'bed_type' => 'icu_ventilator',
            'has_monitor' => true,
        ])->assertCreated()->json('data.id');

        $icuAdmId = $this->asToken($docToken)->postJson('/api/v1/admissions', [
            'branch_id' => $branchId,
            'patient_id' => $icuPatientId,
            'attending_doctor_id' => $surgeonId,
            'admission_type' => 'icu_direct',
            'admission_reason' => 'Post-op hemodynamic monitoring',
            'bed_id' => $icuBedId,
        ])->assertCreated()->json('data.id');

        $bindingId = $this->asToken($nurseToken)->postJson('/api/v1/icu/device-bindings', [
            'admission_id' => $icuAdmId,
            'device_code' => 'GE-CARESCAPE-99',
            'device_type' => 'multipara_monitor',
        ])->assertCreated()->json('data.id');

        // Duplicate active device binding rejected (409)
        $this->asToken($nurseToken)->postJson('/api/v1/icu/device-bindings', [
            'admission_id' => $icuAdmId,
            'device_code' => 'GE-CARESCAPE-99',
            'device_type' => 'multipara_monitor',
        ])->assertStatus(409);

        $obsId = $this->asToken($nurseToken)->postJson('/api/v1/icu/observations', [
            'admission_id' => $icuAdmId,
            'device_binding_id' => $bindingId,
            'parameter_name' => 'SpO2',
            'parameter_value' => '86',
            'unit' => '%',
            'is_critical' => true,
        ])->assertCreated()->json('data.id');

        $this->asToken($docToken)->postJson("/api/v1/icu/observations/{$obsId}/acknowledge", [
            'acknowledgment_note' => 'Increased FiO2 and bedside respiratory assessment done',
        ])->assertOk()->assertJsonPath('data.acknowledgment_note', 'Increased FiO2 and bedside respiratory assessment done');

        $icuOverview = $this->asToken($docToken)->getJson('/api/v1/icu/overview')->assertOk()->json('data');
        $this->assertSame(0, $icuOverview['metrics']['unacknowledged_critical_alerts']);

        // 3. Maternity & Newborn Delivery with automatic Baby MPI creation
        $matId = $this->asToken($docToken)->postJson('/api/v1/maternity/records', [
            'branch_id' => $branchId,
            'mother_patient_id' => $motherId,
            'obstetrician_id' => $surgeonId,
            'gravida' => 1,
            'para' => 0,
            'gestational_weeks' => 40,
            'risk_level' => 'low',
        ])->assertCreated()->json('data.id');

        $newborn = $this->asToken($docToken)->postJson("/api/v1/maternity/records/{$matId}/deliveries", [
            'delivery_mode' => 'spontaneous_vaginal',
            'sex' => 'female',
            'birth_weight_grams' => 3320,
            'apgar_1min' => 8,
            'apgar_5min' => 9,
            'register_baby_in_mpi' => true,
            'baby_first_name' => 'Baby Lily',
        ])->assertCreated()->json('data');

        $this->assertNotNull($newborn['baby_patient_id']);
        $this->assertSame('Baby Lily', $newborn['baby_patient']['first_name']);
        $this->assertMatchesRegularExpression('/PT-\d{6}$/', $newborn['baby_patient']['patient_code']);
    }
}
