<?php

namespace Tests\Feature\Phase3;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class NursingAndEmergencyTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_nursing_mar_handover_and_emergency_triage_to_ipd_conversion(): void
    {
        $tenant = $this->makeTenant('EMR1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@emr1.test');
        $this->makeUser($tenant, 'doctor', 'doc@emr1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@emr1.test');
        $this->makeUser($tenant, 'receptionist', 'desk@emr1.test');

        $adminToken = $this->loginToken('admin@emr1.test', 'EMR1');
        $docToken = $this->loginToken('doc@emr1.test', 'EMR1');
        $nurseToken = $this->loginToken('nurse@emr1.test', 'EMR1');
        $deskToken = $this->loginToken('desk@emr1.test', 'EMR1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main ED & Inpatient',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Sofia Alvarez, MD',
            'license_number' => 'ED-9012',
            'consultation_fee' => '250.00',
            'follow_up_fee' => '150.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($deskToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Daniel',
            'last_name' => 'Emergency',
            'date_of_birth' => '1972-11-05',
            'sex' => 'male',
            'phone' => '+1-555-7701',
        ])->assertCreated()->json('data.id');

        $wardId = $this->asToken($adminToken)->postJson('/api/v1/wards', [
            'branch_id' => $branchId,
            'code' => 'MED-1',
            'name' => 'Medical Telemetry',
            'ward_type' => 'general',
        ])->assertCreated()->json('data.id');

        $roomId = $this->asToken($adminToken)->postJson("/api/v1/wards/{$wardId}/rooms", [
            'room_number' => '101',
            'room_type' => 'standard',
            'daily_rate' => '350.00',
        ])->assertCreated()->json('data.id');

        $bedId = $this->asToken($adminToken)->postJson("/api/v1/rooms/{$roomId}/beds", [
            'bed_number' => '101-A',
            'bed_type' => 'electric',
        ])->assertCreated()->json('data.id');

        // 1. Nurse triages emergency arrival (ESI Level 2); receptionist cannot triage (403)
        $this->asToken($deskToken)->postJson('/api/v1/emergency/visits', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'arrival_mode' => 'ambulance',
            'acuity_level' => 2,
            'chief_complaint' => 'Acute chest pressure & diaphoresis',
        ])->assertForbidden();

        $edId = $this->asToken($nurseToken)->postJson('/api/v1/emergency/visits', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'arrival_mode' => 'ambulance',
            'acuity_level' => 2,
            'chief_complaint' => 'Acute chest pressure & diaphoresis',
            'bay_label' => 'Resus-2',
        ])->assertCreated()->assertJsonPath('data.status', 'triaged')->json('data.id');

        // 2. Doctor converts ED visit directly into an inpatient admission with bed allocation
        $admitRes = $this->asToken($docToken)->postJson("/api/v1/emergency/visits/{$edId}/admit-to-ipd", [
            'attending_doctor_id' => $doctorId,
            'bed_id' => $bedId,
            'provisional_diagnosis' => 'Rule out ACS — telemetry monitoring',
        ])->assertCreated()->json('data');

        $this->assertSame('admitted_to_ipd', $admitRes['emergency_visit']['status']);
        $admissionId = $admitRes['admission']['id'];
        $this->assertSame('admitted', $admitRes['admission']['status']);

        // 3. MAR schedule & nurse administration + hold validation
        $mar1Id = $this->asToken($docToken)->postJson("/api/v1/admissions/{$admissionId}/mar", [
            'medication_name' => 'Aspirin 81 mg PO',
            'dose' => '81 mg',
            'route' => 'oral',
            'frequency' => 'Daily',
            'scheduled_for' => now('UTC')->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $mar2Id = $this->asToken($docToken)->postJson("/api/v1/admissions/{$admissionId}/mar", [
            'medication_name' => 'Metoprolol Tartrate 25 mg PO',
            'dose' => '25 mg',
            'route' => 'oral',
            'frequency' => 'BID',
            'scheduled_for' => now('UTC')->addHour()->toIso8601String(),
        ])->assertCreated()->json('data.id');

        // Receptionist is denied MAR
        $this->asToken($deskToken)->postJson("/api/v1/mar/{$mar1Id}/record", ['status' => 'administered'])->assertForbidden();

        // Nurse administers dose 1 cleanly
        $this->asToken($nurseToken)->postJson("/api/v1/mar/{$mar1Id}/record", [
            'status' => 'administered',
            'notes' => 'Given with water',
        ])->assertOk()->assertJsonPath('data.status', 'administered');

        // Holding dose 2 without reason is rejected (422)
        $this->asToken($nurseToken)->postJson("/api/v1/mar/{$mar2Id}/record", ['status' => 'held'])->assertStatus(422);
        $this->asToken($nurseToken)->postJson("/api/v1/mar/{$mar2Id}/record", [
            'status' => 'held',
            'hold_or_refusal_reason' => 'SBP 92 mmHg — held per parameter note',
        ])->assertOk()->assertJsonPath('data.status', 'held');

        // 4. Nursing I&O + Shift Handover + acknowledgment
        $handoverId = $this->asToken($nurseToken)->postJson("/api/v1/admissions/{$admissionId}/nursing-care", [
            'entry_type' => 'shift_handover',
            'shift' => 'evening',
            'intake_ml' => 450,
            'output_ml' => 380,
            'summary' => 'Telemetry sinus rhythm; troponin pending.',
            'incoming_nurse_name' => 'Nurse Night Team',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/nursing-care/{$handoverId}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.acknowledged_by_name', 'Nurse Test');
    }
}
