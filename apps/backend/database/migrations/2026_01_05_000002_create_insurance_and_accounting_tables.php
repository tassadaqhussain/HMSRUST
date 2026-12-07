<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'insurance_payers',
        'insurance_claims',
        'gl_accounts',
        'journal_entries',
        'journal_lines',
    ];

    public function up(): void
    {
        Schema::create('insurance_payers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('payer_type', 24)->default('private');
            $table->string('contact_email', 160)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->decimal('default_coverage_percent', 5, 2)->default('80.00');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE insurance_payers ADD CONSTRAINT payers_type_check CHECK (payer_type IN ('private','government','corporate','tpa'))");
        DB::statement('ALTER TABLE insurance_payers ADD CONSTRAINT payers_coverage_check CHECK (default_coverage_percent >= 0 AND default_coverage_percent <= 100)');

        Schema::create('insurance_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('payer_id')->constrained('insurance_payers')->restrictOnDelete();
            $table->string('claim_number', 40);
            $table->string('policy_number', 80);
            $table->string('status', 24)->default('submitted');
            $table->decimal('claimed_amount', 14, 2);
            $table->decimal('approved_amount', 14, 2)->default('0.00');
            $table->decimal('settled_amount', 14, 2)->default('0.00');
            $table->text('denial_reason')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('adjudicated_at')->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->uuid('submitted_by')->nullable();
            $table->uuid('adjudicated_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'claim_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'invoice_id']);
        });
        DB::statement("ALTER TABLE insurance_claims ADD CONSTRAINT claims_status_check CHECK (status IN ('draft','submitted','under_review','approved','partially_approved','denied','settled'))");
        DB::statement('ALTER TABLE insurance_claims ADD CONSTRAINT claims_amounts_check CHECK (claimed_amount > 0 AND approved_amount >= 0 AND settled_amount >= 0)');

        Schema::create('gl_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 160);
            $table->string('account_type', 20);
            $table->string('normal_balance', 10);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'account_type']);
        });
        DB::statement("ALTER TABLE gl_accounts ADD CONSTRAINT gl_accounts_type_check CHECK (account_type IN ('asset','liability','equity','revenue','expense'))");
        DB::statement("ALTER TABLE gl_accounts ADD CONSTRAINT gl_accounts_balance_check CHECK (normal_balance IN ('debit','credit'))");

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('entry_number', 40);
            $table->date('entry_date');
            $table->string('source_type', 32);
            $table->uuid('source_id')->nullable();
            $table->string('description', 300);
            $table->string('status', 16)->default('posted');
            $table->decimal('total_debit', 14, 2);
            $table->decimal('total_credit', 14, 2);
            $table->uuid('posted_by');
            $table->string('posted_by_name', 150);
            $table->timestampTz('posted_at');
            $table->uuid('reversed_entry_id')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'entry_number']);
            $table->index(['tenant_id', 'entry_date']);
        });
        DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_status_check CHECK (status IN ('posted','reversed'))");
        DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_balanced_check CHECK (total_debit > 0 AND total_debit = total_credit)');

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUuid('gl_account_id')->constrained('gl_accounts')->restrictOnDelete();
            $table->decimal('debit_amount', 14, 2)->default('0.00');
            $table->decimal('credit_amount', 14, 2)->default('0.00');
            $table->string('memo', 240)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'journal_entry_id']);
            $table->index(['tenant_id', 'gl_account_id']);
        });
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_amounts_check CHECK (debit_amount >= 0 AND credit_amount >= 0 AND NOT (debit_amount > 0 AND credit_amount > 0) AND (debit_amount > 0 OR credit_amount > 0))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_journal_line_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'posted general ledger journal lines are immutable; post a reversing journal entry instead';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journal_lines_immutable
            BEFORE UPDATE OR DELETE ON journal_lines
            FOR EACH ROW EXECUTE FUNCTION prevent_journal_line_mutation();
        SQL);

        foreach (self::RLS_TABLES as $tbl) {
            DB::statement("ALTER TABLE {$tbl} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$tbl} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY {$tbl}_tenant_isolation ON {$tbl} USING (current_setting('app.is_platform_admin', true) = 'true' OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')) WITH CHECK (current_setting('app.is_platform_admin', true) = 'true' OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS journal_lines_immutable ON journal_lines; DROP FUNCTION IF EXISTS prevent_journal_line_mutation();');
        foreach (array_reverse(self::RLS_TABLES) as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
