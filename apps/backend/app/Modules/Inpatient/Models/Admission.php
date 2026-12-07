<?php

namespace App\Modules\Inpatient\Models;

use App\Modules\Clinical\Models\Encounter;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\Department;
use App\Modules\Nursing\Models\MedicationAdministration;
use App\Modules\Nursing\Models\NursingCareEntry;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Admission extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'estimated_los_days' => 'integer',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'admitted_at' => 'datetime',
            'discharge_requested_at' => 'datetime',
            'cleared_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function attendingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function currentWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'current_ward_id');
    }

    public function currentBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'current_bed_id');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(BedTransfer::class)->orderBy('transferred_at');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(IpdProgressNote::class)->orderBy('version');
    }

    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class)->orderBy('scheduled_for');
    }

    public function nursingCareEntries(): HasMany
    {
        return $this->hasMany(NursingCareEntry::class)->orderByDesc('recorded_at');
    }
}
