<?php

namespace App\Modules\Icu\Models;

use App\Modules\Inpatient\Models\Admission;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IcuObservation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'is_critical' => 'boolean',
            'measured_at' => 'datetime',
            'ingested_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function deviceBinding(): BelongsTo
    {
        return $this->belongsTo(IcuDeviceBinding::class, 'device_binding_id');
    }
}
