<?php

namespace Tests\Feature\Phase4;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class PharmacyFefoTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_allergy_guard_rx_signing_fefo_batch_deduction_and_immutable_dispense_ledger(): void
    {
        $tenant = $this->makeTenant('RX1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@rx1.test');
        $this->makeUser($tenant, 'doctor', 'doc@rx1.test');
        $this->makeUser($tenant, 'nurse', 'nurse@rx1.test');
        $this->makeUser($tenant, 'pharmacist', 'pharma@rx1.test');

        $adminToken = $this->loginToken('admin@rx1.test', 'RX1');
        $docToken = $this->loginToken('doc@rx1.test', 'RX1');
        $nurseToken = $this->loginToken('nurse@rx1.test', 'RX1');
        $pharmaToken = $this->loginToken('pharma@rx1.test', 'RX1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Pharmacy Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Helen Prescriber, MD',
            'license_number' => 'MD-RX-101',
            'consultation_fee' => '180.00',
            'follow_up_fee' => '90.00',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Clara',
            'last_name' => 'Allergic',
            'date_of_birth' => '1986-09-10',
            'sex' => 'female',
            'phone' => '+1-555-6001',
        ])->assertCreated()->json('data.id');

        // Document active allergy on patient
        $this->asToken($docToken)->postJson("/api/v1/patients/{$patientId}/allergies", [
            'allergen' => 'Sulfa Drugs',
            'category' => 'medication',
            'severity' => 'severe',
            'reaction' => 'Stevens-Johnson risk',
        ])->assertCreated();

        // Pharmacist creates medication & 3 batches (expired, early +30d, late +180d)
        $medId = $this->asToken($pharmaToken)->postJson('/api/v1/pharmacy/medications', [
            'code' => 'AMOX-500',
            'generic_name' => 'Amoxicillin',
            'dosage_form' => 'capsule',
            'strength' => '500 mg',
            'unit_price' => '1.25',
            'currency' => 'USD',
        ])->assertCreated()->json('data.id');

        $this->asToken($pharmaToken)->postJson("/api/v1/pharmacy/medications/{$medId}/batches", [
            'branch_id' => $branchId,
            'batch_number' => 'BATCH-EXPIRED',
            'expiry_date' => now('UTC')->subDays(5)->format('Y-m-d'),
            'quantity_received' => 100,
            'unit_cost' => '0.40',
        ])->assertCreated();

        $earlyBatchId = $this->asToken($pharmaToken)->postJson("/api/v1/pharmacy/medications/{$medId}/batches", [
            'branch_id' => $branchId,
            'batch_number' => 'BATCH-EARLY',
            'expiry_date' => now('UTC')->addDays(30)->format('Y-m-d'),
            'quantity_received' => 10,
            'unit_cost' => '0.50',
        ])->assertCreated()->json('data.id');

        $lateBatchId = $this->asToken($pharmaToken)->postJson("/api/v1/pharmacy/medications/{$medId}/batches", [
            'branch_id' => $branchId,
            'batch_number' => 'BATCH-LATE',
            'expiry_date' => now('UTC')->addDays(180)->format('Y-m-d'),
            'quantity_received' => 50,
            'unit_cost' => '0.50',
        ])->assertCreated()->json('data.id');

        // Creating Rx without allergy_acknowledged fails (422)
        $rxPayload = [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'prescriber_id' => $doctorId,
            'allergy_acknowledged' => false,
            'items' => [[
                'medication_id' => $medId,
                'dose' => '500 mg',
                'route' => 'oral',
                'frequency' => 'TID',
                'duration_days' => 5,
                'quantity_prescribed' => 15,
            ]],
        ];
        $this->asToken($docToken)->postJson('/api/v1/prescriptions', $rxPayload)->assertStatus(422);

        // Creating with allergy_acknowledged = true succeeds
        $rxPayload['allergy_acknowledged'] = true;
        $rxRes = $this->asToken($docToken)->postJson('/api/v1/prescriptions', $rxPayload)->assertCreated()->json('data');
        $rxId = $rxRes['id'];
        $itemId = $rxRes['items'][0]['id'];

        // Nurse cannot sign Rx (403); draft Rx cannot be dispensed (409)
        $this->asToken($nurseToken)->postJson("/api/v1/prescriptions/{$rxId}/sign")->assertForbidden();
        $this->asToken($pharmaToken)->postJson("/api/v1/prescriptions/{$rxId}/dispense", [
            'prescription_item_id' => $itemId,
            'quantity' => 15,
        ])->assertStatus(409);

        // Doctor signs Rx -> Pharmacist dispenses 15 via FEFO (10 from early + 5 from late; skips expired)
        $this->asToken($docToken)->postJson("/api/v1/prescriptions/{$rxId}/sign")->assertOk()->assertJsonPath('data.status', 'signed');

        $dispenseRes = $this->asToken($pharmaToken)->postJson("/api/v1/prescriptions/{$rxId}/dispense", [
            'prescription_item_id' => $itemId,
            'quantity' => 15,
        ])->assertCreated()->json('data');

        $this->assertSame('dispensed', $dispenseRes['prescription']['status']);
        $this->assertCount(2, $dispenseRes['dispenses']);
        $this->assertSame($earlyBatchId, $dispenseRes['dispenses'][0]['medication_batch_id']);
        $this->assertSame('12.50', $dispenseRes['dispenses'][0]['total_amount']);
        $this->assertSame($lateBatchId, $dispenseRes['dispenses'][1]['medication_batch_id']);
        $this->assertSame('6.25', $dispenseRes['dispenses'][1]['total_amount']);

        // Append-only pharmacy_dispenses trigger rejects UPDATE
        $this->expectException(QueryException::class);
        app(TenantContext::class)->run($tenant->id, function () use ($rxId) {
            DB::transaction(fn () => DB::table('pharmacy_dispenses')->where('prescription_id', $rxId)->update(['total_amount' => '0.00']));
        });
    }
}
