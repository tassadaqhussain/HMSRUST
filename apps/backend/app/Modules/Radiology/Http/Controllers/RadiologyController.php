<?php

namespace App\Modules\Radiology\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Radiology\Models\RadiologyOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RadiologyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('radiology.orders.view');
        $status = $request->query('status');

        $rows = RadiologyOrder::with([
            'patient:id,patient_code,mrn,first_name,last_name',
            'orderedByDoctor:id,full_name',
            'branch:id,code,name',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (RadiologyOrder $r) => [
                'id' => $r->id,
                'order_number' => $r->order_number,
                'branch_id' => $r->branch_id,
                'branch_name' => $r->branch?->name,
                'patient_id' => $r->patient_id,
                'patient_code' => $r->patient?->patient_code,
                'patient_name' => trim(($r->patient?->first_name ?? '').' '.($r->patient?->last_name ?? '')),
                'doctor_name' => $r->orderedByDoctor?->full_name,
                'modality' => $r->modality,
                'study_name' => $r->study_name,
                'clinical_indication' => $r->clinical_indication,
                'priority' => $r->priority,
                'status' => $r->status,
                'study_instance_uid' => $r->study_instance_uid,
                'findings' => $r->findings,
                'impression' => $r->impression,
                'reported_by_name' => $r->reported_by_name,
                'verified_by_name' => $r->verified_by_name,
                'verified_at' => $r->verified_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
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

    public function store(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('radiology.orders.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'ordered_by_doctor_id' => ['required', 'uuid'],
            'encounter_id' => ['nullable', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'modality' => ['required', Rule::in(['xray', 'ct', 'mri', 'ultrasound', 'mammography', 'fluoroscopy'])],
            'study_name' => ['required', 'string', 'max:180'],
            'clinical_indication' => ['required', 'string', 'max:1000'],
            'priority' => ['required', Rule::in(['routine', 'urgent', 'stat'])],
        ]);

        $number = $sequences->nextCode('radiology_order', $data['branch_id'], 'RAD-', 6);
        $order = RadiologyOrder::create([
            ...$data,
            'order_number' => $number,
            'status' => 'ordered',
        ]);
        $audit->record('radiology.order_created', 'radiology_order', $order->id, ['order_number' => $number]);

        return response()->json(['data' => $order], 201);
    }

    public function report(Request $request, RadiologyOrder $radiologyOrder, AuditService $audit): JsonResponse
    {
        Gate::authorize('radiology.reports.sign');
        abort_if($radiologyOrder->status === 'verified', 409, 'Verified radiology reports are immutable.');

        $data = $request->validate([
            'findings' => ['required', 'string', 'min:5'],
            'impression' => ['required', 'string', 'min:3'],
            'verify' => ['boolean'],
        ]);

        $verify = (bool) ($data['verify'] ?? true);
        $now = now('UTC');
        $actor = Auth::user()?->name ?? 'Radiologist';

        $radiologyOrder->forceFill([
            'study_instance_uid' => $radiologyOrder->study_instance_uid ?: '1.2.840.10008.'.str_replace('-', '', substr($radiologyOrder->id, 0, 14)),
            'performed_at' => $radiologyOrder->performed_at ?? $now,
            'findings' => $data['findings'],
            'impression' => $data['impression'],
            'reported_by_name' => $actor,
            'status' => $verify ? 'verified' : 'reported',
            'verified_by' => $verify ? Auth::id() : null,
            'verified_by_name' => $verify ? $actor : null,
            'verified_at' => $verify ? $now : null,
        ])->save();

        $audit->record($verify ? 'radiology.report_verified' : 'radiology.report_drafted', 'radiology_order', $radiologyOrder->id);

        return response()->json(['data' => $radiologyOrder->fresh()]);
    }
}
