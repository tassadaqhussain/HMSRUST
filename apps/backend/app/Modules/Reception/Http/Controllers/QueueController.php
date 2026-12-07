<?php

namespace App\Modules\Reception\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Reception\Models\QueueEntry;
use App\Modules\Reception\Services\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QueueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('reception.queue.view');
        $date = $request->input('date', now('UTC')->toDateString());

        $q = QueueEntry::with([
            'patient:id,patient_code,first_name,last_name,phone',
            'doctor:id,full_name',
            'department:id,code,name',
            'branch:id,code,name',
        ])
            ->whereDate('queue_date', $date)
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'priority' THEN 2 ELSE 3 END")
            ->orderBy('checked_in_at');

        if ($branchId = $request->input('branch_id')) {
            $q->where('branch_id', $branchId);
        }
        if ($doctorId = $request->input('doctor_id')) {
            $q->where('doctor_id', $doctorId);
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        $rows = $q->get()->map(fn (QueueEntry $e) => $this->present($e));

        return response()->json(['data' => $rows]);
    }

    public function checkIn(Request $request, QueueService $queue): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'doctor_id' => ['nullable', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
            'priority' => ['sometimes', Rule::in(['normal', 'priority', 'urgent'])],
            'counter_or_room' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $entry = $queue->checkIn($data);

        return response()->json([
            'data' => $this->present($entry->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name', 'department:id,code,name', 'branch:id,code,name'])),
        ], 201);
    }

    public function call(Request $request, QueueEntry $queueEntry, AuditService $audit): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        abort_unless(in_array($queueEntry->status, ['waiting', 'transferred'], true), 409, 'Only waiting entries can be called.');
        $room = $request->input('counter_or_room') ?? $queueEntry->counter_or_room ?? 'Room 1';
        $queueEntry->forceFill([
            'status' => 'called',
            'called_at' => now('UTC'),
            'counter_or_room' => $room,
        ])->save();

        $audit->record('reception.token_called', 'queue_entry', $queueEntry->id, ['token' => $queueEntry->token_number]);

        return response()->json(['data' => $this->present($queueEntry->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name', 'department:id,code,name', 'branch:id,code,name']))]);
    }

    public function start(QueueEntry $queueEntry, AuditService $audit): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        abort_unless(in_array($queueEntry->status, ['waiting', 'called', 'transferred'], true), 409, 'Queue entry cannot start consultation.');
        $queueEntry->forceFill([
            'status' => 'in_consultation',
            'consultation_started_at' => now('UTC'),
        ])->save();

        $audit->record('reception.consultation_started', 'queue_entry', $queueEntry->id);

        return response()->json(['data' => $this->present($queueEntry->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name', 'department:id,code,name', 'branch:id,code,name']))]);
    }

    public function transfer(Request $request, QueueEntry $queueEntry, AuditService $audit): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        $data = $request->validate([
            'doctor_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
            'counter_or_room' => ['nullable', 'string', 'max:60'],
        ]);
        $queueEntry->forceFill([
            'doctor_id' => $data['doctor_id'] ?? $queueEntry->doctor_id,
            'department_id' => $data['department_id'] ?? $queueEntry->department_id,
            'counter_or_room' => $data['counter_or_room'] ?? $queueEntry->counter_or_room,
            'status' => 'waiting',
        ])->save();

        $audit->record('reception.token_transferred', 'queue_entry', $queueEntry->id);

        return response()->json(['data' => $this->present($queueEntry->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name', 'department:id,code,name', 'branch:id,code,name']))]);
    }

    public function complete(QueueEntry $queueEntry, AuditService $audit): JsonResponse
    {
        Gate::authorize('reception.queue.manage');
        $queueEntry->forceFill([
            'status' => 'completed',
            'completed_at' => now('UTC'),
        ])->save();
        $audit->record('reception.token_completed', 'queue_entry', $queueEntry->id);

        return response()->json(['data' => $this->present($queueEntry->load(['patient:id,patient_code,first_name,last_name,phone', 'doctor:id,full_name', 'department:id,code,name', 'branch:id,code,name']))]);
    }

    /** Sanitized waiting-room display board (excludes patient names, phone numbers, and clinical details). */
    public function display(Request $request): JsonResponse
    {
        Gate::authorize('reception.queue.view');
        $date = $request->input('date', now('UTC')->toDateString());
        $rows = QueueEntry::with(['doctor:id,full_name', 'department:id,name'])
            ->whereDate('queue_date', $date)
            ->whereIn('status', ['waiting', 'called', 'in_consultation'])
            ->orderByRaw("CASE status WHEN 'called' THEN 1 WHEN 'in_consultation' THEN 2 ELSE 3 END")
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'priority' THEN 2 ELSE 3 END")
            ->orderBy('checked_in_at')
            ->limit(30)
            ->get()
            ->map(fn (QueueEntry $e) => [
                'id' => $e->id,
                'token_number' => $e->token_number,
                'priority' => $e->priority,
                'status' => $e->status,
                'counter_or_room' => $e->counter_or_room,
                'department_name' => $e->department?->name,
                'doctor_name' => $e->doctor?->full_name,
            ]);

        return response()->json(['data' => $rows]);
    }

    private function present(QueueEntry $e): array
    {
        return [
            'id' => $e->id,
            'token_number' => $e->token_number,
            'queue_date' => $e->queue_date?->format('Y-m-d'),
            'branch_id' => $e->branch_id,
            'branch_name' => $e->relationLoaded('branch') ? $e->branch?->name : null,
            'department_id' => $e->department_id,
            'department_name' => $e->relationLoaded('department') ? $e->department?->name : null,
            'doctor_id' => $e->doctor_id,
            'doctor_name' => $e->relationLoaded('doctor') ? $e->doctor?->full_name : null,
            'patient_id' => $e->patient_id,
            'patient_code' => $e->relationLoaded('patient') ? $e->patient?->patient_code : null,
            'patient_name' => $e->relationLoaded('patient') ? $e->patient?->full_name : null,
            'appointment_id' => $e->appointment_id,
            'priority' => $e->priority,
            'status' => $e->status,
            'counter_or_room' => $e->counter_or_room,
            'wait_minutes' => $e->checked_in_at ? (int) $e->checked_in_at->diffInMinutes($e->consultation_started_at ?? now('UTC')) : 0,
            'checked_in_at' => $e->checked_in_at?->toIso8601String(),
            'called_at' => $e->called_at?->toIso8601String(),
        ];
    }
}
