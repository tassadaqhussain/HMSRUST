<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\HospitalPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HospitalPolicyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.policies.view');
        $q = HospitalPolicy::query()->orderBy('code')->orderByDesc('version');
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('title', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }

        return response()->json($q->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.policies.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
            'title' => ['required', 'string', 'max:180'],
            'category' => ['required', 'string', 'max:60'],
            'content' => ['required', 'string', 'min:10'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $nextVersion = ((int) HospitalPolicy::where('code', $data['code'])->max('version')) + 1;
        $policy = HospitalPolicy::create(array_merge($data, [
            'version' => $nextVersion,
            'status' => 'draft',
        ]));

        $audit->record('hospital.policy_created', 'hospital_policy', $policy->id, ['code' => $policy->code, 'version' => $nextVersion]);

        return response()->json(['data' => $policy], 201);
    }

    public function update(Request $request, HospitalPolicy $policy, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.policies.manage');
        abort_if($policy->status === 'active', 409, 'Active approved policies cannot be overwritten; create a new version instead.');
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:180'],
            'category' => ['sometimes', 'string', 'max:60'],
            'content' => ['sometimes', 'string', 'min:10'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['draft', 'archived'])],
        ]);
        $policy->fill($data)->save();
        $audit->record('hospital.policy_updated', 'hospital_policy', $policy->id);

        return response()->json(['data' => $policy]);
    }

    public function approve(HospitalPolicy $hospitalPolicy, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.policies.approve');
        abort_if($hospitalPolicy->status !== 'draft', 409, 'Only draft policies can be approved.');

        HospitalPolicy::where('code', $hospitalPolicy->code)
            ->where('status', 'active')
            ->update(['status' => 'superseded']);

        $hospitalPolicy->forceFill([
            'status' => 'active',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'effective_from' => $hospitalPolicy->effective_from ?? now()->toDateString(),
        ])->save();

        $audit->record('hospital.policy_approved', 'hospital_policy', $hospitalPolicy->id, ['code' => $hospitalPolicy->code, 'version' => $hospitalPolicy->version]);

        return response()->json(['data' => $hospitalPolicy]);
    }
}
