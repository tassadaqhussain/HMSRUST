<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\OperatingHour;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OperatingHourController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.hours.view');
        $branchId = $request->validate(['branch_id' => ['required', 'uuid']])['branch_id'];
        Branch::findOrFail($branchId);

        $rows = OperatingHour::where('branch_id', $branchId)
            ->whereNull('department_id')
            ->orderBy('day_of_week')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function upsert(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'hours.*.opens_at' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'hours.*.closes_at' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'hours.*.is_closed' => ['required', 'boolean'],
        ]);

        $branch = Branch::findOrFail($data['branch_id']);
        Gate::authorize('hospital.hours.manage', $branch->id);

        $saved = DB::transaction(function () use ($data, $branch) {
            OperatingHour::where('branch_id', $branch->id)->whereNull('department_id')->delete();
            $out = [];
            foreach ($data['hours'] as $item) {
                $out[] = OperatingHour::create([
                    'branch_id' => $branch->id,
                    'department_id' => null,
                    'day_of_week' => $item['day_of_week'],
                    'opens_at' => $item['is_closed'] ? null : ($item['opens_at'] ?? '08:00'),
                    'closes_at' => $item['is_closed'] ? null : ($item['closes_at'] ?? '17:00'),
                    'is_closed' => $item['is_closed'],
                ]);
            }

            return $out;
        });

        $audit->record('hospital.operating_hours_updated', 'branch', $branch->id);

        return response()->json(['data' => $saved]);
    }
}
