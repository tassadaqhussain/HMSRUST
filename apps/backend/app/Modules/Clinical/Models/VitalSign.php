<?php

namespace App\Modules\Clinical\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VitalSign extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'temperature_c' => 'string',
            'spo2_percent' => 'string',
            'weight_kg' => 'string',
            'height_cm' => 'string',
        ];
    }
}
