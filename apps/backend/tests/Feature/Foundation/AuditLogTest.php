<?php

namespace Tests\Feature\Foundation;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $code): Tenant
    {
        $t = new Tenant(['code' => $code, 'name' => $code, 'currency' => 'USD']);
        $t->save();

        return $t;
    }

    public function test_entries_are_hash_chained_per_tenant(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        $audit = app(AuditService::class);
        $ctx = app(TenantContext::class);

        $ctx->set($a->id);
        $first = $audit->record('branch.created', 'branch', 'x1')->fresh();
        $second = $audit->record('branch.updated', 'branch', 'x1', ['field' => 'name'])->fresh();
        $ctx->set($b->id);
        $other = $audit->record('branch.created', 'branch', 'y1')->fresh();

        $this->assertSame(str_repeat('0', 64), $first->previous_hash);
        $this->assertSame($first->entry_hash, $second->previous_hash);
        $this->assertSame(str_repeat('0', 64), $other->previous_hash); // separate chain
        $this->assertNotSame($first->entry_hash, $second->entry_hash);

        $ctx->set($a->id);
        $this->assertNull($audit->firstBrokenEntry($a->id));
    }

    public function test_update_delete_and_truncate_are_rejected(): void
    {
        $a = $this->tenant('a');
        app(TenantContext::class)->set($a->id);
        app(AuditService::class)->record('login.succeeded');

        foreach (['UPDATE audit_logs SET action = \'x\'', 'DELETE FROM audit_logs', 'TRUNCATE audit_logs'] as $sql) {
            try {
                DB::transaction(fn () => DB::unprepared($sql));
                $this->fail("Expected rejection for: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame(1, DB::table('audit_logs')->count());
    }

    public function test_tenant_cannot_read_or_write_another_tenants_audit_chain(): void
    {
        $a = $this->tenant('a');
        $b = $this->tenant('b');
        $ctx = app(TenantContext::class);
        $ctx->set($b->id);
        app(AuditService::class)->record('secret.event');

        $ctx->set($a->id);
        $this->assertSame(0, DB::table('audit_logs')->count());
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $b->id, 'action' => 'forged',
            'occurred_at' => now(), 'previous_hash' => str_repeat('0', 64), 'entry_hash' => str_repeat('0', 64),
        ]));
    }

    public function test_verification_detects_a_tampered_row(): void
    {
        $a = $this->tenant('a');
        $ctx = app(TenantContext::class);
        $ctx->set($a->id);
        $audit = app(AuditService::class);
        $audit->record('one');
        $two = $audit->record('two');
        $audit->record('three');

        // Simulate a privileged attacker disabling the trigger and editing a row.
        DB::unprepared('ALTER TABLE audit_logs DISABLE TRIGGER audit_no_update_delete');
        DB::table('audit_logs')->where('seq', $two->seq)->update(['action' => 'tampered']);
        DB::unprepared('ALTER TABLE audit_logs ENABLE TRIGGER audit_no_update_delete');

        $this->assertSame($two->seq, $audit->firstBrokenEntry($a->id));
    }
}
