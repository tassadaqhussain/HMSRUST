<?php

namespace App\Modules\Emergency\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Emergency\Models\EmergencyVisit;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Inpatient\Services\AdtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EmergencyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('emergency.visits.view');
        $status = $request->query('status');

        $visits = EmergencyVisit::with(['patient:id,patient_code,mrn,first_name,last_name,sex,date_of_birth', 'attendingDoctor:id,full_name', 'branch:id,code,name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('acuity_level')
            ->orderByDesc('arrived_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $visits->getCollection()->map(fn (EmergencyVisit $v) => [
                'id' => $v->id,
                'ed_number' => $v->ed_number,
                'branch_id' => $v->branch_id,
                'branch_name' => $v->branch?->name,
                'patient_id' => $v->patient_id,
                'patient_code' => $v->patient?->patient_code,
                'patient_name' => trim(($v->patient?->first_name ?? '').' '.($v->patient?->last_name ?? '')),
                'attending_doctor_id' => $v->attending_doctor_id,
                'attending_doctor_name' => $v->attendingDoctor?->full_name,
                'linked_admission_id' => $v->linked_admission_id,
                'arrival_mode' => $v->arrival_mode,
                'acuity_level' => $v->acuity_level,
                'chief_complaint' => $v->chief_complaint,
                'triage_notes' => $v->triage_notes,
                'bay_label' => $v->bay_label,
                'status' => $v->status,
                'triaged_by_name' => $v->triaged_by_name,
                'arrived_at' => $v->arrived_at?->toIso8601String(),
                'triaged_at' => $v->triaged_at?->toIso8601String(),
            ])->values(),
            'current_page' => $visits->currentPage(),
            'per_page' => $visits->perPage(),
            'total' => $visits->total(),
            'last_page' => $visits->lastPage(),
            'meta' => [
                'current_page' => $visits->currentPage(),
                'per_page' => $visits->perPage(),
                'total' => $visits->total(),
                'last_page' => $visits->lastPage(),
            ],
        ]);
    }

    public function store(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('emergency.visits.triage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'attending_doctor_id' => ['nullable', 'uuid'],
            'arrival_mode' => ['required', Rule::in(['walk_in', 'ambulance', 'police', 'referral', 'air_transport'])],
            'acuity_level' => ['required', 'integer', 'min:1', 'max:5'],
            'chief_complaint' => ['required', 'string', 'max:2000'],
            'triage_notes' => ['nullable', 'string'],
            'bay_label' => ['nullable', 'string', 'max:40'],
        ]);

        $now = now('UTC');
        $edNumber = $sequences->nextCode('emergency_visit', $data['branch_id'], 'ED-', 6);

        $visit = EmergencyVisit::create([
            'branch_id' => $data['branch_id'],
            'patient_id' => $data['patient_id'],
            'attending_doctor_id' => $data['attending_doctor_id'] ?? null,
            'ed_number' => $edNumber,
            'arrival_mode' => $data['arrival_mode'],
            'acuity_level' => $data['acuity_level'],
            'chief_complaint' => $data['chief_complaint'],
            'triage_notes' => $data['triage_notes'] ?? null,
            'bay_label' => $data['bay_label'] ?? null,
            'status' => 'triaged',
            'triaged_by_name' => Auth::user()?->name ?? 'Triage Nurse',
            'arrived_at' => $now,
            'triaged_at' => $now,
        ]);

        $audit->record('emergency.triaged', 'emergency_visit', $visit->id, [
            'ed_number' => $edNumber,
            'acuity_level' => $visit->acuity_level,
        ]);

        return response()->json(['data' => $visit], 201);
    }

    public function update(Request $request, EmergencyVisit $emergencyVisit, AuditService $audit): JsonResponse
    {
        Gate::authorize('emergency.visits.disposition');
        $data = $request->validate([
            'attending_doctor_id' => ['nullable', 'uuid'],
            'bay_label' => ['nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['triaged', 'in_treatment', 'observation', 'discharged', 'transferred_out', 'left_without_being_seen', 'deceased'])],
            'disposition_notes' => ['nullable', 'string'],
        ]);

        $terminal = ['discharged', 'transferred_out', 'left_without_being_seen', 'deceased'];
        $emergencyVisit->fill($data);
        if (isset($data['status']) && in_array($data['status'], $terminal, true)) {
            $emergencyVisit->disposition_at = now('UTC');
        }
        $emergencyVisit->save();

        $audit->record('emergency.updated', 'emergency_visit', $emergencyVisit->id, ['status' => $emergencyVisit->status]);

        return response()->json(['data' => $emergencyVisit->fresh()]);
    }

    public function admitToIpd(Request $request, EmergencyVisit $emergencyVisit, AdtService $adt): JsonResponse
    {
        Gate::authorize('emergency.visits.disposition');
        Gate::authorize('ipd.admissions.manage');
        abort_if($emergencyVisit->linked_admission_id !== null, 409, 'Emergency visit is already linked to an inpatient admission.');

        $data = $request->validate([
            'attending_doctor_id' => ['required', 'uuid'],
            'bed_id' => ['nullable', 'uuid'],
            'provisional_diagnosis' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($emergencyVisit, $data, $adt) {
            $admission = $adt->requestAdmission([
                'branch_id' => $emergencyVisit->branch_id,
                'patient_id' => $emergencyVisit->patient_id,
                'attending_doctor_id' => $data['attending_doctor_id'],
                'admission_type' => 'emergency',
                'admission_reason' => "ED {$emergencyVisit->ed_number}: {$emergencyVisit->chief_complaint}",
                'provisional_diagnosis' => $data['provisional_diagnosis'] ?? null,
            ]);

            if (! empty($data['bed_id'])) {
                $admission = $adt->admit($admission, $data['bed_id'], "Emergency admission from {$emergencyVisit->ed_number}");
            }

            $emergencyVisit->forceFill([
                'status' => 'admitted_to_ipd',
                'linked_admission_id' => $admission->id,
                'attending_doctor_id' => $data['attending_doctor_id'],
                'disposition_at' => now('UTC'),
            ])->save();

            return ['emergency_visit' => $emergencyVisit->fresh(), 'admission' => $admission];
        });

        return response()->json(['data' => $result], 201);
    }
}
