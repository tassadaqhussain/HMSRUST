<?php

namespace App\Modules\Patients\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentWaitlist;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterOrder;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Clinical\Models\PatientMedicalHistory;
use App\Modules\Clinical\Models\PatientProblem;
use App\Modules\Clinical\Models\VitalSign;
use App\Modules\Emergency\Models\EmergencyVisit;
use App\Modules\Icu\Models\IcuObservation;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Inpatient\Models\IpdProgressNote;
use App\Modules\Maternity\Models\MaternityRecord;
use App\Modules\Nursing\Models\MedicationAdministration;
use App\Modules\Nursing\Models\NursingCareEntry;
use App\Modules\OperationTheatre\Models\Surgery;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientConsent;
use App\Modules\Patients\Models\PatientEmergencyContact;
use App\Modules\Patients\Models\PatientInsurance;
use App\Modules\Reception\Models\QueueEntry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PatientMergeService
{
    public function __construct(private AuditService $audit) {}

    public function merge(Patient $source, Patient $target, string $reason): Patient
    {
        abort_if($source->id === $target->id, 422, 'Source and target patient must be different.');
        abort_if($source->status === 'merged', 409, 'Source patient record is already merged.');
        abort_if($target->status === 'merged', 409, 'Cannot merge into a merged patient record.');

        $activeStatuses = ['admitted', 'transferred', 'discharge_requested', 'cleared'];
        $sourceActive = Admission::where('patient_id', $source->id)->whereIn('status', $activeStatuses)->exists();
        $targetActive = Admission::where('patient_id', $target->id)->whereIn('status', $activeStatuses)->exists();
        abort_if($sourceActive && $targetActive, 409, 'Cannot merge two patients who both have active inpatient admissions.');

        DB::transaction(function () use ($source, $target, $reason) {
            foreach ([
                PatientEmergencyContact::class,
                PatientInsurance::class,
                PatientConsent::class,
                Appointment::class,
                AppointmentWaitlist::class,
                QueueEntry::class,
                Encounter::class,
                VitalSign::class,
                PatientAllergy::class,
                PatientProblem::class,
                PatientMedicalHistory::class,
                EncounterOrder::class,
                Admission::class,
                MedicationAdministration::class,
                NursingCareEntry::class,
                EmergencyVisit::class,
                Surgery::class,
                IcuObservation::class,
            ] as $modelClass) {
                $modelClass::where('patient_id', $source->id)->update(['patient_id' => $target->id]);
            }

            MaternityRecord::where('mother_patient_id', $source->id)->update(['mother_patient_id' => $target->id]);

            // Draft notes move via patient_id; signed notes & append-only bed_transfers retain immutable provenance.
            ClinicalNote::where('patient_id', $source->id)
                ->where('status', 'draft')
                ->update(['patient_id' => $target->id]);
            IpdProgressNote::where('patient_id', $source->id)
                ->where('status', 'draft')
                ->update(['patient_id' => $target->id]);

            $source->forceFill([
                'status' => 'merged',
                'merged_into_patient_id' => $target->id,
                'merged_at' => now('UTC'),
                'merged_by' => Auth::id(),
            ])->save();

            $this->audit->record('patients.record_merged', 'patient', $target->id, [
                'source_patient_id' => $source->id,
                'reason' => $reason,
            ]);
        });

        return $target->fresh();
    }
}
