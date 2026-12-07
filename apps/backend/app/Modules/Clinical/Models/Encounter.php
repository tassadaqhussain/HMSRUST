<?php

namespace App\Modules\Clinical\Models;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\Department;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encounter extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'follow_up_date' => 'date:Y-m-d',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class)->orderBy('version');
    }

    public function vitals(): HasMany
    {
        return $this->hasMany(VitalSign::class)->orderByDesc('recorded_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(EncounterOrder::class)->orderByDesc('created_at');
    }
}
