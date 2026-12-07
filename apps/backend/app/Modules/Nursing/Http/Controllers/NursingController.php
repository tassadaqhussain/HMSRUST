<?php

namespace App\Modules\Nursing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Nursing\Models\MedicationAdministration;
use App\Modules\Nursing\Models\NursingCareEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class NursingController extends Controller
{
    public function marIndex(Admission $admission): JsonResponse
    {
        Gate::authorize('nursing.mar.view');

        return response()->json([
            'data' => MedicationAdministration::where('admission_id', $admission->id)->orderBy('scheduled_for')->get(),
        ]);
    }

    public function marStore(Request $request, Admission $admission, AuditService $audit): JsonResponse
    {
        if (! Gate::allows('nursing.mar.administer') && ! Gate::allows('ipd.notes.manage')) {
            abort(403, 'This action is unauthorized.');
        }

        $data = $request->validate([
            'medication_name' => ['required', 'string', 'max:180'],
            'dose' => ['required', 'string', 'max:80'],
            'route' => ['required', Rule::in(['oral', 'iv', 'im', 'sc', 'inhalation', 'topical', 'other'])],
            'frequency' => ['required', 'string', 'max:80'],
            'scheduled_for' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $entry = MedicationAdministration::create([
            'admission_id' => $admission->id,
            'patient_id' => $admission->patient_id,
            'medication_name' => $data['medication_name'],
            'dose' => $data['dose'],
            'route' => $data['route'],
            'frequency' => $data['frequency'],
            'scheduled_for' => Carbon::parse($data['scheduled_for'], 'UTC'),
            'status' => 'scheduled',
            'notes' => $data['notes'] ?? null,
            'ordered_by_name' => Auth::user()?->name ?? 'Clinician',
        ]);
        $audit->record('nursing.mar_scheduled', 'medication_administration', $entry->id);

        return response()->json(['data' => $entry], 201);
    }

    public function marRecord(Request $request, MedicationAdministration $medicationAdministration, AuditService $audit): JsonResponse
    {
        Gate::authorize('nursing.mar.administer');
        $data = $request->validate([
            'status' => ['required', Rule::in(['administered', 'held', 'refused', 'omitted'])],
            'hold_or_refusal_reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (in_array($data['status'], ['held', 'refused'], true) && empty(trim((string) ($data['hold_or_refusal_reason'] ?? '')))) {
            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Reason is required when holding or refusing a scheduled medication dose.',
                    'details' => ['hold_or_refusal_reason' => ['Reason is required for held or refused doses.']],
                ],
            ], 422);
        }

        $medicationAdministration->forceFill([
            'status' => $data['status'],
            'administered_at' => now('UTC'),
            'administered_by' => Auth::id(),
            'administered_by_name' => Auth::user()?->name ?? 'Nurse',
            'hold_or_refusal_reason' => $data['hold_or_refusal_reason'] ?? null,
            'notes' => $data['notes'] ?? $medicationAdministration->notes,
        ])->save();

        $audit->record("nursing.mar_{$data['status']}", 'medication_administration', $medicationAdministration->id);

        return response()->json(['data' => $medicationAdministration->fresh()]);
    }

    public function careIndex(Admission $admission): JsonResponse
    {
        Gate::authorize('nursing.mar.view');

        return response()->json([
            'data' => NursingCareEntry::where('admission_id', $admission->id)->orderByDesc('recorded_at')->get(),
        ]);
    }

    public function careStore(Request $request, Admission $admission, AuditService $audit): JsonResponse
    {
        Gate::authorize('nursing.care.manage');
        $data = $request->validate([
            'entry_type' => ['required', Rule::in(['care_plan', 'shift_handover', 'intake_output', 'nursing_assessment'])],
            'shift' => ['nullable', Rule::in(['morning', 'evening', 'night'])],
            'intake_ml' => ['nullable', 'integer', 'min:0', 'max:20000'],
            'output_ml' => ['nullable', 'integer', 'min:0', 'max:20000'],
            'fluid_type' => ['nullable', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string'],
            'incoming_nurse_name' => ['nullable', 'string', 'max:150'],
        ]);

        $entry = NursingCareEntry::create([
            'admission_id' => $admission->id,
            'patient_id' => $admission->patient_id,
            'entry_type' => $data['entry_type'],
            'shift' => $data['shift'] ?? null,
            'intake_ml' => $data['intake_ml'] ?? null,
            'output_ml' => $data['output_ml'] ?? null,
            'fluid_type' => $data['fluid_type'] ?? null,
            'summary' => $data['summary'],
            'details' => $data['details'] ?? null,
            'outgoing_nurse_name' => $data['entry_type'] === 'shift_handover' ? (Auth::user()?->name ?? 'Outgoing Nurse') : null,
            'incoming_nurse_name' => $data['incoming_nurse_name'] ?? null,
            'recorded_by' => Auth::id(),
            'recorded_by_name' => Auth::user()?->name ?? 'Nurse',
            'recorded_at' => now('UTC'),
        ]);
        $audit->record('nursing.care_recorded', 'nursing_care_entry', $entry->id, ['entry_type' => $entry->entry_type]);

        return response()->json(['data' => $entry], 201);
    }

    public function acknowledgeHandover(NursingCareEntry $nursingCareEntry, AuditService $audit): JsonResponse
    {
        Gate::authorize('nursing.care.manage');

        $nursingCareEntry->forceFill([
            'acknowledged_at' => now('UTC'),
            'acknowledged_by_name' => Auth::user()?->name ?? 'Incoming Nurse',
        ])->save();

        $audit->record('nursing.handover_acknowledged', 'nursing_care_entry', $nursingCareEntry->id);

        return response()->json(['data' => $nursingCareEntry->fresh()]);
    }
}
