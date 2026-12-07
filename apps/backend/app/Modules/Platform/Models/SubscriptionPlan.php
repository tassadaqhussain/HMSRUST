<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'included_modules' => 'array',
            'is_active' => 'boolean',
            'monthly_price' => 'string',
            'annual_price' => 'string',
        ];
    }
}
