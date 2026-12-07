<?php

namespace App\Modules\Icu\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Icu\Models\IcuDeviceBinding;
use App\Modules\Icu\Models\IcuObservation;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Inpatient\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class IcuController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        Gate::authorize('icu.view');

        $icuWardIds = Ward::whereIn('ward_type', ['icu', 'nicu'])->pluck('id');

        $icuAdmissions = Admission::with([
            'patient:id,patient_code,mrn,first_name,last_name,sex,date_of_birth',
            'attendingDoctor:id,full_name',
            'currentWard:id,code,name,ward_type',
            'currentBed:id,bed_number,bed_type',
        ])
            ->whereIn('status', ['admitted', 'transferred', 'discharge_requested', 'cleared'])
            ->where(fn ($q) => $q->whereIn('current_ward_id', $icuWardIds)->orWhere('admission_type', 'icu_direct'))
            ->orderByDesc('admitted_at')
            ->get();

        $activeBindings = IcuDeviceBinding::whereNull('unbound_at')
            ->orderByDesc('bound_at')
            ->get()
            ->groupBy('admission_id');

        $observations = IcuObservation::with(['patient:id,patient_code,first_name,last_name', 'deviceBinding:id,device_code,connectivity_status,last_heartbeat_at'])
            ->orderByDesc('measured_at')
            ->limit(40)
            ->get();

        $unacknowledgedCritical = IcuObservation::where('is_critical', true)
            ->whereNull('acknowledged_at')
            ->count();

        return response()->json([
            'data' => [
                'metrics' => [
                    'active_icu_patients' => $icuAdmissions->count(),
                    'bound_devices' => IcuDeviceBinding::whereNull('unbound_at')->count(),
                    'unacknowledged_critical_alerts' => $unacknowledgedCritical,
                ],
                'admissions' => $icuAdmissions->map(fn (Admission $a) => [
                    'id' => $a->id,
                    'admission_number' => $a->admission_number,
                    'patient_id' => $a->patient_id,
                    'patient_code' => $a->patient?->patient_code,
                    'patient_name' => trim(($a->patient?->first_name ?? '').' '.($a->patient?->last_name ?? '')),
                    'attending_doctor_name' => $a->attendingDoctor?->full_name,
                    'ward_name' => $a->currentWard?->name,
                    'bed_id' => $a->current_bed_id,
                    'bed_number' => $a->currentBed?->bed_number,
                    'provisional_diagnosis' => $a->provisional_diagnosis,
                    'admitted_at' => $a->admitted_at?->toIso8601String(),
                    'devices' => ($activeBindings->get($a->id) ?? collect())->map(fn (IcuDeviceBinding $d) => [
                        'id' => $d->id,
                        'device_code' => $d->device_code,
                        'device_type' => $d->device_type,
                        'connectivity_status' => $d->connectivity_status,
                        'last_heartbeat_at' => $d->last_heartbeat_at?->toIso8601String(),
                        'bound_at' => $d->bound_at?->toIso8601String(),
                    ])->values(),
                ])->values(),
                'observations' => $observations->map(fn (IcuObservation $o) => [
                    'id' => $o->id,
                    'admission_id' => $o->admission_id,
                    'patient_id' => $o->patient_id,
                    'patient_name' => trim(($o->patient?->first_name ?? '').' '.($o->patient?->last_name ?? '')),
                    'device_code' => $o->device_code ?? $o->deviceBinding?->device_code,
                    'parameter_name' => $o->parameter_name,
                    'parameter_value' => $o->parameter_value,
                    'unit' => $o->unit,
                    'is_critical' => $o->is_critical,
                    'measured_at' => $o->measured_at?->toIso8601String(),
                    'ingested_at' => $o->ingested_at?->toIso8601String(),
                    'recorded_by_name' => $o->recorded_by_name,
                    'acknowledged_at' => $o->acknowledged_at?->toIso8601String(),
                    'acknowledged_by_name' => $o->acknowledged_by_name,
                    'acknowledgment_note' => $o->acknowledgment_note,
                ])->values(),
            ],
        ]);
    }

    public function bindDevice(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('icu.devices.manage');
        $data = $request->validate([
            'admission_id' => ['required', 'uuid'],
            'device_code' => ['required', 'string', 'max:64'],
            'device_type' => ['required', Rule::in(['multipara_monitor', 'ventilator', 'infusion_pump', 'arterial_line'])],
            'connectivity_status' => ['nullable', Rule::in(['online', 'stale', 'offline'])],
        ]);

        $admission = Admission::findOrFail($data['admission_id']);
        abort_if(! $admission->current_bed_id, 409, 'Patient must occupy a bed before binding an ICU monitor.');

        $inUse = IcuDeviceBinding::where('device_code', $data['device_code'])->whereNull('unbound_at')->exists();
        abort_if($inUse, 409, "Device {$data['device_code']} is already actively bound to a patient bed.");

        $now = now('UTC');
        $binding = IcuDeviceBinding::create([
            'admission_id' => $admission->id,
            'patient_id' => $admission->patient_id,
            'bed_id' => $admission->current_bed_id,
            'device_code' => $data['device_code'],
            'device_type' => $data['device_type'],
            'connectivity_status' => $data['connectivity_status'] ?? 'online',
            'last_heartbeat_at' => $now,
            'bound_at' => $now,
            'bound_by_name' => Auth::user()?->name ?? 'Clinician',
        ]);

        $audit->record('icu.device_bound', 'icu_device_binding', $binding->id, [
            'device_code' => $binding->device_code,
            'admission_id' => $admission->id,
        ]);

        return response()->json(['data' => $binding], 201);
    }

    public function unbindDevice(IcuDeviceBinding $icuDeviceBinding, AuditService $audit): JsonResponse
    {
        Gate::authorize('icu.devices.manage');
        abort_if($icuDeviceBinding->unbound_at !== null, 409, 'Device binding is already released.');

        $icuDeviceBinding->forceFill([
            'unbound_at' => now('UTC'),
            'connectivity_status' => 'offline',
        ])->save();

        $audit->record('icu.device_unbound', 'icu_device_binding', $icuDeviceBinding->id);

        return response()->json(['data' => $icuDeviceBinding->fresh()]);
    }

    public function storeObservation(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('icu.observations.manage');
        $data = $request->validate([
            'admission_id' => ['required', 'uuid'],
            'device_binding_id' => ['nullable', 'uuid'],
            'parameter_name' => ['required', 'string', 'max:80'],
            'parameter_value' => ['required', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:24'],
            'is_critical' => ['boolean'],
            'measured_at' => ['nullable', 'date'],
        ]);

        $admission = Admission::findOrFail($data['admission_id']);
        $binding = ! empty($data['device_binding_id']) ? IcuDeviceBinding::findOrFail($data['device_binding_id']) : null;
        $now = now('UTC');

        $obs = IcuObservation::create([
            'admission_id' => $admission->id,
            'patient_id' => $admission->patient_id,
            'device_binding_id' => $binding?->id,
            'device_code' => $binding?->device_code,
            'parameter_name' => $data['parameter_name'],
            'parameter_value' => $data['parameter_value'],
            'unit' => $data['unit'],
            'is_critical' => $data['is_critical'] ?? false,
            'measured_at' => ! empty($data['measured_at']) ? Carbon::parse($data['measured_at'], 'UTC') : $now,
            'ingested_at' => $now,
            'recorded_by_name' => Auth::user()?->name ?? 'ICU Staff',
        ]);

        if ($binding) {
            $binding->forceFill(['last_heartbeat_at' => $now, 'connectivity_status' => 'online'])->save();
        }

        $audit->record('icu.observation_recorded', 'icu_observation', $obs->id, [
            'parameter' => $obs->parameter_name,
            'is_critical' => $obs->is_critical,
        ]);

        return response()->json(['data' => $obs], 201);
    }

    public function acknowledgeObservation(Request $request, IcuObservation $icuObservation, AuditService $audit): JsonResponse
    {
        Gate::authorize('icu.observations.manage');
        $data = $request->validate([
            'acknowledgment_note' => ['nullable', 'string', 'max:300'],
        ]);

        $icuObservation->forceFill([
            'acknowledged_by' => Auth::id(),
            'acknowledged_by_name' => Auth::user()?->name ?? 'Clinician',
            'acknowledged_at' => now('UTC'),
            'acknowledgment_note' => $data['acknowledgment_note'] ?? 'Reviewed at bedside',
        ])->save();

        $audit->record('icu.critical_alert_acknowledged', 'icu_observation', $icuObservation->id);

        return response()->json(['data' => $icuObservation->fresh()]);
    }
}
