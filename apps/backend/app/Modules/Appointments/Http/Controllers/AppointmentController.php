<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentWaitlist;
use App\Modules\Appointments\Services\AppointmentBookingService;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Reception\Services\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('appointments.view');
        $q = Appointment::with([
            'patient:id,patient_code,first_name,last_name,phone',
            'doctor:id,doctor_code,full_name',
            'branch:id,code,name',
            'department:id,code,name',
        ])->orderBy('scheduled_start');

        if ($date = $request->input('date')) {
            $q->whereDate('scheduled_start', $date);
        }
        if ($doctorId = $request->input('doctor_id')) {
            $q->where('doctor_id', $doctorId);
        }
        if ($branchId = $request->input('branch_id')) {
            $q->where('branch_id', $branchId);
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($patientId = $request->input('patient_id')) {
            $q->where('patient_id', $patientId);
        }

        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (Appointment $a) => $this->present($a)));
    }

    public function store(Request $request, AppointmentBookingService $booking): JsonResponse
    {
        Gate::authorize('appointments.create');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'doctor_id' => ['required', 'uuid'],
            'appointment_type' => ['sometimes', Rule::in(['consultation', 'follow_up', 'procedure', 'walk_in', 'telemedicine'])],
            'scheduled_start' => ['required', 'date'],
            'duration_minutes' => ['sometimes', 'integer', 'between:5,180'],
            'reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'booking_source' => ['sometimes', Rule::in(['desk', 'portal', 'phone', 'referral'])],
            'is_walk_in' => ['sometimes', 'boolean'],
        ]);

        $appointment = $booking->book($data);

        return response()->json([
            'data' => $this->present($appointment->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,doctor_code,full_name', 'branch:id,code,name', 'department:id,code,name'])),
        ], 201);
    }

    public function update(Request $request, Appointment $appointment, AppointmentBookingService $booking): JsonResponse
    {
        Gate::authorize('appointments.manage');
        $data = $request->validate([
            'scheduled_start' => ['required', 'date'],
            'duration_minutes' => ['sometimes', 'integer', 'between:5,180'],
        ]);

        $updated = $booking->reschedule($appointment, $data['scheduled_start'], $data['duration_minutes'] ?? null);

        return response()->json([
            'data' => $this->present($updated->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,doctor_code,full_name', 'branch:id,code,name', 'department:id,code,name'])),
        ]);
    }

    public function confirm(Appointment $appointment, AuditService $audit): JsonResponse
    {
        Gate::authorize('appointments.manage');
        abort_unless(in_array($appointment->status, ['scheduled'], true), 409, 'Only scheduled appointments can be confirmed.');
        $appointment->forceFill(['status' => 'confirmed', 'confirmed_at' => now('UTC')])->save();
        $audit->record('appointments.confirmed', 'appointment', $appointment->id);

        return response()->json(['data' => $this->present($appointment->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,doctor_code,full_name', 'branch:id,code,name']))]);
    }

    public function cancel(Request $request, Appointment $appointment, AuditService $audit): JsonResponse
    {
        Gate::authorize('appointments.manage');
        abort_if(in_array($appointment->status, ['completed', 'cancelled'], true), 409, 'Appointment cannot be cancelled.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $appointment->forceFill(['status' => 'cancelled', 'cancellation_reason' => $data['reason']])->save();
        $audit->record('appointments.cancelled', 'appointment', $appointment->id, ['reason' => $data['reason']]);

        return response()->json(['data' => $this->present($appointment->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,doctor_code,full_name', 'branch:id,code,name']))]);
    }

    public function checkIn(Request $request, Appointment $appointment, QueueService $queue): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        abort_unless(in_array($appointment->status, ['scheduled', 'confirmed'], true), 409, 'Appointment is not eligible for check-in.');
        $data = $request->validate([
            'priority' => ['sometimes', Rule::in(['normal', 'priority', 'urgent'])],
            'counter_or_room' => ['nullable', 'string', 'max:60'],
        ]);

        $entry = $queue->checkIn([
            'branch_id' => $appointment->branch_id,
            'department_id' => $appointment->department_id,
            'doctor_id' => $appointment->doctor_id,
            'patient_id' => $appointment->patient_id,
            'appointment_id' => $appointment->id,
            'priority' => $data['priority'] ?? 'normal',
            'counter_or_room' => $data['counter_or_room'] ?? null,
        ]);

        return response()->json(['data' => $entry], 201);
    }

    public function waitlists(Request $request): JsonResponse
    {
        Gate::authorize('appointments.view');
        $rows = AppointmentWaitlist::with(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name'])
            ->where('status', 'waiting')
            ->orderBy('preferred_date')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeWaitlist(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('appointments.create');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'doctor_id' => ['nullable', 'uuid'],
            'preferred_date' => ['required', 'date_format:Y-m-d'],
            'priority' => ['sometimes', Rule::in(['normal', 'priority', 'urgent'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $item = AppointmentWaitlist::create($data);
        $audit->record('appointments.waitlist_added', 'appointment_waitlist', $item->id);

        return response()->json(['data' => $item], 201);
    }

    private function present(Appointment $a): array
    {
        return [
            'id' => $a->id,
            'appointment_number' => $a->appointment_number,
            'branch_id' => $a->branch_id,
            'branch_name' => $a->relationLoaded('branch') ? $a->branch?->name : null,
            'department_id' => $a->department_id,
            'department_name' => $a->relationLoaded('department') ? $a->department?->name : null,
            'patient_id' => $a->patient_id,
            'patient_code' => $a->relationLoaded('patient') ? $a->patient?->patient_code : null,
            'patient_name' => $a->relationLoaded('patient') ? $a->patient?->full_name : null,
            'patient_phone' => $a->relationLoaded('patient') ? $a->patient?->phone : null,
            'doctor_id' => $a->doctor_id,
            'doctor_name' => $a->relationLoaded('doctor') ? $a->doctor?->full_name : null,
            'appointment_type' => $a->appointment_type,
            'status' => $a->status,
            'scheduled_start' => $a->scheduled_start?->toIso8601String(),
            'scheduled_end' => $a->scheduled_end?->toIso8601String(),
            'duration_minutes' => $a->duration_minutes,
            'reason' => $a->reason,
            'booking_source' => $a->booking_source,
            'is_walk_in' => $a->is_walk_in,
        ];
    }
}
