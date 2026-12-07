<?php

namespace App\Modules\Audit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only. Hash fields are computed by a database trigger, never by PHP. */
class AuditLog extends Model
{
    use HasUuids;

    protected $primaryKey = 'seq';

    public $timestamps = false;

    protected $guarded = ['seq', 'previous_hash', 'entry_hash'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['id'];
    }
}
