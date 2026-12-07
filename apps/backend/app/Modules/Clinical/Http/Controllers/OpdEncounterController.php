<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterOrder;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Clinical\Models\PatientProblem;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAccessLog;
use App\Modules\Reception\Models\QueueEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OpdEncounterController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        Gate::authorize('clinical.encounters.view');
        $today = now('UTC')->toDateString();

        $activeEncounters = Encounter::with(['patient:id,patient_code,first_name,last_name', 'doctor:id,full_name'])
            ->where('status', 'in_progress')
            ->orderByDesc('started_at')
            ->limit(20)
            ->get();

        $waitingQueue = QueueEntry::with(['patient:id,patient_code,first_name,last_name', 'doctor:id,full_name'])
            ->whereDate('queue_date', $today)
            ->whereIn('status', ['waiting', 'called', 'in_consultation'])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'priority' THEN 2 ELSE 3 END")
            ->orderBy('checked_in_at')
            ->limit(20)
            ->get();

        $unsignedNotes = ClinicalNote::where('status', 'draft')->count();
        $todayCompleted = Encounter::whereDate('started_at', $today)->whereIn('status', ['completed', 'signed'])->count();

        return response()->json([
            'data' => [
                'metrics' => [
                    'waiting_patients' => $waitingQueue->count(),
                    'in_progress_encounters' => $activeEncounters->count(),
                    'unsigned_notes' => $unsignedNotes,
                    'completed_today' => $todayCompleted,
                ],
                'waiting_queue' => $waitingQueue->map(fn (QueueEntry $q) => [
                    'id' => $q->id,
                    'token_number' => $q->token_number,
                    'priority' => $q->priority,
                    'status' => $q->status,
                    'patient_id' => $q->patient_id,
                    'patient_code' => $q->patient?->patient_code,
                    'patient_name' => $q->patient?->full_name,
                    'doctor_id' => $q->doctor_id,
                    'doctor_name' => $q->doctor?->full_name,
                    'branch_id' => $q->branch_id,
                ]),
                'active_encounters' => $activeEncounters->map(fn (Encounter $e) => $this->presentSummary($e)),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('clinical.encounters.view');
        $q = Encounter::with(['patient:id,patient_code,first_name,last_name', 'doctor:id,full_name', 'branch:id,code,name'])
            ->orderByDesc('started_at');
        if ($patientId = $request->input('patient_id')) {
            $q->where('patient_id', $patientId);
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        return response()->json($q->paginate($request->integer('per_page', 25))->through(fn (Encounter $e) => $this->presentSummary($e)));
    }

    public function store(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.encounters.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'doctor_id' => ['required', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
            'queue_entry_id' => ['nullable', 'uuid'],
            'encounter_type' => ['sometimes', Rule::in(['opd', 'follow_up', 'emergency', 'telemedicine'])],
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
        ]);

        $patient = Patient::findOrFail($data['patient_id']);
        $doctor = Doctor::findOrFail($data['doctor_id']);
        abort_if($patient->status === 'merged', 422, 'Cannot open an encounter on a merged patient record.');

        $enc = DB::transaction(function () use ($data, $patient, $doctor, $sequences) {
            $number = $sequences->nextCode('encounter', $data['branch_id'], 'ENC-', 7);
            $enc = Encounter::create([
                'branch_id' => $data['branch_id'],
                'department_id' => $data['department_id'] ?? $doctor->department_id,
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'appointment_id' => $data['appointment_id'] ?? null,
                'queue_entry_id' => $data['queue_entry_id'] ?? null,
                'encounter_number' => $number,
                'encounter_type' => $data['encounter_type'] ?? 'opd',
                'status' => 'in_progress',
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'started_at' => now('UTC'),
            ]);

            if (! empty($data['appointment_id'])) {
                Appointment::where('id', $data['appointment_id'])->update(['status' => 'in_progress']);
            }
            if (! empty($data['queue_entry_id'])) {
                QueueEntry::where('id', $data['queue_entry_id'])->update([
                    'status' => 'in_consultation',
                    'consultation_started_at' => now('UTC'),
                ]);
            }

            return $enc;
        });

        $audit->record('clinical.encounter_started', 'encounter', $enc->id, ['encounter_number' => $enc->encounter_number]);

        return response()->json(['data' => $this->presentFull($enc)], 201);
    }

    public function show(Request $request, Encounter $encounter): JsonResponse
    {
        Gate::authorize('clinical.encounters.view');

        PatientAccessLog::create([
            'patient_id' => $encounter->patient_id,
            'actor_id' => Auth::id(),
            'actor_name' => Auth::user()?->name ?? 'System',
            'action' => 'clinical.encounter_viewed',
            'context' => $encounter->encounter_number,
            'ip_address' => $request->ip(),
            'accessed_at' => now('UTC'),
        ]);

        return response()->json(['data' => $this->presentFull($encounter)]);
    }

    public function update(Request $request, Encounter $encounter, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.encounters.manage');
        abort_if($encounter->status === 'signed', 409, 'Signed encounters cannot be modified directly.');

        $data = $request->validate([
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
            'history_of_present_illness' => ['nullable', 'string', 'max:4000'],
            'physical_exam' => ['nullable', 'string', 'max:4000'],
            'treatment_plan' => ['nullable', 'string', 'max:4000'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $encounter->fill($data)->save();
        $audit->record('clinical.encounter_updated', 'encounter', $encounter->id);

        return response()->json(['data' => $this->presentFull($encounter)]);
    }

    public function sign(Encounter $encounter, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.notes.sign');
        abort_if($encounter->status === 'signed', 409, 'Encounter is already signed.');

        DB::transaction(function () use ($encounter) {
            $now = now('UTC');
            $encounter->forceFill([
                'status' => 'signed',
                'completed_at' => $encounter->completed_at ?? $now,
                'signed_at' => $now,
                'signed_by' => Auth::id(),
            ])->save();

            if ($encounter->appointment_id) {
                Appointment::where('id', $encounter->appointment_id)->update(['status' => 'completed']);
            }
            if ($encounter->queue_entry_id) {
                QueueEntry::where('id', $encounter->queue_entry_id)->update([
                    'status' => 'completed',
                    'completed_at' => $now,
                ]);
            }
        });

        $audit->record('clinical.encounter_signed', 'encounter', $encounter->id);

        return response()->json(['data' => $this->presentFull($encounter)]);
    }

    public function storeNote(Request $request, Encounter $encounter, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.emr.manage');
        $data = $request->validate([
            'note_type' => ['sometimes', Rule::in(['soap', 'progress', 'referral', 'procedure'])],
            'subjective' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'plan' => ['nullable', 'string', 'max:5000'],
        ]);

        $nextVersion = ((int) ClinicalNote::where('encounter_id', $encounter->id)->max('version')) + 1;
        $note = ClinicalNote::create([
            'patient_id' => $encounter->patient_id,
            'encounter_id' => $encounter->id,
            'note_type' => $data['note_type'] ?? 'soap',
            'version' => $nextVersion,
            'subjective' => $data['subjective'] ?? null,
            'objective' => $data['objective'] ?? null,
            'assessment' => $data['assessment'] ?? null,
            'plan' => $data['plan'] ?? null,
            'status' => 'draft',
            'author_id' => Auth::id(),
            'author_name' => Auth::user()?->name ?? 'Clinician',
        ]);

        $audit->record('clinical.note_drafted', 'clinical_note', $note->id, ['version' => $nextVersion]);

        return response()->json(['data' => $note], 201);
    }

    public function signNote(ClinicalNote $clinicalNote, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.notes.sign');
        abort_if($clinicalNote->status === 'signed', 409, 'Clinical note is already signed.');

        $clinicalNote->forceFill([
            'status' => 'signed',
            'signed_at' => now('UTC'),
            'signed_by' => Auth::id(),
        ])->save();

        $audit->record('clinical.note_signed', 'clinical_note', $clinicalNote->id, ['version' => $clinicalNote->version]);

        return response()->json(['data' => $clinicalNote]);
    }

    public function amendNote(Request $request, ClinicalNote $clinicalNote, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.notes.sign');
        abort_unless($clinicalNote->status === 'signed', 409, 'Only signed clinical notes require amendments; drafts can be updated directly.');

        $data = $request->validate([
            'amendment_reason' => ['required', 'string', 'min:5', 'max:500'],
            'subjective' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'plan' => ['nullable', 'string', 'max:5000'],
        ]);

        $nextVersion = ((int) ClinicalNote::where('encounter_id', $clinicalNote->encounter_id)->max('version')) + 1;
        $amendment = ClinicalNote::create([
            'patient_id' => $clinicalNote->patient_id,
            'encounter_id' => $clinicalNote->encounter_id,
            'parent_note_id' => $clinicalNote->id,
            'note_type' => 'amendment',
            'version' => $nextVersion,
            'subjective' => $data['subjective'] ?? $clinicalNote->subjective,
            'objective' => $data['objective'] ?? $clinicalNote->objective,
            'assessment' => $data['assessment'] ?? $clinicalNote->assessment,
            'plan' => $data['plan'] ?? $clinicalNote->plan,
            'amendment_reason' => $data['amendment_reason'],
            'status' => 'signed',
            'author_id' => Auth::id(),
            'author_name' => Auth::user()?->name ?? 'Clinician',
            'signed_at' => now('UTC'),
            'signed_by' => Auth::id(),
        ]);

        $audit->record('clinical.note_amended', 'clinical_note', $amendment->id, [
            'parent_note_id' => $clinicalNote->id,
            'version' => $nextVersion,
        ]);

        return response()->json(['data' => $amendment], 201);
    }

    public function storeOrder(Request $request, Encounter $encounter, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.encounters.manage');
        $data = $request->validate([
            'order_type' => ['required', Rule::in(['prescription', 'laboratory', 'radiology', 'referral', 'procedure'])],
            'summary' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'priority' => ['sometimes', Rule::in(['routine', 'urgent', 'stat'])],
        ]);

        $order = EncounterOrder::create([
            'patient_id' => $encounter->patient_id,
            'encounter_id' => $encounter->id,
            'order_type' => $data['order_type'],
            'summary' => $data['summary'],
            'instructions' => $data['instructions'] ?? null,
            'priority' => $data['priority'] ?? 'routine',
            'status' => 'ordered',
            'ordered_by' => Auth::id(),
            'ordered_by_name' => Auth::user()?->name ?? 'Clinician',
        ]);

        $audit->record('clinical.order_created', 'encounter_order', $order->id, ['type' => $order->order_type]);

        return response()->json(['data' => $order], 201);
    }

    private function presentSummary(Encounter $e): array
    {
        return [
            'id' => $e->id,
            'encounter_number' => $e->encounter_number,
            'encounter_type' => $e->encounter_type,
            'status' => $e->status,
            'branch_id' => $e->branch_id,
            'branch_name' => $e->relationLoaded('branch') ? $e->branch?->name : null,
            'patient_id' => $e->patient_id,
            'patient_code' => $e->relationLoaded('patient') ? $e->patient?->patient_code : null,
            'patient_name' => $e->relationLoaded('patient') ? $e->patient?->full_name : null,
            'doctor_id' => $e->doctor_id,
            'doctor_name' => $e->relationLoaded('doctor') ? $e->doctor?->full_name : null,
            'chief_complaint' => $e->chief_complaint,
            'started_at' => $e->started_at?->toIso8601String(),
            'signed_at' => $e->signed_at?->toIso8601String(),
        ];
    }

    private function presentFull(Encounter $e): array
    {
        $e->load(['patient', 'doctor:id,full_name', 'branch:id,code,name', 'notes', 'vitals', 'orders']);
        $allergies = PatientAllergy::where('patient_id', $e->patient_id)->where('status', 'active')->get();
        $problems = PatientProblem::where('patient_id', $e->patient_id)->orderByDesc('created_at')->get();

        return array_merge($this->presentSummary($e), [
            'history_of_present_illness' => $e->history_of_present_illness,
            'physical_exam' => $e->physical_exam,
            'treatment_plan' => $e->treatment_plan,
            'follow_up_date' => $e->follow_up_date?->format('Y-m-d'),
            'notes' => $e->notes,
            'vitals' => $e->vitals,
            'orders' => $e->orders,
            'allergies' => $allergies,
            'problems' => $problems,
        ]);
    }
}
