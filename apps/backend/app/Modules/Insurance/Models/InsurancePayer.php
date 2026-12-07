<?php

namespace App\Modules\Insurance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InsurancePayer extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'default_coverage_percent' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
