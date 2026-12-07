<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\ProviderConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProviderConfigController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('platform.providers.manage');
        $rows = ProviderConfig::orderBy('category')->orderBy('name')->get()->map(fn (ProviderConfig $p) => $this->present($p));

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.providers.manage');
        $data = $request->validate([
            'category' => ['required', Rule::in(['payment', 'email', 'sms', 'storage', 'push'])],
            'driver' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'secret' => ['nullable', 'string', 'max:1000'],
            'settings' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $secret = $data['secret'] ?? null;
        $hint = $secret ? ('••••'.substr($secret, -4)) : null;

        $provider = ProviderConfig::create([
            'tenant_id' => null,
            'category' => $data['category'],
            'driver' => $data['driver'],
            'name' => $data['name'],
            'credentials_encrypted' => $secret ? json_encode(['api_key' => $secret]) : null,
            'masked_hint' => $hint,
            'settings' => $data['settings'] ?? [],
            'is_active' => $data['is_active'] ?? true,
            'is_default' => $data['is_default'] ?? false,
        ]);

        $audit->record('platform.provider_created', 'provider_config', $provider->id, ['category' => $provider->category, 'driver' => $provider->driver]);

        return response()->json(['data' => $this->present($provider)], 201);
    }

    public function update(Request $request, ProviderConfig $providerConfig, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.providers.manage');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'secret' => ['nullable', 'string', 'max:1000'],
            'settings' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['secret'])) {
            $providerConfig->credentials_encrypted = json_encode(['api_key' => $data['secret']]);
            $providerConfig->masked_hint = '••••'.substr($data['secret'], -4);
        }
        unset($data['secret']);
        $providerConfig->fill($data)->save();
        $audit->record('platform.provider_updated', 'provider_config', $providerConfig->id);

        return response()->json(['data' => $this->present($providerConfig)]);
    }

    public function destroy(ProviderConfig $providerConfig, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.providers.manage');
        $id = $providerConfig->id;
        $providerConfig->delete();
        $audit->record('platform.provider_deleted', 'provider_config', $id);

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function present(ProviderConfig $p): array
    {
        return [
            'id' => $p->id,
            'tenant_id' => $p->tenant_id,
            'category' => $p->category,
            'driver' => $p->driver,
            'name' => $p->name,
            'has_credentials' => ! empty($p->credentials_encrypted),
            'masked_hint' => $p->masked_hint,
            'settings' => $p->settings ?? [],
            'is_active' => $p->is_active,
            'is_default' => $p->is_default,
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }
}
