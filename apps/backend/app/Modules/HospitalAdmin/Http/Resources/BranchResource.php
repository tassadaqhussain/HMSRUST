<?php

namespace App\Modules\HospitalAdmin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'name' => $this->name,
            'branch_type' => $this->branch_type, 'phone' => $this->phone, 'email' => $this->email,
            'address' => $this->address ?? [], 'timezone' => $this->timezone,
            'is_active' => $this->is_active, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
