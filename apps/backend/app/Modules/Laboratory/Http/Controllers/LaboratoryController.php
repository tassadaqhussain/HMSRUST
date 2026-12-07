<?php

namespace App\Modules\Laboratory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabTest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LaboratoryController extends Controller
{
    public function tests(): JsonResponse
    {
        Gate::authorize('lab.orders.view');

        return response()->json([
            'data' => LabTest::orderBy('category')->orderBy('name')->get(),
        ]);
    }

    public function storeTest(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.orders.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['hematology', 'biochemistry', 'microbiology', 'immunology', 'pathology', 'urinalysis'])],
            'specimen_type' => ['required', Rule::in(['blood', 'serum', 'urine', 'swab', 'tissue', 'csf'])],
            'unit' => ['nullable', 'string', 'max:32'],
            'reference_range' => ['nullable', 'string', 'max:120'],
            'price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'turnaround_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $test = LabTest::create($data);
        $audit->record('lab.test_created', 'lab_test', $test->id, ['code' => $test->code]);

        return response()->json(['data' => $test], 201);
    }

    public function orders(Request $request): JsonResponse
    {
        Gate::authorize('lab.orders.view');
        $status = $request->query('status');

        $rows = LabOrder::with([
            'labTest:id,code,name,category,specimen_type,unit,reference_range,price,currency',
            'patient:id,patient_code,mrn,first_name,last_name',
            'orderedByDoctor:id,full_name',
            'branch:id,code,name',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (LabOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'branch_id' => $o->branch_id,
                'branch_name' => $o->branch?->name,
                'patient_id' => $o->patient_id,
                'patient_code' => $o->patient?->patient_code,
                'patient_name' => trim(($o->patient?->first_name ?? '').' '.($o->patient?->last_name ?? '')),
                'doctor_name' => $o->orderedByDoctor?->full_name,
                'lab_test_id' => $o->lab_test_id,
                'test_code' => $o->labTest?->code,
                'test_name' => $o->labTest?->name,
                'specimen_type' => $o->labTest?->specimen_type,
                'priority' => $o->priority,
                'status' => $o->status,
                'specimen_barcode' => $o->specimen_barcode,
                'collected_at' => $o->collected_at?->toIso8601String(),
                'result_value' => $o->result_value,
                'result_unit' => $o->result_unit ?? $o->labTest?->unit,
                'reference_range' => $o->reference_range ?? $o->labTest?->reference_range,
                'abnormal_flag' => $o->abnormal_flag,
                'result_notes' => $o->result_notes,
                'entered_by_name' => $o->entered_by_name,
                'verified_by_name' => $o->verified_by_name,
                'verified_at' => $o->verified_at?->toIso8601String(),
                'critical_acknowledged_at' => $o->critical_acknowledged_at?->toIso8601String(),
                'critical_acknowledged_by_name' => $o->critical_acknowledged_by_name,
                'created_at' => $o->created_at?->toIso8601String(),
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

    public function storeOrder(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.orders.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'ordered_by_doctor_id' => ['required', 'uuid'],
            'encounter_id' => ['nullable', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'lab_test_id' => ['required', 'uuid'],
            'priority' => ['required', Rule::in(['routine', 'urgent', 'stat'])],
        ]);

        $test = LabTest::findOrFail($data['lab_test_id']);
        $number = $sequences->nextCode('lab_order', $data['branch_id'], 'LAB-', 6);

        $order = LabOrder::create([
            ...$data,
            'order_number' => $number,
            'status' => 'ordered',
            'result_unit' => $test->unit,
            'reference_range' => $test->reference_range,
        ]);
        $audit->record('lab.order_created', 'lab_order', $order->id, ['order_number' => $number]);

        return response()->json(['data' => $order->load('labTest')], 201);
    }

    public function collectSample(Request $request, LabOrder $labOrder, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.orders.manage');
        abort_unless($labOrder->status === 'ordered', 409, 'Sample can only be collected for ordered lab tests.');

        $data = $request->validate([
            'specimen_barcode' => ['nullable', 'string', 'max:64'],
        ]);

        $barcode = trim((string) ($data['specimen_barcode'] ?? '')) ?: 'SMP-'.strtoupper(substr($labOrder->id, 0, 8));
        $labOrder->forceFill([
            'status' => 'sample_collected',
            'specimen_barcode' => $barcode,
            'collected_at' => now('UTC'),
            'collected_by_name' => Auth::user()?->name ?? 'Phlebotomist',
        ])->save();

        $audit->record('lab.sample_collected', 'lab_order', $labOrder->id, ['barcode' => $barcode]);

        return response()->json(['data' => $labOrder->fresh()]);
    }

    public function enterResult(Request $request, LabOrder $labOrder, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.results.enter');
        abort_unless(
            in_array($labOrder->status, ['sample_collected', 'in_analysis', 'result_entered'], true),
            409,
            'Sample must be collected before entering laboratory results.'
        );

        $data = $request->validate([
            'result_value' => ['required', 'string', 'max:160'],
            'result_unit' => ['nullable', 'string', 'max:32'],
            'abnormal_flag' => ['required', Rule::in(['normal', 'low', 'high', 'critical'])],
            'result_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $labOrder->forceFill([
            'status' => 'result_entered',
            'result_value' => $data['result_value'],
            'result_unit' => $data['result_unit'] ?? $labOrder->result_unit,
            'abnormal_flag' => $data['abnormal_flag'],
            'result_notes' => $data['result_notes'] ?? null,
            'entered_at' => now('UTC'),
            'entered_by_name' => Auth::user()?->name ?? 'Lab Technician',
        ])->save();

        $audit->record('lab.result_entered', 'lab_order', $labOrder->id, ['abnormal_flag' => $data['abnormal_flag']]);

        return response()->json(['data' => $labOrder->fresh()]);
    }

    public function verifyResult(LabOrder $labOrder, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.results.verify');
        abort_unless($labOrder->status === 'result_entered', 409, 'Only entered lab results can be verified.');

        $labOrder->forceFill([
            'status' => 'verified',
            'verified_at' => now('UTC'),
            'verified_by' => Auth::id(),
            'verified_by_name' => Auth::user()?->name ?? 'Clinician',
        ])->save();

        $audit->record('lab.result_verified', 'lab_order', $labOrder->id, ['abnormal_flag' => $labOrder->abnormal_flag]);

        return response()->json(['data' => $labOrder->fresh()]);
    }

    public function acknowledgeCritical(LabOrder $labOrder, AuditService $audit): JsonResponse
    {
        Gate::authorize('lab.results.verify');
        abort_unless($labOrder->abnormal_flag === 'critical', 422, 'Only critical lab results require critical acknowledgment.');

        $labOrder->forceFill([
            'critical_acknowledged_at' => now('UTC'),
            'critical_acknowledged_by_name' => Auth::user()?->name ?? 'Clinician',
        ])->save();

        $audit->record('lab.critical_acknowledged', 'lab_order', $labOrder->id);

        return response()->json(['data' => $labOrder->fresh()]);
    }
}
