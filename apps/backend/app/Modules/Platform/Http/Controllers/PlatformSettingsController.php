<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PlatformSettingsController extends Controller
{
    public function getMaintenance(): JsonResponse
    {
        Gate::authorize('platform.settings.manage');
        $row = DB::table('platform_settings')->where('key', 'maintenance_mode')->first();
        $val = $row ? json_decode($row->value, true) : ['enabled' => false, 'message' => ''];

        return response()->json(['data' => $val]);
    }

    public function setMaintenance(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.settings.manage');
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $payload = [
            'enabled' => $data['enabled'],
            'message' => $data['message'] ?? 'Scheduled platform maintenance is underway.',
        ];

        DB::table('platform_settings')->updateOrInsert(
            ['key' => 'maintenance_mode'],
            ['value' => json_encode($payload), 'updated_by' => Auth::id(), 'updated_at' => now(), 'created_at' => now()]
        );

        $audit->record('platform.maintenance_toggled', 'platform_setting', 'maintenance_mode', $payload);

        return response()->json(['data' => $payload]);
    }
}
