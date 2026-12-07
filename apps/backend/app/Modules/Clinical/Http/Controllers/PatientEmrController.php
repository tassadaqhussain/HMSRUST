<?php

namespace App\Modules\Clinical\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterOrder;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\Clinical\Models\PatientMedicalHistory;
use App\Modules\Clinical\Models\PatientProblem;
use App\Modules\Clinical\Models\VitalSign;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PatientEmrController extends Controller
{
    public function summary(Patient $patient): JsonResponse
    {
        Gate::authorize('clinical.emr.view');

        return response()->json([
            'data' => [
                'allergies' => PatientAllergy::where('patient_id', $patient->id)->orderByDesc('recorded_at')->get(),
                'problems' => PatientProblem::where('patient_id', $patient->id)->orderByDesc('created_at')->get(),
                'histories' => PatientMedicalHistory::where('patient_id', $patient->id)->orderByDesc('created_at')->get(),
                'vitals' => VitalSign::where('patient_id', $patient->id)->orderByDesc('recorded_at')->limit(25)->get(),
                'notes' => ClinicalNote::where('patient_id', $patient->id)->orderByDesc('created_at')->limit(30)->get(),
                'encounters' => Encounter::with('doctor:id,full_name')->where('patient_id', $patient->id)->orderByDesc('started_at')->limit(25)->get(),
                'orders' => EncounterOrder::where('patient_id', $patient->id)->orderByDesc('created_at')->limit(30)->get(),
            ],
        ]);
    }

    public function storeVital(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.emr.manage');
        $data = $request->validate([
            'encounter_id' => ['nullable', 'uuid'],
            'temperature_c' => ['nullable', 'numeric', 'between:30,45'],
            'systolic_bp' => ['nullable', 'integer', 'between:40,300'],
            'diastolic_bp' => ['nullable', 'integer', 'between:20,200'],
            'heart_rate_bpm' => ['nullable', 'integer', 'between:20,260'],
            'respiratory_rate' => ['nullable', 'integer', 'between:4,80'],
            'spo2_percent' => ['nullable', 'numeric', 'between:40,100'],
            'weight_kg' => ['nullable', 'numeric', 'between:0.3,400'],
            'height_cm' => ['nullable', 'numeric', 'between:20,260'],
            'pain_score' => ['nullable', 'integer', 'between:0,10'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $vital = VitalSign::create(array_merge($data, [
            'patient_id' => $patient->id,
            'recorded_by' => Auth::id(),
            'recorded_by_name' => Auth::user()?->name ?? 'Nurse',
            'recorded_at' => now('UTC'),
            'source' => 'manual',
        ]));

        $audit->record('clinical.vitals_recorded', 'vital_sign', $vital->id, ['patient_id' => $patient->id]);

        return response()->json(['data' => $vital], 201);
    }

    public function storeAllergy(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.emr.manage');
        $data = $request->validate([
            'allergen' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['medication', 'food', 'environmental', 'other'])],
            'reaction' => ['nullable', 'string', 'max:255'],
            'severity' => ['required', Rule::in(['mild', 'moderate', 'severe', 'life_threatening'])],
        ]);

        $allergy = PatientAllergy::create(array_merge($data, [
            'patient_id' => $patient->id,
            'status' => 'active',
            'recorded_by' => Auth::id(),
            'recorded_at' => now('UTC'),
        ]));

        $audit->record('clinical.allergy_recorded', 'patient_allergy', $allergy->id, ['patient_id' => $patient->id]);

        return response()->json(['data' => $allergy], 201);
    }

    public function storeProblem(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.emr.manage');
        $data = $request->validate([
            'encounter_id' => ['nullable', 'uuid'],
            'coding_system' => ['nullable', 'string', 'max:32'],
            'code' => ['nullable', 'string', 'max:32'],
            'description' => ['required', 'string', 'max:300'],
            'diagnosis_type' => ['required', Rule::in(['primary', 'secondary', 'chronic', 'working'])],
            'clinical_status' => ['sometimes', Rule::in(['active', 'resolved', 'ruled_out'])],
            'onset_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $problem = PatientProblem::create(array_merge($data, [
            'patient_id' => $patient->id,
            'clinical_status' => $data['clinical_status'] ?? 'active',
            'recorded_by' => Auth::id(),
        ]));

        $audit->record('clinical.problem_recorded', 'patient_problem', $problem->id, ['patient_id' => $patient->id]);

        return response()->json(['data' => $problem], 201);
    }

    public function storeHistory(Request $request, Patient $patient, AuditService $audit): JsonResponse
    {
        Gate::authorize('clinical.emr.manage');
        $data = $request->validate([
            'history_type' => ['required', Rule::in(['medication', 'immunization', 'surgical', 'family', 'social'])],
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:2000'],
            'event_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['active', 'completed', 'historical'])],
        ]);

        $hist = PatientMedicalHistory::create(array_merge($data, [
            'patient_id' => $patient->id,
            'status' => $data['status'] ?? 'historical',
            'recorded_by' => Auth::id(),
        ]));

        $audit->record('clinical.history_recorded', 'patient_medical_history', $hist->id, ['patient_id' => $patient->id]);

        return response()->json(['data' => $hist], 201);
    }
}
