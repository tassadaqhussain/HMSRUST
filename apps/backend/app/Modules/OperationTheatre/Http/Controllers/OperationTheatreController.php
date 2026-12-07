<?php

namespace App\Modules\OperationTheatre\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\OperationTheatre\Models\OperationTheatre;
use App\Modules\OperationTheatre\Models\Surgery;
use App\Modules\OperationTheatre\Services\OtSchedulingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OperationTheatreController extends Controller
{
    public function theatres(Request $request): JsonResponse
    {
        Gate::authorize('ot.surgeries.view');
        $branchId = $request->query('branch_id');

        return response()->json([
            'data' => OperationTheatre::with(['branch:id,code,name'])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('code')
                ->get(),
        ]);
    }

    public function storeTheatre(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('ot.theatres.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:140'],
            'theatre_type' => ['required', Rule::in(['major', 'minor', 'cardiac', 'orthopedic', 'neuro', 'obstetric', 'emergency'])],
        ]);

        $theatre = OperationTheatre::create($data);
        $audit->record('ot.theatre_created', 'operation_theatre', $theatre->id, ['code' => $theatre->code]);

        return response()->json(['data' => $theatre->load('branch:id,code,name')], 201);
    }

    public function updateTheatre(Request $request, OperationTheatre $operationTheatre, AuditService $audit): JsonResponse
    {
        Gate::authorize('ot.theatres.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['available', 'in_surgery', 'cleaning', 'maintenance'])],
            'is_active' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'max:140'],
        ]);

        $operationTheatre->fill($data)->save();
        $audit->record('ot.theatre_updated', 'operation_theatre', $operationTheatre->id);

        return response()->json(['data' => $operationTheatre->fresh()]);
    }

    public function surgeries(Request $request): JsonResponse
    {
        Gate::authorize('ot.surgeries.view');
        $status = $request->query('status');

        $rows = Surgery::with([
            'operationTheatre:id,code,name,theatre_type,status',
            'patient:id,patient_code,mrn,first_name,last_name',
            'leadSurgeon:id,full_name',
            'anesthetist:id,full_name',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('scheduled_start')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (Surgery $s) => [
                'id' => $s->id,
                'surgery_number' => $s->surgery_number,
                'branch_id' => $s->branch_id,
                'operation_theatre_id' => $s->operation_theatre_id,
                'theatre_code' => $s->operationTheatre?->code,
                'theatre_name' => $s->operationTheatre?->name,
                'patient_id' => $s->patient_id,
                'patient_code' => $s->patient?->patient_code,
                'patient_name' => trim(($s->patient?->first_name ?? '').' '.($s->patient?->last_name ?? '')),
                'admission_id' => $s->admission_id,
                'lead_surgeon_id' => $s->lead_surgeon_id,
                'lead_surgeon_name' => $s->leadSurgeon?->full_name,
                'anesthetist_name' => $s->anesthetist?->full_name,
                'procedure_name' => $s->procedure_name,
                'pre_op_diagnosis' => $s->pre_op_diagnosis,
                'post_op_diagnosis' => $s->post_op_diagnosis,
                'anesthesia_type' => $s->anesthesia_type,
                'priority' => $s->priority,
                'status' => $s->status,
                'scheduled_start' => $s->scheduled_start?->toIso8601String(),
                'scheduled_end' => $s->scheduled_end?->toIso8601String(),
                'actual_start' => $s->actual_start?->toIso8601String(),
                'actual_end' => $s->actual_end?->toIso8601String(),
                'who_checklist' => $s->who_checklist ?? [],
                'operative_notes' => $s->operative_notes,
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

    public function storeSurgery(Request $request, OtSchedulingService $ot): JsonResponse
    {
        Gate::authorize('ot.surgeries.schedule');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'operation_theatre_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'lead_surgeon_id' => ['required', 'uuid'],
            'anesthetist_id' => ['nullable', 'uuid'],
            'procedure_name' => ['required', 'string', 'max:200'],
            'pre_op_diagnosis' => ['required', 'string', 'max:1000'],
            'anesthesia_type' => ['nullable', Rule::in(['general', 'regional', 'spinal', 'epidural', 'local', 'sedation'])],
            'priority' => ['required', Rule::in(['elective', 'urgent', 'emergency'])],
            'scheduled_start' => ['required', 'date'],
            'scheduled_end' => ['required', 'date'],
        ]);

        return response()->json(['data' => $ot->schedule($data)], 201);
    }

    public function updateChecklist(Request $request, Surgery $surgery, OtSchedulingService $ot): JsonResponse
    {
        Gate::authorize('ot.surgeries.perform');
        $data = $request->validate([
            'sign_in_completed' => ['sometimes', 'boolean'],
            'patient_identity_confirmed' => ['sometimes', 'boolean'],
            'site_marked' => ['sometimes', 'boolean'],
            'anesthesia_safety_check' => ['sometimes', 'boolean'],
            'time_out_completed' => ['sometimes', 'boolean'],
            'team_introduction_done' => ['sometimes', 'boolean'],
            'antibiotic_prophylaxis_given' => ['sometimes', 'boolean'],
            'sign_out_completed' => ['sometimes', 'boolean'],
            'instrument_sponge_count_correct' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => $ot->updateChecklist($surgery, $data)]);
    }

    public function updateSurgeryStatus(Request $request, Surgery $surgery, OtSchedulingService $ot): JsonResponse
    {
        Gate::authorize('ot.surgeries.perform');
        $data = $request->validate([
            'status' => ['required', Rule::in(['scheduled', 'pre_op_ready', 'in_progress', 'recovery', 'completed', 'cancelled'])],
            'emergency_override_reason' => ['nullable', 'string', 'max:500'],
            'operative_notes' => ['nullable', 'string'],
            'post_op_diagnosis' => ['nullable', 'string'],
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $ot->transitionStatus($surgery, $data['status'], $data)]);
    }
}
