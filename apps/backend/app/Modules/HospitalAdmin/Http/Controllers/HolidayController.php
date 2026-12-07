<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\Holiday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.holidays.view');
        $q = Holiday::with('branch:id,code,name')->orderBy('holiday_date');
        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (Holiday $h) => [
            'id' => $h->id,
            'tenant_id' => $h->tenant_id,
            'branch_id' => $h->branch_id,
            'branch_name' => $h->branch?->name,
            'name' => $h->name,
            'holiday_date' => $h->holiday_date->format('Y-m-d'),
            'is_recurring' => $h->is_recurring,
            'description' => $h->description,
        ]));
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.holidays.manage');
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:140'],
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'is_recurring' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        if (! empty($data['branch_id'])) {
            Branch::findOrFail($data['branch_id']);
        }
        $holiday = Holiday::create($data);
        $audit->record('hospital.holiday_created', 'holiday', $holiday->id, ['date' => $data['holiday_date']]);

        return response()->json(['data' => $holiday], 201);
    }

    public function destroy(Holiday $holiday, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.holidays.manage');
        $id = $holiday->id;
        $holiday->delete();
        $audit->record('hospital.holiday_deleted', 'holiday', $id);

        return response()->json(['data' => ['deleted' => true]]);
    }
}
