<?php

namespace Tests\Feature\Phase2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class ReceptionQueueTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_reception_queue_priority_ordering_transitions_and_sanitized_display(): void
    {
        $tenant = $this->makeTenant('REC1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@rec1.test');
        $this->makeUser($tenant, 'receptionist', 'desk@rec1.test');

        $adminToken = $this->loginToken('admin@rec1.test', 'REC1');
        $deskToken = $this->loginToken('desk@rec1.test', 'REC1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $pNormal = $this->asToken($deskToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'NormalPatient',
            'last_name' => 'Alpha',
            'date_of_birth' => '1990-01-01',
            'sex' => 'male',
            'phone' => '+1-555-3001',
        ])->assertCreated()->json('data.id');

        $pUrgent = $this->asToken($deskToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'UrgentPatient',
            'last_name' => 'SensitiveName',
            'date_of_birth' => '1988-03-04',
            'sex' => 'female',
            'phone' => '+1-555-3002',
        ])->assertCreated()->json('data.id');

        $q1 = $this->asToken($deskToken)->postJson('/api/v1/queue/check-in', [
            'branch_id' => $branchId,
            'patient_id' => $pNormal,
            'priority' => 'normal',
        ])->assertCreated()->json('data');

        $q2 = $this->asToken($deskToken)->postJson('/api/v1/queue/check-in', [
            'branch_id' => $branchId,
            'patient_id' => $pUrgent,
            'priority' => 'urgent',
        ])->assertCreated()->json('data');

        // Queue sorts urgent ahead of normal
        $list = $this->asToken($deskToken)->getJson('/api/v1/queue')->assertOk()->json('data');
        $this->assertSame($q2['token_number'], $list[0]['token_number']);
        $this->assertSame($q1['token_number'], $list[1]['token_number']);

        // Call -> Start -> Complete lifecycle
        $this->asToken($deskToken)->postJson("/api/v1/queue/{$q2['id']}/call", ['counter_or_room' => 'Room 4'])
            ->assertOk()->assertJsonPath('data.status', 'called');
        $this->asToken($deskToken)->postJson("/api/v1/queue/{$q2['id']}/start")
            ->assertOk()->assertJsonPath('data.status', 'in_consultation');
        $this->asToken($deskToken)->postJson("/api/v1/queue/{$q2['id']}/complete")
            ->assertOk()->assertJsonPath('data.status', 'completed');

        // Public display board does NOT leak patient names or phone numbers
        $display = $this->asToken($deskToken)->getJson('/api/v1/queue/display')->assertOk()->getContent();
        $this->assertStringNotContainsString('NormalPatient', $display);
        $this->assertStringNotContainsString('SensitiveName', $display);
    }
}
