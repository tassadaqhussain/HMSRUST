<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Holds the active tenant for the current request/job and mirrors it into
 * PostgreSQL session settings so row-level security enforces the same boundary.
 * The tenant must come from an authenticated principal, never from client input.
 */
class TenantContext
{
    private ?string $tenantId = null;

    private bool $platformAdmin = false;

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platformAdmin;
    }

    public function set(?string $tenantId, bool $platformAdmin = false): void
    {
        $this->tenantId = $tenantId;
        $this->platformAdmin = $platformAdmin;
        DB::statement("select set_config('app.current_tenant_id', ?, false), set_config('app.is_platform_admin', ?, false)", [
            $tenantId ?? '',
            $platformAdmin ? 'true' : 'false',
        ]);
    }

    public function clear(): void
    {
        $this->set(null, false);
    }

    /** Run a callback inside a tenant, restoring the previous context afterwards. */
    public function run(?string $tenantId, callable $callback, bool $platformAdmin = false): mixed
    {
        [$prevTenant, $prevAdmin] = [$this->tenantId, $this->platformAdmin];
        $this->set($tenantId, $platformAdmin);
        try {
            $result = $callback();
        } catch (\Throwable $e) {
            // A failed statement may have aborted the transaction; never let the restore mask the real error.
            try {
                $this->set($prevTenant, $prevAdmin);
            } catch (\Throwable) {
                $this->tenantId = $prevTenant;
                $this->platformAdmin = $prevAdmin;
            }
            throw $e;
        }
        $this->set($prevTenant, $prevAdmin);

        return $result;
    }
}
