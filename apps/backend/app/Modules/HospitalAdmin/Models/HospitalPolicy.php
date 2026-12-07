<?php

namespace App\Modules\HospitalAdmin\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HospitalPolicy extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'effective_from' => 'date:Y-m-d',
            'approved_at' => 'datetime',
        ];
    }
}
