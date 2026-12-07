<?php

namespace App\Modules\Reception\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Patients\Models\Patient;
use App\Modules\Reception\Models\QueueEntry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class QueueService
{
    public function __construct(private TenantContext $ctx, private AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function checkIn(array $data): QueueEntry
    {
        $tenantId = $this->ctx->tenantId();
        $branch = Branch::findOrFail($data['branch_id']);
        $patient = Patient::findOrFail($data['patient_id']);
        abort_if($patient->status === 'merged', 422, 'Cannot check in a merged patient record.');

        $today = now('UTC')->toDateString();

        return DB::transaction(function () use ($tenantId, $branch, $patient, $data, $today) {
            DB::selectOne(
                "SELECT pg_advisory_xact_lock(hashtext('queue:' || ? || ':' || ? || ':' || ?))",
                [(string) $tenantId, $branch->id, $today]
            );

            $count = QueueEntry::where('branch_id', $branch->id)
                ->whereDate('queue_date', $today)
                ->count();
            $tokenNumber = sprintf('%s-%03d', $branch->code, $count + 1);

            $entry = QueueEntry::create([
                'branch_id' => $branch->id,
                'department_id' => $data['department_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'patient_id' => $patient->id,
                'appointment_id' => $data['appointment_id'] ?? null,
                'queue_date' => $today,
                'token_number' => $tokenNumber,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'waiting',
                'checked_in_at' => now('UTC'),
                'counter_or_room' => $data['counter_or_room'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['appointment_id'])) {
                Appointment::where('id', $data['appointment_id'])->update([
                    'status' => 'checked_in',
                    'checked_in_at' => now('UTC'),
                ]);
            }

            $this->audit->record('reception.checked_in', 'queue_entry', $entry->id, [
                'token_number' => $tokenNumber,
                'priority' => $entry->priority,
            ]);

            return $entry;
        });
    }
}
