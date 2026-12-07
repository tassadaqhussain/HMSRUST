<?php

namespace App\Modules\Maternity\Models;

use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewbornRecord extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'birth_order' => 'integer',
            'delivered_at' => 'datetime',
            'birth_weight_grams' => 'integer',
            'length_cm' => 'decimal:1',
            'head_circumference_cm' => 'decimal:1',
            'apgar_1min' => 'integer',
            'apgar_5min' => 'integer',
            'resuscitation_required' => 'boolean',
            'nicu_admission_required' => 'boolean',
        ];
    }

    public function maternityRecord(): BelongsTo
    {
        return $this->belongsTo(MaternityRecord::class);
    }

    public function mother(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'mother_patient_id');
    }

    public function babyPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'baby_patient_id');
    }
}
