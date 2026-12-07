<?php

namespace App\Modules\Doctors\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Services\AppointmentBookingService;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DoctorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('doctors.profiles.view');
        $q = Doctor::with(['branch:id,code,name', 'department:id,code,name', 'specialty:id,code,name'])
            ->orderBy('full_name');
        if ($branchId = $request->input('branch_id')) {
            $q->where('primary_branch_id', $branchId);
        }
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('full_name', 'ilike', "%{$s}%")->orWhere('doctor_code', 'ilike', "%{$s}%"));
        }

        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (Doctor $d) => $this->present($d)));
    }

    public function store(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('doctors.profiles.manage');
        $data = $request->validate([
            'primary_branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'specialty_id' => ['nullable', 'uuid'],
            'user_id' => ['nullable', 'uuid'],
            'title' => ['sometimes', 'string', 'max:20'],
            'full_name' => ['required', 'string', 'max:160'],
            'license_number' => ['required', 'string', 'max:80'],
            'license_authority' => ['nullable', 'string', 'max:120'],
            'credential_status' => ['sometimes', Rule::in(['pending', 'verified', 'expired', 'suspended'])],
            'qualifications' => ['sometimes', 'array'],
            'consultation_fee' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'follow_up_fee' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3'],
            'default_slot_minutes' => ['sometimes', 'integer', 'between:5,180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        Branch::findOrFail($data['primary_branch_id']);
        $code = $sequences->nextCode('doctor', $data['primary_branch_id'], 'DR-', 4);

        $doctor = Doctor::create(array_merge($data, [
            'doctor_code' => $code,
            'follow_up_fee' => $data['follow_up_fee'] ?? '0.00',
        ]));

        $audit->record('doctors.created', 'doctor', $doctor->id, ['doctor_code' => $code]);

        return response()->json(['data' => $this->present($doctor->load(['branch:id,code,name', 'department:id,code,name', 'specialty:id,code,name']))], 201);
    }

    public function update(Request $request, Doctor $doctor, AuditService $audit): JsonResponse
    {
        Gate::authorize('doctors.profiles.manage');
        $data = $request->validate([
            'department_id' => ['nullable', 'uuid'],
            'specialty_id' => ['nullable', 'uuid'],
            'full_name' => ['sometimes', 'string', 'max:160'],
            'license_number' => ['sometimes', 'string', 'max:80'],
            'credential_status' => ['sometimes', Rule::in(['pending', 'verified', 'expired', 'suspended'])],
            'consultation_fee' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'follow_up_fee' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'default_slot_minutes' => ['sometimes', 'integer', 'between:5,180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $doctor->fill($data)->save();
        $audit->record('doctors.updated', 'doctor', $doctor->id);

        return response()->json(['data' => $this->present($doctor->load(['branch:id,code,name', 'department:id,code,name', 'specialty:id,code,name']))]);
    }

    public function schedules(Doctor $doctor): JsonResponse
    {
        Gate::authorize('doctors.profiles.view');
        $schedules = DoctorSchedule::where('doctor_id', $doctor->id)->orderBy('day_of_week')->get();
        $leaves = DoctorLeave::where('doctor_id', $doctor->id)->orderByDesc('starts_at')->limit(20)->get();

        return response()->json(['data' => ['schedules' => $schedules, 'leaves' => $leaves]]);
    }

    public function upsertSchedules(Request $request, Doctor $doctor, AuditService $audit): JsonResponse
    {
        Gate::authorize('doctors.schedules.manage');
        $data = $request->validate([
            'schedules' => ['required', 'array', 'min:1'],
            'schedules.*.branch_id' => ['required', 'uuid'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'schedules.*.start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'schedules.*.end_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'schedules.*.slot_duration_minutes' => ['required', 'integer', 'between:5,180'],
            'schedules.*.is_active' => ['sometimes', 'boolean'],
        ]);

        $saved = DB::transaction(function () use ($doctor, $data) {
            DoctorSchedule::where('doctor_id', $doctor->id)->delete();
            $rows = [];
            foreach ($data['schedules'] as $s) {
                $rows[] = DoctorSchedule::create([
                    'doctor_id' => $doctor->id,
                    'branch_id' => $s['branch_id'],
                    'day_of_week' => $s['day_of_week'],
                    'start_time' => $s['start_time'],
                    'end_time' => $s['end_time'],
                    'slot_duration_minutes' => $s['slot_duration_minutes'],
                    'is_active' => $s['is_active'] ?? true,
                ]);
            }

            return $rows;
        });

        $audit->record('doctors.schedules_updated', 'doctor', $doctor->id);

        return response()->json(['data' => $saved]);
    }

    public function storeLeave(Request $request, Doctor $doctor, AuditService $audit): JsonResponse
    {
        Gate::authorize('doctors.schedules.manage');
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $leave = DoctorLeave::create(array_merge($data, ['doctor_id' => $doctor->id, 'status' => 'approved']));
        $audit->record('doctors.leave_recorded', 'doctor_leave', $leave->id);

        return response()->json(['data' => $leave], 201);
    }

    public function availability(Request $request, Doctor $doctor, AppointmentBookingService $booking): JsonResponse
    {
        Gate::authorize('appointments.view');
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $booking->availability($doctor, $data['date'])]);
    }

    private function present(Doctor $d): array
    {
        return [
            'id' => $d->id,
            'doctor_code' => $d->doctor_code,
            'title' => $d->title,
            'full_name' => $d->full_name,
            'primary_branch_id' => $d->primary_branch_id,
            'branch_name' => $d->branch?->name,
            'department_id' => $d->department_id,
            'department_name' => $d->department?->name,
            'specialty_id' => $d->specialty_id,
            'specialty_name' => $d->specialty?->name,
            'license_number' => $d->license_number,
            'license_authority' => $d->license_authority,
            'credential_status' => $d->credential_status,
            'qualifications' => $d->qualifications ?? [],
            'consultation_fee' => number_format((float) $d->consultation_fee, 2, '.', ''),
            'follow_up_fee' => number_format((float) $d->follow_up_fee, 2, '.', ''),
            'currency' => $d->currency,
            'default_slot_minutes' => $d->default_slot_minutes,
            'is_active' => $d->is_active,
        ];
    }
}
