<?php

namespace App\Modules\Pharmacy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyDispense extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'quantity_dispensed' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'dispensed_at' => 'datetime',
        ];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicationBatch::class, 'medication_batch_id');
    }
}
