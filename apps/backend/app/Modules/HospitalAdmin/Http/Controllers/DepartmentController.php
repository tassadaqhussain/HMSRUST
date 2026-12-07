<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\Department;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.departments.view');
        $q = Department::with('branch:id,code,name')->orderBy('code');
        if ($branchId = $request->input('branch_id')) {
            $q->where('branch_id', $branchId);
        }
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }

        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (Department $d) => [
            'id' => $d->id,
            'tenant_id' => $d->tenant_id,
            'branch_id' => $d->branch_id,
            'branch_name' => $d->branch?->name,
            'code' => $d->code,
            'name' => $d->name,
            'category' => $d->category,
            'cost_center_code' => $d->cost_center_code,
            'phone_extension' => $d->phone_extension,
            'is_active' => $d->is_active,
        ]));
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('departments', 'code')->where('tenant_id', $tenantId)->where('branch_id', $request->input('branch_id'))],
            'name' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:60'],
            'cost_center_code' => ['nullable', 'string', 'max:32'],
            'phone_extension' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $branch = Branch::findOrFail($data['branch_id']);
        Gate::authorize('hospital.departments.manage', $branch->id);

        $dept = Department::create($data);
        $audit->record('hospital.department_created', 'department', $dept->id, ['code' => $dept->code]);

        return response()->json(['data' => $dept], 201);
    }

    public function update(Request $request, Department $department, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.departments.manage', $department->branch_id);
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('departments', 'code')->where('tenant_id', $tenantId)->where('branch_id', $department->branch_id)->ignore($department->id)],
            'name' => ['sometimes', 'string', 'max:140'],
            'category' => ['sometimes', 'string', 'max:60'],
            'cost_center_code' => ['nullable', 'string', 'max:32'],
            'phone_extension' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $department->fill($data)->save();
        $audit->record('hospital.department_updated', 'department', $department->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $department]);
    }

    public function destroy(Department $department, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.departments.manage', $department->branch_id);
        $department->update(['is_active' => false]);
        $audit->record('hospital.department_deactivated', 'department', $department->id);

        return response()->json(['data' => $department]);
    }
}
