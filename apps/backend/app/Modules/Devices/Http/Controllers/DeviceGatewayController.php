<?php

namespace App\Modules\Devices\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Devices\Models\DeviceIngestion;
use App\Modules\Devices\Models\MedicalDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DeviceGatewayController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('devices.view');

        $devices = MedicalDevice::with('branch:id,code,name')->orderBy('device_code')->get();
        $ingestions = DeviceIngestion::with(['device:id,device_code,name', 'patient:id,patient_code,first_name,last_name'])
            ->orderByDesc('received_at')
            ->limit(30)
            ->get();

        return response()->json([
            'data' => [
                'devices' => $devices,
                'ingestions' => $ingestions,
            ],
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('devices.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'device_code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:140'],
            'category' => ['required', Rule::in(['patient_monitor', 'lab_analyzer', 'ventilator', 'imaging_modality', 'infusion_pump'])],
            'protocol' => ['required', Rule::in(['hl7_mllp', 'fhir_r4', 'astm', 'dicom', 'serial_bridge'])],
            'manufacturer' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'endpoint_host' => ['nullable', 'string', 'max:160'],
        ]);

        $device = MedicalDevice::create([
            ...$data,
            'connectivity_status' => 'online',
            'last_heartbeat_at' => now('UTC'),
        ]);
        $audit->record('devices.registered', 'medical_device', $device->id, ['device_code' => $device->device_code]);

        return response()->json(['data' => $device], 201);
    }

    public function ingestHeartbeat(Request $request, MedicalDevice $medicalDevice, AuditService $audit): JsonResponse
    {
        Gate::authorize('devices.manage');
        $data = $request->validate([
            'patient_id' => ['nullable', 'uuid'],
            'message_type' => ['required', 'string', 'max:40'],
            'payload_summary' => ['nullable', 'array'],
        ]);

        $now = now('UTC');
        $medicalDevice->forceFill(['connectivity_status' => 'online', 'last_heartbeat_at' => $now])->save();

        $ingestion = DeviceIngestion::create([
            'medical_device_id' => $medicalDevice->id,
            'patient_id' => $data['patient_id'] ?? null,
            'protocol' => $medicalDevice->protocol,
            'message_type' => $data['message_type'],
            'payload_summary' => $data['payload_summary'] ?? ['status' => 'heartbeat_ok'],
            'validation_status' => 'accepted',
            'received_at' => $now,
        ]);
        $audit->record('devices.ingestion_recorded', 'device_ingestion', $ingestion->id);

        return response()->json(['data' => $ingestion], 201);
    }
}
