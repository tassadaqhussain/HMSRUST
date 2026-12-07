<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('seq');
            $table->uuid('id')->unique();
            // Intentionally no FKs: audit history must survive any referenced row.
            $table->uuid('tenant_id')->nullable()->index();
            $table->uuid('actor_id')->nullable();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->string('ip_address', 45)->nullable();
            $table->string('correlation_id')->nullable();
            $table->timestampTz('occurred_at');
            $table->char('previous_hash', 64);
            $table->char('entry_hash', 64);
            $table->index(['tenant_id', 'seq']);
        });

        // Canonical hash: one definition used by both the insert trigger and verification.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION audit_entry_hash(r audit_logs, prev text) RETURNS text AS $$
  SELECT encode(sha256(convert_to(concat_ws('|',
    prev, r.id, coalesce(r.tenant_id::text,''), coalesce(r.actor_id::text,''),
    r.action, coalesce(r.entity_type,''), coalesce(r.entity_id,''),
    r.metadata::text, to_char(r.occurred_at AT TIME ZONE 'UTC','YYYY-MM-DD"T"HH24:MI:SS.US')
  ), 'UTF8')), 'hex')
$$ LANGUAGE sql IMMUTABLE;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION audit_chain_before_insert() RETURNS trigger AS $$
DECLARE prev text;
BEGIN
  -- Serialize writers per chain (tenant or platform) so the chain cannot fork.
  PERFORM pg_advisory_xact_lock(hashtext('audit:' || coalesce(NEW.tenant_id::text, 'platform')));
  SELECT entry_hash INTO prev FROM audit_logs
    WHERE tenant_id IS NOT DISTINCT FROM NEW.tenant_id ORDER BY seq DESC LIMIT 1;
  NEW.previous_hash := coalesce(prev, repeat('0', 64));
  NEW.occurred_at := date_trunc('microseconds', coalesce(NEW.occurred_at, now()));
  NEW.entry_hash := audit_entry_hash(NEW, NEW.previous_hash);
  RETURN NEW;
END $$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER audit_chain_insert BEFORE INSERT ON audit_logs FOR EACH ROW EXECUTE FUNCTION audit_chain_before_insert()');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_audit_log_mutation() RETURNS trigger AS $$
BEGIN RAISE EXCEPTION 'audit_logs is append-only (% rejected)', TG_OP USING ERRCODE = 'insufficient_privilege'; END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER audit_no_update_delete BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION prevent_audit_log_mutation()');
        DB::unprepared('CREATE TRIGGER audit_no_truncate BEFORE TRUNCATE ON audit_logs FOR EACH STATEMENT EXECUTE FUNCTION prevent_audit_log_mutation()');

        $pred = "current_setting('app.is_platform_admin', true) = 'true' "
            ."OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')";
        DB::statement('ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE audit_logs FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY audit_logs_tenant_isolation ON audit_logs USING ({$pred}) WITH CHECK ({$pred})");
    }

    public function down(): void
    {
        // Dropping the table removes its triggers; TRUNCATE trigger only blocks TRUNCATE, not DROP.
        Schema::dropIfExists('audit_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_chain_before_insert()');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_entry_hash(audit_logs, text)');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_audit_log_mutation()');
    }
};
