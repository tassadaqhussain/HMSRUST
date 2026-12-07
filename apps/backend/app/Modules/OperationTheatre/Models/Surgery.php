<?php

namespace App\Modules\OperationTheatre\Models;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Surgery extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'actual_start' => 'datetime',
            'actual_end' => 'datetime',
            'who_checklist' => 'array',
        ];
    }

    public function operationTheatre(): BelongsTo
    {
        return $this->belongsTo(OperationTheatre::class, 'operation_theatre_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function leadSurgeon(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'lead_surgeon_id');
    }

    public function anesthetist(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'anesthetist_id');
    }
}
