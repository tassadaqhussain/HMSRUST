<?php

namespace App\Modules\OperationTheatre\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\OperationTheatre\Models\OperationTheatre;
use App\Modules\OperationTheatre\Models\Surgery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OtSchedulingService
{
    public function __construct(
        private NumberingSequenceService $sequences,
        private AuditService $audit,
    ) {}

    public function schedule(array $data): Surgery
    {
        $start = Carbon::parse($data['scheduled_start'], 'UTC');
        $end = Carbon::parse($data['scheduled_end'], 'UTC');
        abort_if($end->lessThanOrEqualTo($start), 422, 'Scheduled end time must be after start time.');

        return DB::transaction(function () use ($data, $start, $end) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('ot:' || ?))", [$data['operation_theatre_id']]);
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('surgeon:' || ?))", [$data['lead_surgeon_id']]);

            $theatre = OperationTheatre::findOrFail($data['operation_theatre_id']);
            abort_if(! $theatre->is_active, 409, 'Operation theatre is inactive.');

            $roomOverlap = Surgery::where('operation_theatre_id', $theatre->id)
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->where('scheduled_start', '<', $end)
                ->where('scheduled_end', '>', $start)
                ->exists();
            abort_if($roomOverlap, 409, "Operation theatre {$theatre->code} already has an overlapping surgery scheduled.");

            $surgeonOverlap = Surgery::where('lead_surgeon_id', $data['lead_surgeon_id'])
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->where('scheduled_start', '<', $end)
                ->where('scheduled_end', '>', $start)
                ->exists();
            abort_if($surgeonOverlap, 409, 'Lead surgeon already has an overlapping surgical case.');

            $number = $this->sequences->nextCode('surgery', $data['branch_id'], 'OT-', 6);

            $surgery = Surgery::create([
                'branch_id' => $data['branch_id'],
                'operation_theatre_id' => $theatre->id,
                'patient_id' => $data['patient_id'],
                'admission_id' => $data['admission_id'] ?? null,
                'lead_surgeon_id' => $data['lead_surgeon_id'],
                'anesthetist_id' => $data['anesthetist_id'] ?? null,
                'surgery_number' => $number,
                'procedure_name' => $data['procedure_name'],
                'pre_op_diagnosis' => $data['pre_op_diagnosis'],
                'anesthesia_type' => $data['anesthesia_type'] ?? 'general',
                'priority' => $data['priority'] ?? 'elective',
                'status' => 'scheduled',
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'who_checklist' => [
                    'sign_in_completed' => false,
                    'patient_identity_confirmed' => false,
                    'site_marked' => false,
                    'anesthesia_safety_check' => false,
                    'time_out_completed' => false,
                    'team_introduction_done' => false,
                    'antibiotic_prophylaxis_given' => false,
                    'sign_out_completed' => false,
                    'instrument_sponge_count_correct' => false,
                ],
            ]);

            $this->audit->record('ot.surgery_scheduled', 'surgery', $surgery->id, [
                'surgery_number' => $number,
                'theatre' => $theatre->code,
            ]);

            return $surgery->load(['operationTheatre', 'patient', 'leadSurgeon', 'anesthetist']);
        });
    }

    public function updateChecklist(Surgery $surgery, array $flags): Surgery
    {
        $current = $surgery->who_checklist ?? [];
        $merged = array_merge($current, $flags);

        $nextStatus = $surgery->status;
        if ($nextStatus === 'scheduled' && ! empty($merged['sign_in_completed'])) {
            $nextStatus = 'pre_op_ready';
        }

        $surgery->forceFill([
            'who_checklist' => $merged,
            'status' => $nextStatus,
        ])->save();

        $this->audit->record('ot.who_checklist_updated', 'surgery', $surgery->id, ['status' => $nextStatus]);

        return $surgery->fresh(['operationTheatre', 'patient', 'leadSurgeon', 'anesthetist']);
    }

    public function transitionStatus(Surgery $surgery, string $nextStatus, array $payload = []): Surgery
    {
        $checklist = $surgery->who_checklist ?? [];
        $now = now('UTC');

        return DB::transaction(function () use ($surgery, $nextStatus, $payload, $checklist, $now) {
            if ($nextStatus === 'in_progress') {
                $preOpOk = ! empty($checklist['sign_in_completed']) && ! empty($checklist['time_out_completed']);
                $hasEmergencyOverride = $surgery->priority === 'emergency' && ! empty($payload['emergency_override_reason']);
                abort_if(
                    ! $preOpOk && ! $hasEmergencyOverride,
                    422,
                    'WHO Sign-In and Time-Out must be completed before starting surgery (or provide an emergency override reason for emergency cases).'
                );

                $surgery->forceFill([
                    'status' => 'in_progress',
                    'actual_start' => $surgery->actual_start ?? $now,
                    'emergency_override_reason' => $payload['emergency_override_reason'] ?? $surgery->emergency_override_reason,
                ])->save();

                $surgery->operationTheatre()->update(['status' => 'in_surgery']);
            } elseif ($nextStatus === 'recovery') {
                $surgery->forceFill(['status' => 'recovery'])->save();
                $surgery->operationTheatre()->update(['status' => 'cleaning']);
            } elseif ($nextStatus === 'completed') {
                abort_if(empty($checklist['sign_out_completed']), 422, 'WHO Sign-Out checklist must be completed before closing surgery.');
                $notes = $payload['operative_notes'] ?? $surgery->operative_notes;
                abort_if(empty(trim((string) $notes)), 422, 'Operative notes are required before completing surgery.');

                $surgery->forceFill([
                    'status' => 'completed',
                    'actual_end' => $now,
                    'operative_notes' => $notes,
                    'post_op_diagnosis' => $payload['post_op_diagnosis'] ?? $surgery->post_op_diagnosis,
                ])->save();

                $surgery->operationTheatre()->update(['status' => 'cleaning']);
            } elseif ($nextStatus === 'cancelled') {
                abort_if($surgery->status === 'completed', 409, 'Completed surgeries cannot be cancelled.');
                abort_if(empty(trim((string) ($payload['cancellation_reason'] ?? ''))), 422, 'Cancellation reason is required.');

                $wasActive = $surgery->status === 'in_progress';
                $surgery->forceFill([
                    'status' => 'cancelled',
                    'cancellation_reason' => $payload['cancellation_reason'],
                ])->save();

                if ($wasActive) {
                    $surgery->operationTheatre()->update(['status' => 'available']);
                }
            } else {
                $surgery->forceFill(['status' => $nextStatus])->save();
            }

            $this->audit->record("ot.surgery_{$nextStatus}", 'surgery', $surgery->id);

            return $surgery->fresh(['operationTheatre', 'patient', 'leadSurgeon', 'anesthetist']);
        });
    }
}
