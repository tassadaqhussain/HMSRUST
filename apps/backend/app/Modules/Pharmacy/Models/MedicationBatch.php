<?php

namespace App\Modules\Pharmacy\Models;

use App\Modules\HospitalAdmin\Models\Branch;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationBatch extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date:Y-m-d',
            'quantity_received' => 'integer',
            'quantity_available' => 'integer',
            'unit_cost' => 'decimal:2',
            'received_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
