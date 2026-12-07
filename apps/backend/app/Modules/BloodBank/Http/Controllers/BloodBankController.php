<?php

namespace App\Modules\BloodBank\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\BloodBank\Models\BloodTransfusion;
use App\Modules\BloodBank\Models\BloodUnit;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BloodBankController extends Controller
{
    public function inventory(Request $request): JsonResponse
    {
        Gate::authorize('bloodbank.inventory.view');
        $group = $request->query('blood_group');

        $units = BloodUnit::with('branch:id,code,name')
            ->when($group, fn ($q) => $q->where('blood_group', $group))
            ->orderBy('expires_at')
            ->get();

        $transfusions = BloodTransfusion::with([
            'bloodUnit:id,unit_number,blood_group,component_type',
            'patient:id,patient_code,first_name,last_name',
            'orderedByDoctor:id,full_name',
        ])
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->map(fn (BloodTransfusion $t) => [
                'id' => $t->id,
                'request_number' => $t->request_number,
                'blood_unit_id' => $t->blood_unit_id,
                'unit_number' => $t->bloodUnit?->unit_number,
                'blood_group' => $t->bloodUnit?->blood_group,
                'component_type' => $t->bloodUnit?->component_type,
                'patient_id' => $t->patient_id,
                'patient_code' => $t->patient?->patient_code,
                'patient_name' => trim(($t->patient?->first_name ?? '').' '.($t->patient?->last_name ?? '')),
                'doctor_name' => $t->orderedByDoctor?->full_name,
                'cross_match_status' => $t->cross_match_status,
                'status' => $t->status,
                'reaction_notes' => $t->reaction_notes,
                'performed_by_name' => $t->performed_by_name,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => [
                'metrics' => [
                    'available_units' => $units->where('status', 'available')->count(),
                    'cross_matched_units' => $units->where('status', 'cross_matched')->count(),
                    'active_transfusions' => $transfusions->whereIn('status', ['requested', 'cross_matched', 'transfusing'])->count(),
                ],
                'units' => $units,
                'transfusions' => $transfusions->values(),
            ],
        ]);
    }

    public function storeUnit(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('bloodbank.inventory.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'unit_number' => ['required', 'string', 'max:40'],
            'blood_group' => ['required', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'component_type' => ['required', Rule::in(['whole_blood', 'prbc', 'ffp', 'platelets', 'cryoprecipitate'])],
            'volume_ml' => ['required', 'integer', 'min:50', 'max:600'],
            'expires_at' => ['required', 'date'],
        ]);

        $unit = BloodUnit::create([
            ...$data,
            'collected_at' => now('UTC'),
            'expires_at' => Carbon::parse($data['expires_at'], 'UTC'),
            'status' => 'available',
            'screening_passed' => true,
        ]);
        $audit->record('bloodbank.unit_added', 'blood_unit', $unit->id, ['unit_number' => $unit->unit_number]);

        return response()->json(['data' => $unit], 201);
    }

    public function requestTransfusion(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('bloodbank.transfusion.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'blood_unit_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'ordered_by_doctor_id' => ['required', 'uuid'],
            'pre_transfusion_vitals' => ['nullable', 'string', 'max:300'],
        ]);

        $transfusion = DB::transaction(function () use ($data, $sequences, $audit) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('blood:' || ?))", [$data['blood_unit_id']]);
            $unit = BloodUnit::where('id', $data['blood_unit_id'])->lockForUpdate()->firstOrFail();
            abort_unless($unit->status === 'available' && $unit->screening_passed, 409, 'Selected blood unit is unavailable or failed screening.');

            $number = $sequences->nextCode('transfusion', $data['branch_id'], 'BT-', 6);
            $unit->forceFill(['status' => 'reserved'])->save();

            $bt = BloodTransfusion::create([
                ...$data,
                'request_number' => $number,
                'cross_match_status' => 'pending',
                'status' => 'requested',
            ]);
            $audit->record('bloodbank.transfusion_requested', 'blood_transfusion', $bt->id, ['request_number' => $number]);

            return $bt;
        });

        return response()->json(['data' => $transfusion], 201);
    }

    public function updateTransfusion(Request $request, BloodTransfusion $bloodTransfusion, AuditService $audit): JsonResponse
    {
        Gate::authorize('bloodbank.transfusion.manage');
        $data = $request->validate([
            'action' => ['required', Rule::in(['cross_match_compatible', 'cross_match_incompatible', 'start', 'complete', 'reaction'])],
            'reaction_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return DB::transaction(function () use ($data, $bloodTransfusion, $audit) {
            $unit = BloodUnit::where('id', $bloodTransfusion->blood_unit_id)->lockForUpdate()->firstOrFail();
            $now = now('UTC');
            $actor = Auth::user()?->name ?? 'Clinician';

            if ($data['action'] === 'cross_match_compatible') {
                $bloodTransfusion->forceFill(['cross_match_status' => 'compatible', 'status' => 'cross_matched'])->save();
                $unit->forceFill(['status' => 'cross_matched'])->save();
            } elseif ($data['action'] === 'cross_match_incompatible') {
                $bloodTransfusion->forceFill(['cross_match_status' => 'incompatible', 'status' => 'cancelled'])->save();
                $unit->forceFill(['status' => 'available'])->save();
            } elseif ($data['action'] === 'start') {
                abort_unless($bloodTransfusion->cross_match_status === 'compatible', 422, 'Compatible cross-match is required before starting transfusion.');
                $bloodTransfusion->forceFill(['status' => 'transfusing', 'started_at' => $now, 'performed_by_name' => $actor])->save();
            } elseif ($data['action'] === 'complete') {
                abort_unless($bloodTransfusion->status === 'transfusing', 409, 'Transfusion must be active before completion.');
                $bloodTransfusion->forceFill(['status' => 'completed', 'completed_at' => $now, 'performed_by_name' => $actor])->save();
                $unit->forceFill(['status' => 'transfused'])->save();
            } elseif ($data['action'] === 'reaction') {
                $bloodTransfusion->forceFill([
                    'status' => 'reaction_reported',
                    'reaction_notes' => $data['reaction_notes'] ?? 'Transfusion reaction flagged; infusion halted.',
                    'performed_by_name' => $actor,
                ])->save();
                $unit->forceFill(['status' => 'quarantined'])->save();
            }

            $audit->record("bloodbank.{$data['action']}", 'blood_transfusion', $bloodTransfusion->id);

            return response()->json(['data' => $bloodTransfusion->fresh('bloodUnit')]);
        });
    }
}
