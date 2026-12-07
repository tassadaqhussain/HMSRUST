<?php

namespace App\Modules\Maternity\Models;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\Inpatient\Models\Admission;
use App\Modules\Patients\Models\Patient;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaternityRecord extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'gravida' => 'integer',
            'para' => 'integer',
            'gestational_weeks' => 'integer',
            'lmp_date' => 'date:Y-m-d',
            'edd_date' => 'date:Y-m-d',
            'delivery_at' => 'datetime',
        ];
    }

    public function mother(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'mother_patient_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function obstetrician(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'obstetrician_id');
    }

    public function newborns(): HasMany
    {
        return $this->hasMany(NewbornRecord::class)->orderBy('birth_order');
    }
}
