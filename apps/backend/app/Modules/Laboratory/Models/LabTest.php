<?php

namespace App\Modules\Laboratory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LabTest extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'turnaround_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
