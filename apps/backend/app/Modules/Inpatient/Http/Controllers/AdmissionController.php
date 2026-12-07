<?php

namespace App\Modules\Inpatient\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Inpatient\Models\IpdProgressNote;
use App\Modules\Inpatient\Services\AdtService;
use App\Modules\Patients\Models\PatientAccessLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdmissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('ipd.admissions.view');
        $status = $request->query('status');
        $branchId = $request->query('branch_id');

        $rows = Admission::with([
            'patient:id,patient_code,mrn,first_name,last_name,sex,date_of_birth',
            'attendingDoctor:id,full_name',
            'currentWard:id,code,name,ward_type',
            'currentBed:id,bed_number,bed_type',
            'branch:id,code,name',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('requested_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (Admission $a) => [
                'id' => $a->id,
                'admission_number' => $a->admission_number,
                'admission_type' => $a->admission_type,
                'status' => $a->status,
                'branch_id' => $a->branch_id,
                'branch_name' => $a->branch?->name,
                'patient_id' => $a->patient_id,
                'patient_code' => $a->patient?->patient_code,
                'patient_name' => trim(($a->patient?->first_name ?? '').' '.($a->patient?->last_name ?? '')),
                'attending_doctor_id' => $a->attending_doctor_id,
                'attending_doctor_name' => $a->attendingDoctor?->full_name,
                'current_ward_id' => $a->current_ward_id,
                'current_ward_name' => $a->currentWard?->name,
                'current_bed_id' => $a->current_bed_id,
                'current_bed_number' => $a->currentBed?->bed_number,
                'admission_reason' => $a->admission_reason,
                'provisional_diagnosis' => $a->provisional_diagnosis,
                'requested_at' => $a->requested_at?->toIso8601String(),
                'admitted_at' => $a->admitted_at?->toIso8601String(),
                'discharged_at' => $a->discharged_at?->toIso8601String(),
            ])->values(),
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
            'last_page' => $rows->lastPage(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'last_page' => $rows->lastPage(),
            ],
        ]);
    }

    public function store(Request $request, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'attending_doctor_id' => ['required', 'uuid'],
            'encounter_id' => ['nullable', 'uuid'],
            'admission_type' => ['required', Rule::in(['elective', 'emergency', 'maternity', 'transfer_in', 'icu_direct'])],
            'admission_reason' => ['required', 'string', 'max:2000'],
            'provisional_diagnosis' => ['nullable', 'string', 'max:1000'],
            'estimated_los_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'bed_id' => ['nullable', 'uuid'],
        ]);

        $admission = $adt->requestAdmission($data);
        if (! empty($data['bed_id'])) {
            $admission = $adt->admit($admission, $data['bed_id'], 'Direct bed allocation on admission');
        }

        return response()->json(['data' => $admission->load(['patient', 'attendingDoctor', 'currentWard', 'currentBed'])], 201);
    }

    public function show(Request $request, Admission $admission): JsonResponse
    {
        Gate::authorize('ipd.admissions.view');
        $admission->load([
            'patient',
            'attendingDoctor:id,full_name',
            'branch:id,code,name',
            'currentWard:id,code,name,ward_type',
            'currentBed:id,bed_number,bed_type,room_id',
            'transfers.fromBed:id,bed_number',
            'transfers.toBed:id,bed_number',
            'notes',
            'medicationAdministrations',
            'nursingCareEntries',
        ]);

        PatientAccessLog::create([
            'patient_id' => $admission->patient_id,
            'actor_id' => Auth::id(),
            'actor_name' => Auth::user()?->name ?? 'System',
            'action' => 'ipd.admission_viewed',
            'context' => $admission->admission_number,
            'ip_address' => $request->ip(),
            'accessed_at' => now('UTC'),
        ]);

        $allergies = Gate::allows('clinical.emr.view')
            ? PatientAllergy::where('patient_id', $admission->patient_id)->where('status', 'active')->get()
            : collect();

        return response()->json([
            'data' => [
                'id' => $admission->id,
                'admission_number' => $admission->admission_number,
                'admission_type' => $admission->admission_type,
                'status' => $admission->status,
                'branch_id' => $admission->branch_id,
                'branch_name' => $admission->branch?->name,
                'patient_id' => $admission->patient_id,
                'patient_code' => $admission->patient?->patient_code,
                'patient_name' => trim(($admission->patient?->first_name ?? '').' '.($admission->patient?->last_name ?? '')),
                'attending_doctor_id' => $admission->attending_doctor_id,
                'attending_doctor_name' => $admission->attendingDoctor?->full_name,
                'current_ward_id' => $admission->current_ward_id,
                'current_ward_name' => $admission->currentWard?->name,
                'current_bed_id' => $admission->current_bed_id,
                'current_bed_number' => $admission->currentBed?->bed_number,
                'admission_reason' => $admission->admission_reason,
                'provisional_diagnosis' => $admission->provisional_diagnosis,
                'discharge_type' => $admission->discharge_type,
                'discharge_summary' => $admission->discharge_summary,
                'discharge_instructions' => $admission->discharge_instructions,
                'requested_at' => $admission->requested_at?->toIso8601String(),
                'admitted_at' => $admission->admitted_at?->toIso8601String(),
                'discharged_at' => $admission->discharged_at?->toIso8601String(),
                'allergies' => $allergies,
                'transfers' => $admission->transfers->map(fn ($t) => [
                    'id' => $t->id,
                    'movement_type' => $t->movement_type,
                    'from_bed_number' => $t->fromBed?->bed_number,
                    'to_bed_number' => $t->toBed?->bed_number,
                    'reason' => $t->reason,
                    'transferred_by_name' => $t->transferred_by_name,
                    'transferred_at' => $t->transferred_at?->toIso8601String(),
                ])->values(),
                'notes' => $admission->notes,
                'medication_administrations' => $admission->medicationAdministrations,
                'nursing_care_entries' => $admission->nursingCareEntries,
            ],
        ]);
    }

    public function approve(Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');

        return response()->json(['data' => $adt->approve($admission)]);
    }

    public function admit(Request $request, Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');
        $data = $request->validate([
            'bed_id' => ['required', 'uuid'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        return response()->json(['data' => $adt->admit($admission, $data['bed_id'], $data['reason'] ?? null)]);
    }

    public function transfer(Request $request, Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');
        $data = $request->validate([
            'to_bed_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        return response()->json(['data' => $adt->transfer($admission, $data['to_bed_id'], $data['reason'])]);
    }

    public function requestDischarge(Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');

        return response()->json(['data' => $adt->requestDischarge($admission)]);
    }

    public function clearDischarge(Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');

        return response()->json(['data' => $adt->clearForDischarge($admission)]);
    }

    public function discharge(Request $request, Admission $admission, AdtService $adt): JsonResponse
    {
        Gate::authorize('ipd.admissions.manage');
        $data = $request->validate([
            'discharge_type' => ['required', Rule::in(['normal', 'against_medical_advice', 'referred', 'deceased'])],
            'discharge_summary' => ['required', 'string', 'min:5'],
            'discharge_instructions' => ['nullable', 'string'],
        ]);

        return response()->json(['data' => $adt->discharge($admission, $data)]);
    }

    public function storeNote(Request $request, Admission $admission, AuditService $audit): JsonResponse
    {
        Gate::authorize('ipd.notes.manage');
        $data = $request->validate([
            'note_type' => ['nullable', Rule::in(['ward_round', 'progress', 'discharge_summary'])],
            'clinical_findings' => ['required', 'string'],
            'care_plan' => ['nullable', 'string'],
        ]);

        $nextVersion = ((int) IpdProgressNote::where('admission_id', $admission->id)->max('version')) + 1;

        $note = IpdProgressNote::create([
            'admission_id' => $admission->id,
            'patient_id' => $admission->patient_id,
            'note_type' => $data['note_type'] ?? 'ward_round',
            'version' => $nextVersion,
            'clinical_findings' => $data['clinical_findings'],
            'care_plan' => $data['care_plan'] ?? null,
            'status' => 'draft',
            'author_id' => Auth::id(),
            'author_name' => Auth::user()?->name ?? 'Clinician',
        ]);
        $audit->record('ipd.note_created', 'ipd_progress_note', $note->id);

        return response()->json(['data' => $note], 201);
    }

    public function signNote(IpdProgressNote $ipdProgressNote, AuditService $audit): JsonResponse
    {
        Gate::authorize('ipd.notes.sign');
        abort_if($ipdProgressNote->status === 'signed', 409, 'Signed IPD progress notes are immutable.');

        $ipdProgressNote->forceFill([
            'status' => 'signed',
            'signed_at' => now('UTC'),
            'signed_by' => Auth::id(),
        ])->save();

        $audit->record('ipd.note_signed', 'ipd_progress_note', $ipdProgressNote->id);

        return response()->json(['data' => $ipdProgressNote->fresh()]);
    }

    public function amendNote(Request $request, IpdProgressNote $ipdProgressNote, AuditService $audit): JsonResponse
    {
        Gate::authorize('ipd.notes.sign');
        abort_unless($ipdProgressNote->status === 'signed', 409, 'Only signed notes require versioned amendments.');

        $data = $request->validate([
            'amendment_reason' => ['required', 'string', 'min:5'],
            'clinical_findings' => ['nullable', 'string'],
            'care_plan' => ['nullable', 'string'],
        ]);

        $nextVersion = ((int) IpdProgressNote::where('admission_id', $ipdProgressNote->admission_id)->max('version')) + 1;

        $amendment = IpdProgressNote::create([
            'admission_id' => $ipdProgressNote->admission_id,
            'patient_id' => $ipdProgressNote->patient_id,
            'parent_note_id' => $ipdProgressNote->id,
            'note_type' => 'amendment',
            'version' => $nextVersion,
            'clinical_findings' => $data['clinical_findings'] ?? $ipdProgressNote->clinical_findings,
            'care_plan' => $data['care_plan'] ?? $ipdProgressNote->care_plan,
            'amendment_reason' => $data['amendment_reason'],
            'status' => 'signed',
            'author_id' => Auth::id(),
            'author_name' => Auth::user()?->name ?? 'Clinician',
            'signed_at' => now('UTC'),
            'signed_by' => Auth::id(),
        ]);
        $audit->record('ipd.note_amended', 'ipd_progress_note', $amendment->id, ['parent_note_id' => $ipdProgressNote->id]);

        return response()->json(['data' => $amendment], 201);
    }
}
