<?php

namespace App\Modules\Inpatient\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Inpatient\Models\Bed;
use App\Modules\Inpatient\Models\BedTransfer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdtService
{
    public const ACTIVE_STATUSES = ['admitted', 'transferred', 'discharge_requested', 'cleared'];

    public function __construct(
        private NumberingSequenceService $sequences,
        private AuditService $audit,
    ) {}

    public function requestAdmission(array $data): Admission
    {
        return DB::transaction(function () use ($data) {
            $number = $this->sequences->nextCode('admission', $data['branch_id'] ?? null, 'ADM-', 6);
            $admission = Admission::create([
                'branch_id' => $data['branch_id'],
                'department_id' => $data['department_id'] ?? null,
                'patient_id' => $data['patient_id'],
                'attending_doctor_id' => $data['attending_doctor_id'],
                'encounter_id' => $data['encounter_id'] ?? null,
                'admission_number' => $number,
                'admission_type' => $data['admission_type'] ?? 'elective',
                'status' => 'requested',
                'admission_reason' => $data['admission_reason'],
                'provisional_diagnosis' => $data['provisional_diagnosis'] ?? null,
                'estimated_los_days' => $data['estimated_los_days'] ?? null,
                'requested_at' => now('UTC'),
            ]);

            $this->audit->record('ipd.admission_requested', 'admission', $admission->id, [
                'admission_number' => $number,
                'patient_id' => $admission->patient_id,
            ]);

            return $admission;
        });
    }

    public function approve(Admission $admission): Admission
    {
        abort_unless($admission->status === 'requested', 409, 'Only requested admissions can be approved.');

        $admission->forceFill([
            'status' => 'approved',
            'approved_at' => now('UTC'),
        ])->save();

        $this->audit->record('ipd.admission_approved', 'admission', $admission->id);

        return $admission->fresh();
    }

    public function admit(Admission $admission, string $bedId, ?string $reason = null): Admission
    {
        abort_unless(in_array($admission->status, ['requested', 'approved'], true), 409, 'Admission cannot be admitted from its current state.');

        return DB::transaction(function () use ($admission, $bedId, $reason) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('bed:' || ?))", [$bedId]);
            $bed = Bed::where('id', $bedId)->lockForUpdate()->firstOrFail();

            abort_if(! $bed->is_active, 409, 'Selected bed is inactive.');
            abort_if($bed->status !== 'available', 409, "Bed {$bed->bed_number} is currently {$bed->status} and unavailable for admission.");

            $alreadyActive = Admission::where('patient_id', $admission->patient_id)
                ->where('id', '!=', $admission->id)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->exists();
            abort_if($alreadyActive, 409, 'Patient already has an active inpatient admission.');

            $now = now('UTC');
            $admission->forceFill([
                'status' => 'admitted',
                'current_ward_id' => $bed->ward_id,
                'current_bed_id' => $bed->id,
                'approved_at' => $admission->approved_at ?? $now,
                'admitted_at' => $now,
            ])->save();

            $bed->forceFill([
                'status' => 'occupied',
                'current_admission_id' => $admission->id,
            ])->save();

            BedTransfer::create([
                'admission_id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'from_bed_id' => null,
                'to_bed_id' => $bed->id,
                'movement_type' => 'admit',
                'reason' => $reason ?: 'Initial inpatient bed allocation',
                'transferred_by' => Auth::id(),
                'transferred_by_name' => Auth::user()?->name ?? 'System',
                'transferred_at' => $now,
            ]);

            $this->audit->record('ipd.patient_admitted', 'admission', $admission->id, [
                'bed_id' => $bed->id,
                'ward_id' => $bed->ward_id,
            ]);

            return $admission->fresh(['currentWard', 'currentBed', 'patient', 'attendingDoctor']);
        });
    }

    public function transfer(Admission $admission, string $toBedId, string $reason): Admission
    {
        abort_unless(in_array($admission->status, ['admitted', 'transferred'], true), 409, 'Patient must be actively admitted to transfer beds.');
        abort_if($admission->current_bed_id === $toBedId, 422, 'Target bed matches the current assigned bed.');

        return DB::transaction(function () use ($admission, $toBedId, $reason) {
            $fromBedId = $admission->current_bed_id;
            $lockOrder = array_values(array_filter([$fromBedId, $toBedId]));
            sort($lockOrder);
            foreach ($lockOrder as $id) {
                DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('bed:' || ?))", [$id]);
            }

            $fromBed = $fromBedId ? Bed::where('id', $fromBedId)->lockForUpdate()->first() : null;
            $toBed = Bed::where('id', $toBedId)->lockForUpdate()->firstOrFail();

            abort_if(! $toBed->is_active, 409, 'Target bed is inactive.');
            abort_if($toBed->status !== 'available', 409, "Target bed {$toBed->bed_number} is currently {$toBed->status}.");

            $now = now('UTC');

            if ($fromBed) {
                $fromBed->forceFill([
                    'status' => 'cleaning',
                    'current_admission_id' => null,
                ])->save();
            }

            $toBed->forceFill([
                'status' => 'occupied',
                'current_admission_id' => $admission->id,
            ])->save();

            $admission->forceFill([
                'status' => 'transferred',
                'current_ward_id' => $toBed->ward_id,
                'current_bed_id' => $toBed->id,
            ])->save();

            BedTransfer::create([
                'admission_id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'from_bed_id' => $fromBed?->id,
                'to_bed_id' => $toBed->id,
                'movement_type' => 'transfer',
                'reason' => $reason,
                'transferred_by' => Auth::id(),
                'transferred_by_name' => Auth::user()?->name ?? 'System',
                'transferred_at' => $now,
            ]);

            $this->audit->record('ipd.bed_transferred', 'admission', $admission->id, [
                'from_bed_id' => $fromBed?->id,
                'to_bed_id' => $toBed->id,
                'reason' => $reason,
            ]);

            return $admission->fresh(['currentWard', 'currentBed']);
        });
    }

    public function requestDischarge(Admission $admission): Admission
    {
        abort_unless(in_array($admission->status, ['admitted', 'transferred'], true), 409, 'Admission is not in active inpatient status.');

        $admission->forceFill([
            'status' => 'discharge_requested',
            'discharge_requested_at' => now('UTC'),
        ])->save();

        $this->audit->record('ipd.discharge_requested', 'admission', $admission->id);

        return $admission->fresh();
    }

    public function clearForDischarge(Admission $admission): Admission
    {
        abort_unless($admission->status === 'discharge_requested', 409, 'Discharge must be requested before clearance.');

        $admission->forceFill([
            'status' => 'cleared',
            'cleared_at' => now('UTC'),
        ])->save();

        $this->audit->record('ipd.discharge_cleared', 'admission', $admission->id);

        return $admission->fresh();
    }

    public function discharge(Admission $admission, array $payload): Admission
    {
        $dischargeType = $payload['discharge_type'] ?? 'normal';
        if ($dischargeType === 'against_medical_advice') {
            abort_unless(in_array($admission->status, self::ACTIVE_STATUSES, true), 409, 'Admission is not active.');
        } else {
            abort_unless($admission->status === 'cleared', 409, 'Admission must pass discharge clearance before final discharge.');
        }

        return DB::transaction(function () use ($admission, $payload, $dischargeType) {
            $now = now('UTC');
            $fromBedId = $admission->current_bed_id;
            if ($fromBedId) {
                DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('bed:' || ?))", [$fromBedId]);
                $bed = Bed::where('id', $fromBedId)->lockForUpdate()->first();
                if ($bed) {
                    $bed->forceFill([
                        'status' => 'cleaning',
                        'current_admission_id' => null,
                    ])->save();
                }

                BedTransfer::create([
                    'admission_id' => $admission->id,
                    'patient_id' => $admission->patient_id,
                    'from_bed_id' => $fromBedId,
                    'to_bed_id' => null,
                    'movement_type' => 'discharge',
                    'reason' => "Discharged ({$dischargeType})",
                    'transferred_by' => Auth::id(),
                    'transferred_by_name' => Auth::user()?->name ?? 'System',
                    'transferred_at' => $now,
                ]);
            }

            $admission->forceFill([
                'status' => $dischargeType === 'against_medical_advice' ? 'against_medical_advice' : 'discharged',
                'discharge_type' => $dischargeType,
                'discharge_summary' => $payload['discharge_summary'] ?? $admission->discharge_summary,
                'discharge_instructions' => $payload['discharge_instructions'] ?? null,
                'discharged_at' => $now,
                'discharged_by' => Auth::id(),
                'current_bed_id' => null,
            ])->save();

            $this->audit->record('ipd.patient_discharged', 'admission', $admission->id, [
                'discharge_type' => $dischargeType,
                'released_bed_id' => $fromBedId,
            ]);

            return $admission->fresh();
        });
    }
}
