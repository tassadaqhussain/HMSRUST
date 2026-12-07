<?php

namespace App\Modules\HospitalAdmin\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NumberingSequence extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'current_value' => 'integer',
            'padding_length' => 'integer',
            'last_reset_at' => 'datetime',
        ];
    }

    public function formatCode(int $value): string
    {
        $padded = str_pad((string) $value, $this->padding_length, '0', STR_PAD_LEFT);

        return "{$this->prefix}{$padded}".($this->suffix ?? '');
    }
}
