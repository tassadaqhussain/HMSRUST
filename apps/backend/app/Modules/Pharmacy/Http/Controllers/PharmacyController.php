<?php

namespace App\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Clinical\Models\PatientAllergy;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Pharmacy\Services\PharmacyDispenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PharmacyController extends Controller
{
    public function medications(Request $request): JsonResponse
    {
        if (! Gate::allows('pharmacy.inventory.view') && ! Gate::allows('prescriptions.view')) {
            abort(403, 'This action is unauthorized.');
        }

        $branchId = $request->query('branch_id');
        $today = now('UTC')->toDateString();

        $meds = Medication::with([
            'batches' => fn ($q) => $q
                ->when($branchId, fn ($bq) => $bq->where('branch_id', $branchId))
                ->where('is_active', true)
                ->orderBy('expiry_date'),
        ])
            ->orderBy('generic_name')
            ->get()
            ->map(function (Medication $m) use ($today) {
                $nonExpiredStock = $m->batches
                    ->filter(fn (MedicationBatch $b) => $b->expiry_date->format('Y-m-d') >= $today)
                    ->sum('quantity_available');

                return [
                    'id' => $m->id,
                    'code' => $m->code,
                    'generic_name' => $m->generic_name,
                    'brand_name' => $m->brand_name,
                    'dosage_form' => $m->dosage_form,
                    'strength' => $m->strength,
                    'unit_price' => number_format((float) $m->unit_price, 2, '.', ''),
                    'currency' => $m->currency,
                    'requires_prescription' => $m->requires_prescription,
                    'is_controlled_substance' => $m->is_controlled_substance,
                    'reorder_level' => $m->reorder_level,
                    'available_stock' => $nonExpiredStock,
                    'low_stock' => $nonExpiredStock <= $m->reorder_level,
                    'batches' => $m->batches->map(fn (MedicationBatch $b) => [
                        'id' => $b->id,
                        'branch_id' => $b->branch_id,
                        'batch_number' => $b->batch_number,
                        'expiry_date' => $b->expiry_date->format('Y-m-d'),
                        'quantity_received' => $b->quantity_received,
                        'quantity_available' => $b->quantity_available,
                        'unit_cost' => number_format((float) $b->unit_cost, 2, '.', ''),
                        'is_expired' => $b->expiry_date->format('Y-m-d') < $today,
                    ])->values(),
                ];
            });

        return response()->json(['data' => $meds->values()]);
    }

    public function storeMedication(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('pharmacy.inventory.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/'],
            'generic_name' => ['required', 'string', 'max:160'],
            'brand_name' => ['nullable', 'string', 'max:160'],
            'dosage_form' => ['required', Rule::in(['tablet', 'capsule', 'syrup', 'injection', 'inhaler', 'ointment', 'drops', 'iv_fluid'])],
            'strength' => ['required', 'string', 'max:60'],
            'unit_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_controlled_substance' => ['boolean'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
        ]);

        $med = Medication::create([
            ...$data,
            'currency' => strtoupper($data['currency'] ?? 'USD'),
        ]);
        $audit->record('pharmacy.medication_created', 'medication', $med->id, ['code' => $med->code]);

        return response()->json(['data' => $med], 201);
    }

    public function receiveBatch(Request $request, Medication $medication, AuditService $audit): JsonResponse
    {
        Gate::authorize('pharmacy.inventory.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'batch_number' => ['required', 'string', 'max:60'],
            'expiry_date' => ['required', 'date_format:Y-m-d'],
            'quantity_received' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $batch = MedicationBatch::create([
            'branch_id' => $data['branch_id'],
            'medication_id' => $medication->id,
            'batch_number' => $data['batch_number'],
            'expiry_date' => $data['expiry_date'],
            'quantity_received' => $data['quantity_received'],
            'quantity_available' => $data['quantity_received'],
            'unit_cost' => $data['unit_cost'],
            'received_at' => now('UTC'),
        ]);
        $audit->record('pharmacy.batch_received', 'medication_batch', $batch->id, [
            'medication_id' => $medication->id,
            'batch_number' => $batch->batch_number,
            'qty' => $batch->quantity_received,
        ]);

        return response()->json(['data' => $batch], 201);
    }

    public function prescriptions(Request $request): JsonResponse
    {
        Gate::authorize('prescriptions.view');
        $status = $request->query('status');

        $rows = Prescription::with([
            'patient:id,patient_code,mrn,first_name,last_name',
            'prescriber:id,full_name',
            'branch:id,code,name',
            'items',
            'dispenses',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (Prescription $rx) => [
                'id' => $rx->id,
                'prescription_number' => $rx->prescription_number,
                'branch_id' => $rx->branch_id,
                'branch_name' => $rx->branch?->name,
                'patient_id' => $rx->patient_id,
                'patient_code' => $rx->patient?->patient_code,
                'patient_name' => trim(($rx->patient?->first_name ?? '').' '.($rx->patient?->last_name ?? '')),
                'prescriber_id' => $rx->prescriber_id,
                'prescriber_name' => $rx->prescriber?->full_name,
                'status' => $rx->status,
                'allergy_acknowledged' => $rx->allergy_acknowledged,
                'clinical_notes' => $rx->clinical_notes,
                'signed_at' => $rx->signed_at?->toIso8601String(),
                'items' => $rx->items,
                'dispenses' => $rx->dispenses,
                'created_at' => $rx->created_at?->toIso8601String(),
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

    public function storePrescription(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('prescriptions.create');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'prescriber_id' => ['required', 'uuid'],
            'encounter_id' => ['nullable', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'allergy_acknowledged' => ['boolean'],
            'clinical_notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medication_id' => ['required', 'uuid'],
            'items.*.dose' => ['required', 'string', 'max:80'],
            'items.*.route' => ['nullable', Rule::in(['oral', 'iv', 'im', 'sc', 'inhalation', 'topical', 'other'])],
            'items.*.frequency' => ['required', 'string', 'max:80'],
            'items.*.duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'items.*.quantity_prescribed' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.instructions' => ['nullable', 'string', 'max:400'],
        ]);

        $hasActiveAllergies = PatientAllergy::where('patient_id', $data['patient_id'])
            ->where('status', 'active')
            ->exists();
        abort_if(
            $hasActiveAllergies && empty($data['allergy_acknowledged']),
            422,
            'Patient has active documented allergies; prescriber must explicitly acknowledge allergy review before saving.'
        );

        $rx = DB::transaction(function () use ($data, $sequences, $audit) {
            $number = $sequences->nextCode('prescription', $data['branch_id'], 'RX-', 6);
            $prescription = Prescription::create([
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'prescriber_id' => $data['prescriber_id'],
                'encounter_id' => $data['encounter_id'] ?? null,
                'admission_id' => $data['admission_id'] ?? null,
                'prescription_number' => $number,
                'status' => 'draft',
                'allergy_acknowledged' => (bool) ($data['allergy_acknowledged'] ?? false),
                'clinical_notes' => $data['clinical_notes'] ?? null,
            ]);

            foreach ($data['items'] as $itemData) {
                $med = Medication::findOrFail($itemData['medication_id']);
                PrescriptionItem::create([
                    'prescription_id' => $prescription->id,
                    'medication_id' => $med->id,
                    'medication_name' => "{$med->generic_name} ({$med->strength})",
                    'dose' => $itemData['dose'],
                    'route' => $itemData['route'] ?? 'oral',
                    'frequency' => $itemData['frequency'],
                    'duration_days' => $itemData['duration_days'],
                    'quantity_prescribed' => $itemData['quantity_prescribed'],
                    'instructions' => $itemData['instructions'] ?? null,
                ]);
            }

            $audit->record('prescriptions.created', 'prescription', $prescription->id, ['prescription_number' => $number]);

            return $prescription->load(['items', 'patient', 'prescriber']);
        });

        return response()->json(['data' => $rx], 201);
    }

    public function signPrescription(Prescription $prescription, AuditService $audit): JsonResponse
    {
        Gate::authorize('prescriptions.sign');
        abort_unless($prescription->status === 'draft', 409, 'Only draft prescriptions can be signed.');

        $prescription->forceFill([
            'status' => 'signed',
            'signed_at' => now('UTC'),
            'signed_by' => Auth::id(),
        ])->save();

        $audit->record('prescriptions.signed', 'prescription', $prescription->id);

        return response()->json(['data' => $prescription->fresh(['items'])]);
    }

    public function dispense(Request $request, Prescription $prescription, PharmacyDispenseService $dispenseService): JsonResponse
    {
        Gate::authorize('pharmacy.dispense');
        $data = $request->validate([
            'prescription_item_id' => ['required', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $dispenses = $dispenseService->dispense(
            $prescription,
            $data['prescription_item_id'],
            (int) $data['quantity'],
            $data['notes'] ?? null
        );

        return response()->json([
            'data' => [
                'prescription' => $prescription->fresh(['items', 'dispenses']),
                'dispenses' => $dispenses,
            ],
        ], 201);
    }
}
