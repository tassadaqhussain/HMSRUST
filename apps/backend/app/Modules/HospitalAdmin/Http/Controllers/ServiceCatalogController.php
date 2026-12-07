<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Department;
use App\Modules\HospitalAdmin\Models\ServiceCatalogItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ServiceCatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('hospital.services.view');
        $q = ServiceCatalogItem::with('department:id,code,name')->orderBy('code');
        if ($category = $request->input('category')) {
            $q->where('category', $category);
        }
        if ($s = $request->input('search')) {
            $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%"));
        }

        $page = $q->paginate($request->integer('per_page', 25));

        return response()->json($page->through(fn (ServiceCatalogItem $item) => [
            'id' => $item->id,
            'tenant_id' => $item->tenant_id,
            'department_id' => $item->department_id,
            'department_name' => $item->department?->name,
            'code' => $item->code,
            'name' => $item->name,
            'category' => $item->category,
            'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
            'tax_rate' => number_format((float) $item->tax_rate, 2, '.', ''),
            'currency' => $item->currency,
            'is_taxable' => $item->is_taxable,
            'is_active' => $item->is_active,
        ]));
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.services.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'department_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('service_catalog_items', 'code')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['consultation', 'procedure', 'laboratory', 'radiology', 'room', 'pharmacy', 'package', 'other'])],
            'unit_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tax_rate' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3'],
            'is_taxable' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['department_id'])) {
            Department::findOrFail($data['department_id']);
        }

        $item = ServiceCatalogItem::create($data);
        $audit->record('hospital.service_created', 'service_catalog_item', $item->id, ['code' => $item->code]);

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, ServiceCatalogItem $service_catalog, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.services.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'department_id' => ['nullable', 'uuid'],
            'code' => ['sometimes', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('service_catalog_items', 'code')->where('tenant_id', $tenantId)->ignore($service_catalog->id)],
            'name' => ['sometimes', 'string', 'max:160'],
            'category' => ['sometimes', Rule::in(['consultation', 'procedure', 'laboratory', 'radiology', 'room', 'pharmacy', 'package', 'other'])],
            'unit_price' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tax_rate' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_taxable' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['department_id'])) {
            Department::findOrFail($data['department_id']);
        }
        $service_catalog->fill($data)->save();
        $audit->record('hospital.service_updated', 'service_catalog_item', $service_catalog->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $service_catalog]);
    }
}
