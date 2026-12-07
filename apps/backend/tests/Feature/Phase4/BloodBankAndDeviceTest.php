<?php

namespace Tests\Feature\Phase4;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class BloodBankAndDeviceTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_blood_bank_cross_match_transfusion_quarantine_and_device_gateway_ingest(): void
    {
        $tenant = $this->makeTenant('BB1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@bb1.test');
        $this->makeUser($tenant, 'doctor', 'doc@bb1.test');
        $this->makeUser($tenant, 'lab_technician', 'lab@bb1.test');
        $this->makeUser($tenant, 'receptionist', 'desk@bb1.test');

        $adminToken = $this->loginToken('admin@bb1.test', 'BB1');
        $docToken = $this->loginToken('doc@bb1.test', 'BB1');
        $labToken = $this->loginToken('lab@bb1.test', 'BB1');
        $deskToken = $this->loginToken('desk@bb1.test', 'BB1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Blood Bank',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Hematologist, MD',
            'license_number' => 'MD-BB-1',
            'consultation_fee' => '200.00',
            'follow_up_fee' => '100.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Grace',
            'last_name' => 'Recipient',
            'date_of_birth' => '1982-06-15',
            'sex' => 'female',
            'phone' => '+1-555-6401',
        ])->assertCreated()->json('data.id');

        // 1. Blood Unit -> Request Transfusion -> Must cross-match before starting -> Reaction Quarantines Unit
        $unitId = $this->asToken($labToken)->postJson('/api/v1/blood-bank/units', [
            'branch_id' => $branchId,
            'unit_number' => 'BB-ONEG-01',
            'blood_group' => 'O-',
            'component_type' => 'prbc',
            'volume_ml' => 350,
            'expires_at' => now('UTC')->addDays(25)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $btId = $this->asToken($docToken)->postJson('/api/v1/blood-bank/transfusions', [
            'branch_id' => $branchId,
            'blood_unit_id' => $unitId,
            'patient_id' => $patientId,
            'ordered_by_doctor_id' => $doctorId,
            'pre_transfusion_vitals' => 'BP 118/76, HR 78, T 36.7C',
        ])->assertCreated()->json('data.id');

        // Cannot start without compatible cross-match (422)
        $this->asToken($labToken)->postJson("/api/v1/blood-bank/transfusions/{$btId}/update", ['action' => 'start'])->assertStatus(422);

        $this->asToken($labToken)->postJson("/api/v1/blood-bank/transfusions/{$btId}/update", ['action' => 'cross_match_compatible'])
            ->assertOk()->assertJsonPath('data.status', 'cross_matched');

        $this->asToken($docToken)->postJson("/api/v1/blood-bank/transfusions/{$btId}/update", ['action' => 'start'])
            ->assertOk()->assertJsonPath('data.status', 'transfusing');

        $this->asToken($docToken)->postJson("/api/v1/blood-bank/transfusions/{$btId}/update", [
            'action' => 'reaction',
            'reaction_notes' => 'Mild febrile non-hemolytic reaction; stopped infusion.',
        ])->assertOk()->assertJsonPath('data.status', 'reaction_reported')->assertJsonPath('data.blood_unit.status', 'quarantined');

        // 2. Medical Device Registry & Ingestion Log
        $this->asToken($deskToken)->postJson('/api/v1/devices', [
            'branch_id' => $branchId,
            'device_code' => 'LAB-ANALYZER-1',
            'name' => 'Sysmex XN-1000',
            'category' => 'lab_analyzer',
            'protocol' => 'astm',
        ])->assertForbidden();

        $devId = $this->asToken($adminToken)->postJson('/api/v1/devices', [
            'branch_id' => $branchId,
            'device_code' => 'LAB-ANALYZER-1',
            'name' => 'Sysmex XN-1000',
            'category' => 'lab_analyzer',
            'protocol' => 'astm',
        ])->assertCreated()->json('data.id');

        $this->asToken($adminToken)->postJson("/api/v1/devices/{$devId}/ingest", [
            'patient_id' => $patientId,
            'message_type' => 'ORU^R01',
            'payload_summary' => ['wbc' => '6.4', 'hb' => '13.2'],
        ])->assertCreated()->assertJsonPath('data.validation_status', 'accepted');
    }
}
