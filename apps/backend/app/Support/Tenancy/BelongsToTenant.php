<?php

namespace App\Support\Tenancy;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Eloquent-level tenant scoping (defense in depth alongside PostgreSQL RLS). */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $ctx = app(TenantContext::class);
            if ($ctx->tenantId() !== null) {
                $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $ctx->tenantId());
            } elseif (! $ctx->isPlatformAdmin()) {
                $builder->whereRaw('1 = 0'); // fail closed with no tenant context
            }
        });

        static::creating(function (Model $model) {
            $ctx = app(TenantContext::class);
            if ($ctx->tenantId() !== null) {
                // Context wins: a client-supplied tenant_id is never trusted.
                $model->tenant_id = $ctx->tenantId();
            } elseif (! $ctx->isPlatformAdmin() || ($model->tenant_id === null && ! $model->allowsNullTenant())) {
                throw new LogicException('Cannot create a tenant-owned record without tenant context.');
            }
        });
    }

    /** Override for models whose platform-level rows legitimately have no tenant. */
    public function allowsNullTenant(): bool
    {
        return false;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
