<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubscriptionPlanController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('platform.tenants.view');

        return response()->json(['data' => SubscriptionPlan::orderBy('monthly_price')->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.plans.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/', 'unique:subscription_plans,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'annual_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'size:3'],
            'max_branches' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'storage_quota_mb' => ['nullable', 'integer', 'min:100'],
            'included_modules' => ['required', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $plan = SubscriptionPlan::create($data);
        $audit->record('platform.plan_created', 'subscription_plan', $plan->id, ['code' => $plan->code]);

        return response()->json(['data' => $plan], 201);
    }

    public function update(Request $request, SubscriptionPlan $subscriptionPlan, AuditService $audit): JsonResponse
    {
        Gate::authorize('platform.plans.manage');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'annual_price' => ['sometimes', 'regex:/^\d+(\.\d{1,2})?$/'],
            'max_branches' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'storage_quota_mb' => ['nullable', 'integer', 'min:100'],
            'included_modules' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $subscriptionPlan->fill($data)->save();
        $audit->record('platform.plan_updated', 'subscription_plan', $subscriptionPlan->id);

        return response()->json(['data' => $subscriptionPlan]);
    }
}
