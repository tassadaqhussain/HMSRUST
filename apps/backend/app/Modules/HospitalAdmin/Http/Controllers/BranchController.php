<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Http\Requests\BranchRequest;
use App\Modules\HospitalAdmin\Http\Resources\BranchResource;
use App\Modules\HospitalAdmin\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BranchController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('hospital.branches.view');
        $request->validate(['per_page' => ['integer', 'between:1,100'], 'sort' => ['in:code,name,created_at'], 'dir' => ['in:asc,desc']]);
        $q = Branch::query()->orderBy($request->input('sort', 'code'), $request->input('dir', 'asc'));
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }

        return BranchResource::collection($q->paginate($request->integer('per_page', 25)));
    }

    public function store(BranchRequest $request, AuditService $audit): BranchResource
    {
        Gate::authorize('hospital.branches.manage');
        $branch = Branch::create($request->validated());
        $audit->record('hospital.branch_created', 'branch', $branch->id, ['code' => $branch->code]);

        return new BranchResource($branch);
    }

    public function update(BranchRequest $request, Branch $branch, AuditService $audit): BranchResource
    {
        Gate::authorize('hospital.branches.manage', $branch->id);
        $branch->fill($request->validated())->save();
        $audit->record('hospital.branch_updated', 'branch', $branch->id, ['fields' => array_keys($request->validated())]);

        return new BranchResource($branch);
    }

    public function destroy(Branch $branch, AuditService $audit): BranchResource
    {
        Gate::authorize('hospital.branches.manage', $branch->id);
        $branch->update(['is_active' => false]);
        $audit->record('hospital.branch_deactivated', 'branch', $branch->id, ['code' => $branch->code]);

        return new BranchResource($branch);
    }
}
