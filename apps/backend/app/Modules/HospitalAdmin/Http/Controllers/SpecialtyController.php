<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Specialty;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SpecialtyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.specialties.view');
        $q = Specialty::query()->orderBy('code');
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }

        return response()->json($q->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.specialties.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('specialties', 'code')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $item = Specialty::create($data);
        $audit->record('hospital.specialty_created', 'specialty', $item->id, ['code' => $item->code]);

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, Specialty $specialty, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.specialties.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('specialties', 'code')->where('tenant_id', $tenantId)->ignore($specialty->id)],
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $specialty->fill($data)->save();
        $audit->record('hospital.specialty_updated', 'specialty', $specialty->id);

        return response()->json(['data' => $specialty]);
    }
}
