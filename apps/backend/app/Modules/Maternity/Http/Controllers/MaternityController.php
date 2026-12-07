<?php

namespace App\Modules\Maternity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Maternity\Models\MaternityRecord;
use App\Modules\Maternity\Models\NewbornRecord;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MaternityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('maternity.records.view');
        $status = $request->query('status');

        $rows = MaternityRecord::with([
            'mother:id,patient_code,mrn,first_name,last_name,phone,date_of_birth',
            'obstetrician:id,full_name',
            'branch:id,code,name',
            'newborns.babyPatient:id,patient_code,mrn,first_name,last_name',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (MaternityRecord $m) => [
                'id' => $m->id,
                'maternity_number' => $m->maternity_number,
                'branch_id' => $m->branch_id,
                'branch_name' => $m->branch?->name,
                'mother_patient_id' => $m->mother_patient_id,
                'mother_patient_code' => $m->mother?->patient_code,
                'mother_name' => trim(($m->mother?->first_name ?? '').' '.($m->mother?->last_name ?? '')),
                'obstetrician_id' => $m->obstetrician_id,
                'obstetrician_name' => $m->obstetrician?->full_name,
                'gravida' => $m->gravida,
                'para' => $m->para,
                'lmp_date' => $m->lmp_date?->format('Y-m-d'),
                'edd_date' => $m->edd_date?->format('Y-m-d'),
                'gestational_weeks' => $m->gestational_weeks,
                'risk_level' => $m->risk_level,
                'status' => $m->status,
                'delivery_mode' => $m->delivery_mode,
                'delivery_at' => $m->delivery_at?->toIso8601String(),
                'newborns' => $m->newborns->map(fn (NewbornRecord $n) => [
                    'id' => $n->id,
                    'birth_order' => $n->birth_order,
                    'sex' => $n->sex,
                    'delivered_at' => $n->delivered_at?->toIso8601String(),
                    'birth_weight_grams' => $n->birth_weight_grams,
                    'apgar_1min' => $n->apgar_1min,
                    'apgar_5min' => $n->apgar_5min,
                    'nicu_admission_required' => $n->nicu_admission_required,
                    'baby_patient_id' => $n->baby_patient_id,
                    'baby_patient_code' => $n->babyPatient?->patient_code,
                    'baby_mrn' => $n->babyPatient?->mrn,
                ])->values(),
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
        Gate::authorize('maternity.records.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'mother_patient_id' => ['required', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'obstetrician_id' => ['required', 'uuid'],
            'gravida' => ['required', 'integer', 'min:1', 'max:20'],
            'para' => ['required', 'integer', 'min:0', 'max:20'],
            'lmp_date' => ['nullable', 'date_format:Y-m-d'],
            'edd_date' => ['nullable', 'date_format:Y-m-d'],
            'gestational_weeks' => ['nullable', 'integer', 'min:4', 'max:45'],
            'risk_level' => ['required', Rule::in(['low', 'moderate', 'high'])],
        ]);

        $number = $sequences->nextCode('maternity', $data['branch_id'], 'MAT-', 6);
        $record = MaternityRecord::create([
            ...$data,
            'maternity_number' => $number,
            'status' => 'antenatal',
            'delivery_mode' => 'pending',
        ]);
        $audit->record('maternity.record_created', 'maternity_record', $record->id, ['maternity_number' => $number]);

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, MaternityRecord $maternityRecord, AuditService $audit): JsonResponse
    {
        Gate::authorize('maternity.records.manage');
        $data = $request->validate([
            'gestational_weeks' => ['sometimes', 'integer', 'min:4', 'max:45'],
            'risk_level' => ['sometimes', Rule::in(['low', 'moderate', 'high'])],
            'status' => ['sometimes', Rule::in(['antenatal', 'in_labor', 'delivered', 'postnatal', 'discharged'])],
        ]);

        $maternityRecord->fill($data)->save();
        $audit->record('maternity.record_updated', 'maternity_record', $maternityRecord->id);

        return response()->json(['data' => $maternityRecord->fresh()]);
    }

    public function recordDelivery(
        Request $request,
        MaternityRecord $maternityRecord,
        NumberingSequenceService $sequences,
        AuditService $audit,
    ): JsonResponse {
        Gate::authorize('maternity.records.manage');
        $data = $request->validate([
            'delivery_mode' => ['required', Rule::in(['spontaneous_vaginal', 'assisted_vaginal', 'cesarean_elective', 'cesarean_emergency'])],
            'delivery_at' => ['nullable', 'date'],
            'delivery_notes' => ['nullable', 'string'],
            'sex' => ['required', Rule::in(['male', 'female', 'intersex', 'unknown'])],
            'birth_weight_grams' => ['required', 'integer', 'min:300', 'max:8000'],
            'length_cm' => ['nullable', 'numeric', 'min:20', 'max:70'],
            'head_circumference_cm' => ['nullable', 'numeric', 'min:15', 'max:50'],
            'apgar_1min' => ['required', 'integer', 'min:0', 'max:10'],
            'apgar_5min' => ['required', 'integer', 'min:0', 'max:10'],
            'resuscitation_required' => ['boolean'],
            'nicu_admission_required' => ['boolean'],
            'register_baby_in_mpi' => ['boolean'],
            'baby_first_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);

        $newborn = DB::transaction(function () use ($data, $maternityRecord, $sequences, $audit) {
            $deliveredAt = ! empty($data['delivery_at']) ? Carbon::parse($data['delivery_at'], 'UTC') : now('UTC');
            $mother = Patient::findOrFail($maternityRecord->mother_patient_id);
            $birthOrder = ((int) NewbornRecord::where('maternity_record_id', $maternityRecord->id)->max('birth_order')) + 1;

            $babyPatientId = null;
            if ($data['register_baby_in_mpi'] ?? true) {
                $patientCode = $sequences->nextCode('patient', $maternityRecord->branch_id, 'PT-', 6);
                $mrn = $sequences->nextCode('mrn', null, 'MRN-', 7);
                $baby = Patient::create([
                    'home_branch_id' => $maternityRecord->branch_id,
                    'patient_code' => $patientCode,
                    'mrn' => $mrn,
                    'first_name' => trim((string) ($data['baby_first_name'] ?? '')) ?: "Baby {$birthOrder} of {$mother->first_name}",
                    'last_name' => $mother->last_name,
                    'date_of_birth' => $deliveredAt->format('Y-m-d'),
                    'sex' => $data['sex'],
                    'phone' => $mother->phone,
                    'address' => $mother->address ?? [],
                    'status' => 'active',
                ]);
                $babyPatientId = $baby->id;
            }

            $maternityRecord->forceFill([
                'status' => 'delivered',
                'delivery_mode' => $data['delivery_mode'],
                'delivery_at' => $deliveredAt,
                'delivery_notes' => $data['delivery_notes'] ?? $maternityRecord->delivery_notes,
                'para' => $maternityRecord->para + 1,
            ])->save();

            $nb = NewbornRecord::create([
                'maternity_record_id' => $maternityRecord->id,
                'mother_patient_id' => $maternityRecord->mother_patient_id,
                'baby_patient_id' => $babyPatientId,
                'birth_order' => $birthOrder,
                'sex' => $data['sex'],
                'delivered_at' => $deliveredAt,
                'birth_weight_grams' => $data['birth_weight_grams'],
                'length_cm' => $data['length_cm'] ?? null,
                'head_circumference_cm' => $data['head_circumference_cm'] ?? null,
                'apgar_1min' => $data['apgar_1min'],
                'apgar_5min' => $data['apgar_5min'],
                'resuscitation_required' => $data['resuscitation_required'] ?? false,
                'nicu_admission_required' => $data['nicu_admission_required'] ?? false,
                'notes' => $data['notes'] ?? null,
            ]);

            $audit->record('maternity.delivery_recorded', 'newborn_record', $nb->id, [
                'maternity_record_id' => $maternityRecord->id,
                'baby_patient_id' => $babyPatientId,
            ]);

            return $nb->load('babyPatient:id,patient_code,mrn,first_name,last_name');
        });

        return response()->json(['data' => $newborn], 201);
    }
}
