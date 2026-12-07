<?php

namespace App\Modules\Inpatient\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Inpatient\Models\Bed;
use App\Modules\Inpatient\Models\Room;
use App\Modules\Inpatient\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WardBedController extends Controller
{
    public function board(Request $request): JsonResponse
    {
        Gate::authorize('wards.view');
        $branchId = $request->query('branch_id');
        $wardType = $request->query('ward_type');

        $wards = Ward::with([
            'branch:id,code,name',
            'department:id,code,name',
            'rooms' => fn ($q) => $q->with([
                'beds' => fn ($bq) => $bq->with([
                    'currentAdmission' => fn ($aq) => $aq->with([
                        'patient:id,patient_code,mrn,first_name,last_name,sex,date_of_birth',
                        'attendingDoctor:id,full_name',
                    ]),
                ]),
            ]),
        ])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($wardType, fn ($q) => $q->where('ward_type', $wardType))
            ->orderBy('code')
            ->get();

        $allBeds = $wards->flatMap(fn (Ward $w) => $w->rooms->flatMap(fn (Room $r) => $r->beds));
        $totalBeds = $allBeds->count();
        $occupied = $allBeds->where('status', 'occupied')->count();
        $available = $allBeds->where('status', 'available')->count();
        $cleaning = $allBeds->where('status', 'cleaning')->count();

        return response()->json([
            'data' => [
                'metrics' => [
                    'total_wards' => $wards->count(),
                    'total_beds' => $totalBeds,
                    'occupied_beds' => $occupied,
                    'available_beds' => $available,
                    'cleaning_beds' => $cleaning,
                    'occupancy_rate' => $totalBeds > 0 ? round(($occupied / $totalBeds) * 100, 1) : 0,
                ],
                'wards' => $wards->map(fn (Ward $w) => [
                    'id' => $w->id,
                    'tenant_id' => $w->tenant_id,
                    'branch_id' => $w->branch_id,
                    'branch_name' => $w->branch?->name,
                    'department_id' => $w->department_id,
                    'department_name' => $w->department?->name,
                    'code' => $w->code,
                    'name' => $w->name,
                    'ward_type' => $w->ward_type,
                    'floor' => $w->floor,
                    'nursing_station_phone' => $w->nursing_station_phone,
                    'is_active' => $w->is_active,
                    'rooms' => $w->rooms->map(fn (Room $r) => [
                        'id' => $r->id,
                        'ward_id' => $r->ward_id,
                        'room_number' => $r->room_number,
                        'room_type' => $r->room_type,
                        'daily_rate' => number_format((float) $r->daily_rate, 2, '.', ''),
                        'currency' => $r->currency,
                        'gender_restriction' => $r->gender_restriction,
                        'is_active' => $r->is_active,
                        'beds' => $r->beds->map(fn (Bed $b) => [
                            'id' => $b->id,
                            'ward_id' => $b->ward_id,
                            'room_id' => $b->room_id,
                            'bed_number' => $b->bed_number,
                            'bed_type' => $b->bed_type,
                            'status' => $b->status,
                            'has_oxygen' => $b->has_oxygen,
                            'has_monitor' => $b->has_monitor,
                            'current_admission_id' => $b->current_admission_id,
                            'current_admission' => $b->currentAdmission ? [
                                'id' => $b->currentAdmission->id,
                                'admission_number' => $b->currentAdmission->admission_number,
                                'status' => $b->currentAdmission->status,
                                'patient_id' => $b->currentAdmission->patient_id,
                                'patient_code' => $b->currentAdmission->patient?->patient_code,
                                'patient_name' => trim(($b->currentAdmission->patient?->first_name ?? '').' '.($b->currentAdmission->patient?->last_name ?? '')),
                                'attending_doctor_name' => $b->currentAdmission->attendingDoctor?->full_name,
                            ] : null,
                        ])->values(),
                    ])->values(),
                ])->values(),
            ],
        ]);
    }

    public function index(): JsonResponse
    {
        Gate::authorize('wards.view');

        return response()->json([
            'data' => Ward::with(['branch:id,code,name'])->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('wards.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:140'],
            'ward_type' => ['required', Rule::in(['general', 'semi_private', 'private', 'icu', 'nicu', 'maternity', 'emergency', 'isolation'])],
            'floor' => ['nullable', 'string', 'max:40'],
            'nursing_station_phone' => ['nullable', 'string', 'max:40'],
        ]);

        $ward = Ward::create($data);
        $audit->record('wards.created', 'ward', $ward->id, ['code' => $ward->code]);

        return response()->json(['data' => $ward->load('branch:id,code,name')], 201);
    }

    public function storeRoom(Request $request, Ward $ward, AuditService $audit): JsonResponse
    {
        Gate::authorize('wards.manage');
        $data = $request->validate([
            'room_number' => ['required', 'string', 'max:32'],
            'room_type' => ['required', Rule::in(['standard', 'private', 'isolation', 'icu_bay', 'delivery_suite'])],
            'daily_rate' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['nullable', 'string', 'size:3'],
            'gender_restriction' => ['nullable', Rule::in(['any', 'male', 'female'])],
        ]);

        $room = Room::create([
            'ward_id' => $ward->id,
            'room_number' => $data['room_number'],
            'room_type' => $data['room_type'],
            'daily_rate' => $data['daily_rate'],
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'gender_restriction' => $data['gender_restriction'] ?? 'any',
        ]);
        $audit->record('wards.room_created', 'room', $room->id, ['ward_id' => $ward->id, 'room_number' => $room->room_number]);

        return response()->json(['data' => $room], 201);
    }

    public function storeBed(Request $request, Room $room, AuditService $audit): JsonResponse
    {
        Gate::authorize('wards.manage');
        $data = $request->validate([
            'bed_number' => ['required', 'string', 'max:32'],
            'bed_type' => ['required', Rule::in(['standard', 'electric', 'icu_ventilator', 'pediatric', 'bariatric', 'bassinet'])],
            'has_oxygen' => ['boolean'],
            'has_monitor' => ['boolean'],
        ]);

        $bed = Bed::create([
            'ward_id' => $room->ward_id,
            'room_id' => $room->id,
            'bed_number' => $data['bed_number'],
            'bed_type' => $data['bed_type'],
            'status' => 'available',
            'has_oxygen' => $data['has_oxygen'] ?? true,
            'has_monitor' => $data['has_monitor'] ?? false,
        ]);
        $audit->record('wards.bed_created', 'bed', $bed->id, ['room_id' => $room->id, 'bed_number' => $bed->bed_number]);

        return response()->json(['data' => $bed], 201);
    }

    public function updateBedStatus(Request $request, Bed $bed, AuditService $audit): JsonResponse
    {
        Gate::authorize('wards.beds.status');
        abort_if($bed->status === 'occupied', 409, 'Occupied beds must be released through ADT transfer or discharge workflows.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['available', 'reserved', 'cleaning', 'maintenance', 'out_of_service'])],
        ]);

        $bed->forceFill(['status' => $data['status']])->save();
        $audit->record('wards.bed_status_updated', 'bed', $bed->id, ['status' => $data['status']]);

        return response()->json(['data' => $bed->fresh()]);
    }
}
