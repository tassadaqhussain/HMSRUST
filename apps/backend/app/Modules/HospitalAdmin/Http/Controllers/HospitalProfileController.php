<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class HospitalProfileController extends Controller
{
    public function show(TenantContext $ctx): JsonResponse
    {
        Gate::authorize('hospital.profile.view');
        $tenantId = $ctx->tenantId();
        abort_unless($tenantId, 403, 'Hospital context required.');
        $tenant = Tenant::findOrFail($tenantId);

        return response()->json(['data' => $tenant]);
    }

    public function update(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.profile.update');
        $tenantId = $ctx->tenantId();
        abort_unless($tenantId, 403, 'Hospital context required.');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'email', 'max:180'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['sometimes', 'timezone:all'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'branding' => ['sometimes', 'array'],
            'branding.primary' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'branding.primaryHover' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'branding.primaryLight' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'branding.hospitalShortName' => ['nullable', 'string', 'max:40'],
            'settings' => ['sometimes', 'array'],
        ]);

        $tenant = Tenant::findOrFail($tenantId);
        $tenant->fill($data)->save();
        $audit->record('hospital.profile_updated', 'tenant', $tenant->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $tenant]);
    }
}
