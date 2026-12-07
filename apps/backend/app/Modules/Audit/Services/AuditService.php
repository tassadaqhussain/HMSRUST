<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuditService
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Record an event. Never put PHI in $metadata: reference entities by id only.
     *
     * @param  array<string, scalar|array|null>  $metadata
     */
    public function record(string $action, ?string $entityType = null, ?string $entityId = null, array $metadata = []): AuditLog
    {
        return AuditLog::create([
            'tenant_id' => $this->tenant->tenantId(),
            'actor_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => $metadata,
            'ip_address' => request()?->ip(),
            'correlation_id' => request()?->header('X-Correlation-ID'),
        ]);
    }

    /**
     * Verify one chain (tenant id, or null for the platform chain).
     * Returns the seq of the first broken entry, or null when intact.
     */
    public function firstBrokenEntry(?string $tenantId): ?int
    {
        $broken = DB::selectOne(<<<'SQL'
WITH chain AS (
  SELECT a, lag(entry_hash) OVER (ORDER BY seq) AS prev
  FROM audit_logs a WHERE tenant_id IS NOT DISTINCT FROM ?::uuid
)
SELECT (a).seq AS seq FROM chain
WHERE (a).previous_hash IS DISTINCT FROM coalesce(prev, repeat('0', 64))
   OR (a).entry_hash IS DISTINCT FROM audit_entry_hash(a, (a).previous_hash)
ORDER BY (a).seq LIMIT 1
SQL, [$tenantId]);

        return $broken?->seq;
    }
}
