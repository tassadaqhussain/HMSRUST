<?php

namespace App\Modules\Emergency\Models;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyVisit extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'acuity_level' => 'integer',
            'arrived_at' => 'datetime',
            'triaged_at' => 'datetime',
            'disposition_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function attendingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    public function linkedAdmission(): BelongsTo
    {
        return $this->belongsTo(Admission::class, 'linked_admission_id');
    }
}
