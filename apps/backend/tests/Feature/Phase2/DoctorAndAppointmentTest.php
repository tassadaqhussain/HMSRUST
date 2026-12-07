<?php

namespace Tests\Feature\Phase2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class DoctorAndAppointmentTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_doctor_schedule_availability_and_double_booking_prevention(): void
    {
        $tenant = $this->makeTenant('APT1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@apt1.test');
        $this->makeUser($tenant, 'receptionist', 'desk@apt1.test');

        $adminToken = $this->loginToken('admin@apt1.test', 'APT1');
        $deskToken = $this->loginToken('desk@apt1.test', 'APT1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $doctorId = $this->asToken($adminToken)->postJson('/api/v1/doctors', [
            'primary_branch_id' => $branchId,
            'full_name' => 'Dr. Amir Patel',
            'license_number' => 'MED-5001',
            'consultation_fee' => '225.00',
            'follow_up_fee' => '125.00',
            'currency' => 'USD',
            'default_slot_minutes' => 30,
        ])->assertCreated()->assertJsonPath('data.consultation_fee', '225.00')->json('data.id');

        // Configure Monday (dow=1) 09:00-11:00 (30 min slots => 4 slots)
        $this->asToken($adminToken)->putJson("/api/v1/doctors/{$doctorId}/schedules", [
            'schedules' => [[
                'branch_id' => $branchId,
                'day_of_week' => 1,
                'start_time' => '09:00',
                'end_time' => '11:00',
                'slot_duration_minutes' => 30,
            ]],
        ])->assertOk();

        $patientId = $this->asToken($deskToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Samuel',
            'last_name' => 'Kowalski',
            'date_of_birth' => '1970-02-01',
            'sex' => 'male',
            'phone' => '+1-555-8100',
        ])->assertCreated()->json('data.id');

        // Pick next Monday
        $monday = now('UTC')->next('Monday')->format('Y-m-d');
        $slots = $this->asToken($deskToken)->getJson("/api/v1/doctors/{$doctorId}/availability?date={$monday}")
            ->assertOk()->json('data');
        $this->assertCount(4, $slots);
        $this->assertTrue($slots[0]['available']);

        // Book first slot (09:00-09:30)
        $apptId = $this->asToken($deskToken)->postJson('/api/v1/appointments', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_id' => $doctorId,
            'scheduled_start' => "{$monday}T09:00:00Z",
            'duration_minutes' => 30,
            'reason' => 'Chest pain evaluation',
        ])->assertCreated()->json('data.id');

        // Overlapping booking at 09:15 for same doctor is rejected with 409
        $this->asToken($deskToken)->postJson('/api/v1/appointments', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_id' => $doctorId,
            'scheduled_start' => "{$monday}T09:15:00Z",
            'duration_minutes' => 30,
        ])->assertStatus(409);

        // Exact double booking at 09:00 is rejected with 409
        $this->asToken($deskToken)->postJson('/api/v1/appointments', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_id' => $doctorId,
            'scheduled_start' => "{$monday}T09:00:00Z",
            'duration_minutes' => 30,
        ])->assertStatus(409);

        // Availability now marks slot 0 as booked
        $slotsAfter = $this->asToken($deskToken)->getJson("/api/v1/doctors/{$doctorId}/availability?date={$monday}")
            ->assertOk()->json('data');
        $this->assertFalse($slotsAfter[0]['available']);
        $this->assertSame('booked', $slotsAfter[0]['reason']);

        // Confirm & Check-in generates Queue Token
        $this->asToken($deskToken)->postJson("/api/v1/appointments/{$apptId}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $queueEntry = $this->asToken($deskToken)->postJson("/api/v1/appointments/{$apptId}/check-in", ['priority' => 'priority'])
            ->assertCreated()->json('data');
        $this->assertStringStartsWith('MAIN-', $queueEntry['token_number']);
    }
}
