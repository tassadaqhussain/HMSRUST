<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Clinical\Models\PatientProblem;
use App\Modules\Clinical\Models\VitalSign;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Emergency\Models\EmergencyVisit;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\OperationTheatre\Models\Surgery;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAccessLog;
use App\Modules\Patients\Models\PatientConsent;
use App\Modules\Patients\Models\PatientEmergencyContact;
use App\Modules\Patients\Models\PatientInsurance;
use App\Modules\Patients\Services\PatientDuplicateService;
use App\Modules\Patients\Services\PatientMergeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PatientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('patients.records.view');
        $q = Patient::with('homeBranch:id,code,name')
            ->where('status', '!=', 'merged')
            ->orderByDesc('created_at');

        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w
                ->where('patient_code', 'ilike', "%{$s}%")
                ->orWhere('mrn', 'ilike', "%{$s}%")
                ->orWhere('first_name', 'ilike', "%{$s}%")
                ->orWhere('last_name', 'ilike', "%{$s}%")
                ->orWhere('phone', 'ilike', "%{$s}%"));
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (Patient $p) => $this->presentSummary($p)));
    }

    public function store(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('patients.records.create');
        $data = $request->validate([
            'home_branch_id' => ['nullable', 'uuid'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => ['required', Rule::in(['male', 'female', 'intersex', 'unknown'])],
            'gender_identity' => ['nullable', 'string', 'max:60'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'unknown'])],
            'marital_status' => ['nullable', 'string', 'max:32'],
            'phone' => ['required', 'string', 'max:40'],
            'secondary_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'national_id_type' => ['nullable', 'string', 'max:40'],
            'national_id_number' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'array'],
            'preferred_language' => ['sometimes', 'string', 'max:16'],
            'emergency_contact' => ['nullable', 'array'],
            'emergency_contact.name' => ['required_with:emergency_contact', 'string', 'max:150'],
            'emergency_contact.relationship' => ['required_with:emergency_contact', 'string', 'max:60'],
            'emergency_contact.phone' => ['required_with:emergency_contact', 'string', 'max:40'],
            'emergency_contact.is_guardian' => ['sometimes', 'boolean'],
            'insurance' => ['nullable', 'array'],
            'insurance.payer_name' => ['required_with:insurance', 'string', 'max:160'],
            'insurance.policy_number' => ['required_with:insurance', 'string', 'max:80'],
            'insurance.plan_name' => ['nullable', 'string', 'max:120'],
            'treatment_consent_granted' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['home_branch_id'])) {
            Branch::findOrFail($data['home_branch_id']);
        }

        $patient = DB::transaction(function () use ($data, $sequences) {
            $patientCode = $sequences->nextCode('patient', $data['home_branch_id'] ?? null, 'PT-', 6);
            $mrn = $sequences->nextCode('mrn', null, 'MRN-', 7);

            $patient = Patient::create([
                'home_branch_id' => $data['home_branch_id'] ?? null,
                'patient_code' => $patientCode,
                'mrn' => $mrn,
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'date_of_birth' => $data['date_of_birth'],
                'sex' => $data['sex'],
                'gender_identity' => $data['gender_identity'] ?? null,
                'blood_group' => $data['blood_group'] ?? null,
                'marital_status' => $data['marital_status'] ?? null,
                'phone' => $data['phone'],
                'secondary_phone' => $data['secondary_phone'] ?? null,
                'email' => $data['email'] ?? null,
                'national_id_type' => $data['national_id_type'] ?? null,
                'national_id_number' => $data['national_id_number'] ?? null,
                'address' => $data['address'] ?? [],
                'preferred_language' => $data['preferred_language'] ?? 'en',
                'status' => 'active',
            ]);

            if (! empty($data['emergency_contact']['name'])) {
                PatientEmergencyContact::create([
                    'patient_id' => $patient->id,
                    'name' => $data['emergency_contact']['name'],
                    'relationship' => $data['emergency_contact']['relationship'],
                    'phone' => $data['emergency_contact']['phone'],
                    'is_guardian' => (bool) ($data['emergency_contact']['is_guardian'] ?? false),
                    'is_primary' => true,
                ]);
            }

            if (! empty($data['insurance']['payer_name'])) {
                PatientInsurance::create([
                    'patient_id' => $patient->id,
                    'payer_name' => $data['insurance']['payer_name'],
                    'plan_name' => $data['insurance']['plan_name'] ?? null,
                    'policy_number' => $data['insurance']['policy_number'],
                    'is_primary' => true,
                    'is_active' => true,
                ]);
            }

            if (! empty($data['treatment_consent_granted'])) {
                PatientConsent::create([
                    'patient_id' => $patient->id,
                    'consent_type' => 'treatment',
                    'status' => 'granted',
                    'granted_at' => now('UTC'),
                    'recorded_by' => Auth::id(),
                ]);
            }

            return $patient;
        });

        $audit->record('patients.registered', 'patient', $patient->id, ['patient_code' => $patient->patient_code]);

        return response()->json(['data' => $this->presentSummary($patient->load('homeBranch:id,code,name'))], 201);
    }

    public function show(Request $request, Patient $patient): JsonResponse
    {
        Gate::authorize('patients.records.view');
        $patient->load(['homeBranch:id,code,name', 'contacts', 'insurances', 'consents']);

        PatientAccessLog::create([
            'patient_id' => $patient->id,
            'actor_id' => Auth::id(),
            'actor_name' => Auth::user()?->name ?? 'System',
            'action' => 'patient.profile_viewed',
            'context' => 'patient_workspace',
            'ip_address' => $request->ip(),
            'accessed_at' => now('UTC'),
        ]);

        $activeAllergies = Gate::allows('clinical.emr.view')
            ? PatientAllergy::where('patient_id', $patient->id)->where('status', 'active')->orderByDesc('recorded_at')->get()
            : collect();

        return response()->json([
            'data' => array_merge($this->presentSummary($patient), [
                'contacts' => $patient->contacts,
                'insurances' => $patient->insurances,
                'consents' => $patient->consents,
                'active_allergies' => $activeAllergies,
            ]),
        ]);
    }

    public function update(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('patients.records.update');
        abort_if($patient->status === 'merged', 409, 'Merged patient records are read-only.');
        $data = $request->validate([
            'home_branch_id' => ['nullable', 'uuid'],
            'first_name' => ['sometimes', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'date_of_birth' => ['sometimes', 'date_format:Y-m-d'],
            'sex' => ['sometimes', Rule::in(['male', 'female', 'intersex', 'unknown'])],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'unknown'])],
            'phone' => ['sometimes', 'string', 'max:40'],
            'secondary_phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'address' => ['nullable', 'array'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'deceased'])],
        ]);
        $patient->fill($data)->save();
        $audit->record('patients.updated', 'patient', $patient->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $this->presentSummary($patient->load('homeBranch:id,code,name'))]);
    }

    public function checkDuplicates(Request $request, PatientDuplicateService $dups): JsonResponse
    {
        Gate::authorize('patients.records.view');
        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d'],
            'phone' => ['nullable', 'string', 'max:40'],
            'national_id_number' => ['nullable', 'string', 'max:64'],
            'exclude_patient_id' => ['nullable', 'uuid'],
        ]);

        $matches = $dups->findMatches($data, $data['exclude_patient_id'] ?? null)->map(fn ($m) => [
            'score' => $m['score'],
            'reasons' => $m['reasons'],
            'patient' => $this->presentSummary($m['patient']),
        ]);

        return response()->json(['data' => $matches]);
    }

    public function merge(Request $request, PatientMergeService $mergeService): JsonResponse
    {
        Gate::authorize('patients.records.merge');
        $data = $request->validate([
            'source_patient_id' => ['required', 'uuid'],
            'target_patient_id' => ['required', 'uuid', 'different:source_patient_id'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $source = Patient::findOrFail($data['source_patient_id']);
        $target = Patient::findOrFail($data['target_patient_id']);
        $merged = $mergeService->merge($source, $target, $data['reason']);

        return response()->json(['data' => $this->presentSummary($merged)]);
    }

    public function storeContact(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('patients.records.update');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'is_guardian' => ['sometimes', 'boolean'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
        $contact = PatientEmergencyContact::create(array_merge($data, ['patient_id' => $patient->id]));
        $audit->record('patients.contact_added', 'patient', $patient->id);

        return response()->json(['data' => $contact], 201);
    }

    public function deleteContact(Patient $patient, PatientEmergencyContact $contact): JsonResponse
    {
        Gate::authorize('patients.records.update');
        abort_unless($contact->patient_id === $patient->id, 404);
        $contact->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function storeInsurance(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('patients.records.update');
        $data = $request->validate([
            'payer_name' => ['required', 'string', 'max:160'],
            'plan_name' => ['nullable', 'string', 'max:120'],
            'policy_number' => ['required', 'string', 'max:80'],
            'group_number' => ['nullable', 'string', 'max:80'],
            'member_id' => ['nullable', 'string', 'max:80'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
        $ins = PatientInsurance::create(array_merge($data, ['patient_id' => $patient->id, 'is_active' => true]));
        $audit->record('patients.insurance_added', 'patient', $patient->id);

        return response()->json(['data' => $ins], 201);
    }

    public function storeConsent(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('patients.consents.manage');
        $data = $request->validate([
            'consent_type' => ['required', Rule::in(['treatment', 'data_sharing', 'telemedicine', 'research', 'portal_access'])],
            'status' => ['required', Rule::in(['granted', 'revoked'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $consent = PatientConsent::create([
            'patient_id' => $patient->id,
            'consent_type' => $data['consent_type'],
            'status' => $data['status'],
            'granted_at' => now('UTC'),
            'revoked_at' => $data['status'] === 'revoked' ? now('UTC') : null,
            'recorded_by' => Auth::id(),
            'notes' => $data['notes'] ?? null,
        ]);
        $audit->record('patients.consent_recorded', 'patient', $patient->id, ['type' => $data['consent_type'], 'status' => $data['status']]);

        return response()->json(['data' => $consent], 201);
    }

    public function accessLogs(Patient $patient): JsonResponse
    {
        Gate::authorize('patients.access_logs.view');
        $logs = PatientAccessLog::where('patient_id', $patient->id)->orderByDesc('accessed_at')->limit(100)->get();

        return response()->json(['data' => $logs]);
    }

    public function timeline(Patient $patient): JsonResponse
    {
        Gate::authorize('patients.records.view');
        $items = collect();

        foreach (Appointment::with('doctor:id,full_name')->where('patient_id', $patient->id)->orderByDesc('scheduled_start')->limit(20)->get() as $a) {
            $items->push([
                'id' => 'apt-'.$a->id,
                'category' => 'appointment',
                'title' => "Appointment ({$a->appointment_type}) — {$a->status}",
                'summary' => ($a->doctor?->full_name ?? 'Doctor').($a->reason ? " • {$a->reason}" : ''),
                'occurred_at' => $a->scheduled_start?->toIso8601String(),
            ]);
        }

        if (Gate::allows('clinical.emr.view')) {
            foreach (Encounter::with('doctor:id,full_name')->where('patient_id', $patient->id)->orderByDesc('started_at')->limit(20)->get() as $e) {
                $items->push([
                    'id' => 'enc-'.$e->id,
                    'category' => 'encounter',
                    'title' => "OPD Encounter {$e->encounter_number} ({$e->status})",
                    'summary' => ($e->doctor?->full_name ?? 'Clinician').($e->chief_complaint ? " • {$e->chief_complaint}" : ''),
                    'occurred_at' => $e->started_at?->toIso8601String(),
                ]);
            }
            foreach (VitalSign::where('patient_id', $patient->id)->orderByDesc('recorded_at')->limit(15)->get() as $v) {
                $items->push([
                    'id' => 'vit-'.$v->id,
                    'category' => 'vitals',
                    'title' => 'Vital Signs Recorded',
                    'summary' => trim(implode(' • ', array_filter([
                        $v->systolic_bp ? "BP {$v->systolic_bp}/{$v->diastolic_bp}" : null,
                        $v->heart_rate_bpm ? "HR {$v->heart_rate_bpm} bpm" : null,
                        $v->temperature_c ? "Temp {$v->temperature_c}°C" : null,
                        $v->spo2_percent ? "SpO2 {$v->spo2_percent}%" : null,
                    ]))),
                    'occurred_at' => $v->recorded_at?->toIso8601String(),
                ]);
            }
            foreach (PatientProblem::where('patient_id', $patient->id)->orderByDesc('created_at')->limit(15)->get() as $pr) {
                $items->push([
                    'id' => 'prob-'.$pr->id,
                    'category' => 'diagnosis',
                    'title' => ($pr->code ? "[{$pr->code}] " : '').$pr->description,
                    'summary' => "{$pr->diagnosis_type} • {$pr->clinical_status}",
                    'occurred_at' => $pr->created_at?->toIso8601String(),
                ]);
            }
        }

        if (Gate::allows('ipd.admissions.view')) {
            foreach (Admission::with(['attendingDoctor:id,full_name', 'currentWard:id,name', 'currentBed:id,bed_number'])->where('patient_id', $patient->id)->orderByDesc('requested_at')->limit(15)->get() as $adm) {
                $items->push([
                    'id' => 'adm-'.$adm->id,
                    'category' => 'admission',
                    'title' => "Inpatient Admission {$adm->admission_number} ({$adm->status})",
                    'summary' => trim(($adm->attendingDoctor?->full_name ?? 'Attending').($adm->currentWard ? " • {$adm->currentWard->name} Bed {$adm->currentBed?->bed_number}" : '')),
                    'occurred_at' => ($adm->admitted_at ?? $adm->requested_at)?->toIso8601String(),
                ]);
            }
        }

        if (Gate::allows('emergency.visits.view')) {
            foreach (EmergencyVisit::where('patient_id', $patient->id)->orderByDesc('arrived_at')->limit(15)->get() as $ed) {
                $items->push([
                    'id' => 'ed-'.$ed->id,
                    'category' => 'emergency',
                    'title' => "Emergency Visit {$ed->ed_number} (ESI Level {$ed->acuity_level})",
                    'summary' => "{$ed->status} • {$ed->chief_complaint}",
                    'occurred_at' => $ed->arrived_at?->toIso8601String(),
                ]);
            }
        }

        if (Gate::allows('ot.surgeries.view')) {
            foreach (Surgery::with('operationTheatre:id,code,name')->where('patient_id', $patient->id)->orderByDesc('scheduled_start')->limit(15)->get() as $sg) {
                $items->push([
                    'id' => 'surg-'.$sg->id,
                    'category' => 'surgery',
                    'title' => "Surgery {$sg->surgery_number}: {$sg->procedure_name} ({$sg->status})",
                    'summary' => $sg->operationTheatre?->name ?? 'Operation Theatre',
                    'occurred_at' => $sg->scheduled_start?->toIso8601String(),
                ]);
            }
        }

        return response()->json(['data' => $items->sortByDesc('occurred_at')->values()]);
    }

    private function presentSummary(Patient $p): array
    {
        return [
            'id' => $p->id,
            'tenant_id' => $p->tenant_id,
            'home_branch_id' => $p->home_branch_id,
            'home_branch_name' => $p->relationLoaded('homeBranch') ? $p->homeBranch?->name : null,
            'patient_code' => $p->patient_code,
            'mrn' => $p->mrn,
            'first_name' => $p->first_name,
            'middle_name' => $p->middle_name,
            'last_name' => $p->last_name,
            'full_name' => $p->full_name,
            'date_of_birth' => $p->date_of_birth?->format('Y-m-d'),
            'age_years' => $p->date_of_birth ? $p->date_of_birth->age : null,
            'sex' => $p->sex,
            'blood_group' => $p->blood_group,
            'phone' => $p->phone,
            'secondary_phone' => $p->secondary_phone,
            'email' => $p->email,
            'national_id_type' => $p->national_id_type,
            'national_id_number' => $p->national_id_number,
            'address' => $p->address ?? [],
            'preferred_language' => $p->preferred_language,
            'status' => $p->status,
            'is_temporary' => $p->is_temporary,
            'merged_into_patient_id' => $p->merged_into_patient_id,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }
}
