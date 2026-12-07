<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\FeatureFlag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FeatureFlagController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('platform.tenants.view');

        return response()->json(['data' => FeatureFlag::orderBy('key')->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.flags.manage');
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9._-]+$/', 'unique:feature_flags,key'],
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_global_enabled' => ['required', 'boolean'],
        ]);
        $flag = FeatureFlag::create($data);
        $audit->record('platform.flag_created', 'feature_flag', $flag->id, ['key' => $flag->key]);

        return response()->json(['data' => $flag], 201);
    }

    public function update(Request $request, FeatureFlag $featureFlag, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.flags.manage');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_global_enabled' => ['sometimes', 'boolean'],
            'tenant_overrides' => ['sometimes', 'array'],
        ]);
        $featureFlag->fill($data)->save();
        $audit->record('platform.flag_updated', 'feature_flag', $featureFlag->id, ['key' => $featureFlag->key]);

        return response()->json(['data' => $featureFlag]);
    }
}
