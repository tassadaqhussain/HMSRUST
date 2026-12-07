<?php

namespace Tests\Feature\Phase4;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class LabAndRadiologyTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_lis_workflow_immutability_and_radiology_report_boundaries(): void
    {
        $tenant = $this->makeTenant('DIAG1');
        $otherTenant = $this->makeTenant('DIAG2');
        $this->makeUser($tenant, 'hospital_admin', 'admin@diag1.test');
        $this->makeUser($tenant, 'doctor', 'doc@diag1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@diag1.test');
        $this->makeUser($tenant, 'lab_technician', 'lab@diag1.test');
        $this->makeUser($tenant, 'radiologist', 'rad@diag1.test');
        $this->makeUser($otherTenant, 'hospital_admin', 'admin@diag2.test');

        $adminToken = $this->loginToken('admin@diag1.test', 'DIAG1');
        $docToken = $this->loginToken('doc@diag1.test', 'DIAG1');
        $nurseToken = $this->loginToken('nurse@diag1.test', 'DIAG1');
        $labToken = $this->loginToken('lab@diag1.test', 'DIAG1');
        $radToken = $this->loginToken('rad@diag1.test', 'DIAG1');
        $otherToken = $this->loginToken('admin@diag2.test', 'DIAG2');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Diagnostics Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Arthur Ordering, MD',
            'license_number' => 'MD-DIAG-11',
            'consultation_fee' => '150.00',
            'follow_up_fee' => '90.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Victor',
            'last_name' => 'Diagnostics',
            'date_of_birth' => '1970-01-20',
            'sex' => 'male',
            'phone' => '+1-555-6201',
        ])->assertCreated()->json('data.id');

        // 1. LIS: Test -> Order -> Collect Sample -> Enter Critical Result -> Doctor Verifies & Acknowledges
        $testId = $this->asToken($docToken)->postJson('/api/v1/lab/tests', [
            'code' => 'K-SERUM',
            'name' => 'Serum Potassium',
            'category' => 'biochemistry',
            'specimen_type' => 'serum',
            'unit' => 'mmol/L',
            'reference_range' => '3.5 - 5.1',
            'price' => '28.00',
        ])->assertCreated()->json('data.id');

        $labOrderId = $this->asToken($docToken)->postJson('/api/v1/lab/orders', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'ordered_by_doctor_id' => $doctorId,
            'lab_test_id' => $testId,
            'priority' => 'stat',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/lab/orders/{$labOrderId}/collect-sample", ['specimen_barcode' => 'SMP-991'])
            ->assertOk()->assertJsonPath('data.status', 'sample_collected');

        $this->asToken($labToken)->postJson("/api/v1/lab/orders/{$labOrderId}/enter-result", [
            'result_value' => '6.8',
            'abnormal_flag' => 'critical',
            'result_notes' => 'No hemolysis noted; repeat confirmed.',
        ])->assertOk()->assertJsonPath('data.status', 'result_entered');

        // Lab tech cannot verify (403); Doctor verifies and acknowledges critical value
        $this->asToken($labToken)->postJson("/api/v1/lab/orders/{$labOrderId}/verify")->assertForbidden();
        $this->asToken($docToken)->postJson("/api/v1/lab/orders/{$labOrderId}/verify")->assertOk()->assertJsonPath('data.status', 'verified');
        $this->asToken($docToken)->postJson("/api/v1/lab/orders/{$labOrderId}/acknowledge-critical")
            ->assertOk()->assertJsonPath('data.critical_acknowledged_by_name', 'Doctor Test');

        // 2. Radiology: Order -> Nurse denied report signing (403) -> Radiologist verifies
        $radOrderId = $this->asToken($docToken)->postJson('/api/v1/radiology/orders', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'ordered_by_doctor_id' => $doctorId,
            'modality' => 'ct',
            'study_name' => 'CT Chest Without Contrast',
            'clinical_indication' => 'Persistent cough and dyspnea',
            'priority' => 'urgent',
        ])->assertCreated()->json('data.id');

        $this->asToken($nurseToken)->postJson("/api/v1/radiology/orders/{$radOrderId}/report", [
            'findings' => 'Clear lungs.',
            'impression' => 'Normal.',
        ])->assertForbidden();

        $this->asToken($radToken)->postJson("/api/v1/radiology/orders/{$radOrderId}/report", [
            'findings' => 'No focal consolidation, pleural effusion, or pneumothorax.',
            'impression' => 'Unremarkable non-contrast CT chest.',
            'verify' => true,
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        // Cross-tenant RLS check
        $this->asToken($otherToken)->getJson('/api/v1/lab/orders')->assertOk()->assertJsonCount(0, 'data');

        // Trigger protects verified lab result_value from silent modification
        $this->expectException(QueryException::class);
        app(TenantContext::class)->run($tenant->id, function () use ($labOrderId) {
            DB::transaction(fn () => DB::table('lab_orders')->where('id', $labOrderId)->update(['result_value' => '4.2']));
        });
    }
}
