<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AppointmentBookingService
{
    public function __construct(
        private TenantContext $ctx,
        private NumberingSequenceService $sequences,
        private AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function book(array $data): Appointment
    {
        $tenantId = $this->ctx->tenantId();
        $doctor = Doctor::findOrFail($data['doctor_id']);
        $patient = Patient::findOrFail($data['patient_id']);
        abort_if($patient->status === 'merged', 422, 'Cannot book appointment for a merged patient record.');

        $start = CarbonImmutable::parse($data['scheduled_start'], 'UTC')->utc();
        $duration = (int) ($data['duration_minutes'] ?? $doctor->default_slot_minutes ?? 20);
        $end = $start->addMinutes($duration);

        return DB::transaction(function () use ($tenantId, $doctor, $patient, $data, $start, $end, $duration) {
            DB::selectOne(
                "SELECT pg_advisory_xact_lock(hashtext('appt:' || ? || ':' || ? || ':' || ?))",
                [(string) $tenantId, $doctor->id, $start->toDateString()]
            );

            $onLeave = DoctorLeave::where('doctor_id', $doctor->id)
                ->where('status', 'approved')
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();
            if ($onLeave) {
                throw new HttpException(409, 'Doctor is on approved leave during the selected time slot.');
            }

            $overlaps = Appointment::where('doctor_id', $doctor->id)
                ->whereNotIn('status', ['cancelled', 'no_show', 'rescheduled'])
                ->where('scheduled_start', '<', $end)
                ->where('scheduled_end', '>', $start)
                ->exists();
            if ($overlaps) {
                throw new HttpException(409, 'Selected time slot conflicts with an existing appointment for this doctor.');
            }

            $number = $this->sequences->nextCode('appointment', $data['branch_id'], 'APT-', 6);

            $appointment = Appointment::create([
                'branch_id' => $data['branch_id'],
                'department_id' => $data['department_id'] ?? $doctor->department_id,
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'appointment_number' => $number,
                'appointment_type' => $data['appointment_type'] ?? 'consultation',
                'status' => 'scheduled',
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'duration_minutes' => $duration,
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
                'booking_source' => $data['booking_source'] ?? 'desk',
                'is_walk_in' => (bool) ($data['is_walk_in'] ?? false),
                'created_by' => Auth::id(),
            ]);

            $this->audit->record('appointments.booked', 'appointment', $appointment->id, [
                'doctor_id' => $doctor->id,
                'scheduled_start' => $start->toIso8601String(),
            ]);

            return $appointment;
        });
    }

    public function reschedule(Appointment $appointment, string $newStartIso, ?int $durationMinutes = null): Appointment
    {
        abort_if(in_array($appointment->status, ['completed', 'cancelled'], true), 409, 'Completed or cancelled appointments cannot be rescheduled.');

        $tenantId = $this->ctx->tenantId();
        $start = CarbonImmutable::parse($newStartIso, 'UTC')->utc();
        $duration = $durationMinutes ?? $appointment->duration_minutes;
        $end = $start->addMinutes($duration);

        return DB::transaction(function () use ($tenantId, $appointment, $start, $end, $duration) {
            DB::selectOne(
                "SELECT pg_advisory_xact_lock(hashtext('appt:' || ? || ':' || ? || ':' || ?))",
                [(string) $tenantId, $appointment->doctor_id, $start->toDateString()]
            );

            $overlaps = Appointment::where('doctor_id', $appointment->doctor_id)
                ->where('id', '!=', $appointment->id)
                ->whereNotIn('status', ['cancelled', 'no_show', 'rescheduled'])
                ->where('scheduled_start', '<', $end)
                ->where('scheduled_end', '>', $start)
                ->exists();
            if ($overlaps) {
                throw new HttpException(409, 'Rescheduled time conflicts with another appointment.');
            }

            $appointment->forceFill([
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'duration_minutes' => $duration,
                'status' => 'scheduled',
            ])->save();

            $this->audit->record('appointments.rescheduled', 'appointment', $appointment->id, [
                'scheduled_start' => $start->toIso8601String(),
            ]);

            return $appointment;
        });
    }

    /**
     * @return list<array{start: string, end: string, available: bool, reason?: string}>
     */
    public function availability(Doctor $doctor, string $dateStr): array
    {
        $date = CarbonImmutable::parse($dateStr, 'UTC')->startOfDay();
        $dow = $date->dayOfWeek;

        $schedules = DoctorSchedule::where('doctor_id', $doctor->id)
            ->where('day_of_week', $dow)
            ->where('is_active', true)
            ->get();

        if ($schedules->isEmpty()) {
            return [];
        }

        $dayStart = $date->startOfDay();
        $dayEnd = $date->endOfDay();

        $leaves = DoctorLeave::where('doctor_id', $doctor->id)
            ->where('status', 'approved')
            ->where('starts_at', '<=', $dayEnd)
            ->where('ends_at', '>=', $dayStart)
            ->get();

        $booked = Appointment::where('doctor_id', $doctor->id)
            ->whereNotIn('status', ['cancelled', 'no_show', 'rescheduled'])
            ->where('scheduled_start', '<=', $dayEnd)
            ->where('scheduled_end', '>=', $dayStart)
            ->get();

        $slots = [];
        foreach ($schedules as $sched) {
            $cursor = CarbonImmutable::parse("{$dateStr} {$sched->start_time}", 'UTC');
            $limit = CarbonImmutable::parse("{$dateStr} {$sched->end_time}", 'UTC');
            $step = max(5, (int) $sched->slot_duration_minutes);

            while ($cursor->addMinutes($step)->lte($limit)) {
                $slotEnd = $cursor->addMinutes($step);
                $isOnLeave = $leaves->contains(fn ($l) => $l->starts_at->lt($slotEnd) && $l->ends_at->gt($cursor));
                $isBooked = $booked->contains(fn ($a) => $a->scheduled_start->lt($slotEnd) && $a->scheduled_end->gt($cursor));

                $entry = [
                    'start' => $cursor->toIso8601String(),
                    'end' => $slotEnd->toIso8601String(),
                    'available' => ! $isOnLeave && ! $isBooked,
                ];
                if ($isOnLeave) {
                    $entry['reason'] = 'on_leave';
                } elseif ($isBooked) {
                    $entry['reason'] = 'booked';
                }
                $slots[] = $entry;
                $cursor = $slotEnd;
            }
        }

        return $slots;
    }
}
