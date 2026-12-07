<?php

namespace App\Modules\HospitalAdmin\Http\Requests;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is enforced in the controller via Gate (permission + branch scope).
    }

    public function rules(): array
    {
        $tenant = app(TenantContext::class)->tenantId();
        $unique = Rule::unique('branches', 'code')->where('tenant_id', $tenant);
        if ($branch = $this->route('branch')) {
            $unique->ignore($branch);
        }
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'code' => [$req, 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', $unique],
            'name' => [$req, 'string', 'max:150'],
            'branch_type' => ['sometimes', Rule::in(['main', 'satellite', 'clinic', 'diagnostic'])],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'address' => ['nullable', 'array'],
            'timezone' => ['nullable', 'timezone:all'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
