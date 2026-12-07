<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'invoices',
        'invoice_items',
        'payments',
    ];

    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->string('invoice_number', 40);
            $table->string('status', 24)->default('draft');
            $table->char('currency', 3)->default('USD');
            $table->decimal('subtotal_amount', 14, 2)->default('0.00');
            $table->decimal('discount_amount', 14, 2)->default('0.00');
            $table->decimal('tax_amount', 14, 2)->default('0.00');
            $table->decimal('total_amount', 14, 2)->default('0.00');
            $table->decimal('paid_amount', 14, 2)->default('0.00');
            $table->decimal('balance_amount', 14, 2)->default('0.00');
            $table->timestampTz('issued_at')->nullable();
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'invoice_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('draft','issued','partially_paid','paid','void','refunded'))");
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_amounts_non_neg CHECK (subtotal_amount >= 0 AND discount_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0 AND paid_amount >= 0 AND balance_amount >= 0)');

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignUuid('service_catalog_item_id')->nullable()->constrained('service_catalog_items')->restrictOnDelete();
            $table->string('item_type', 24)->default('other');
            $table->string('description', 240);
            $table->decimal('quantity', 10, 2)->default('1.00');
            $table->decimal('unit_price', 14, 2)->default('0.00');
            $table->decimal('tax_rate', 5, 2)->default('0.00');
            $table->decimal('tax_amount', 14, 2)->default('0.00');
            $table->decimal('line_total', 14, 2)->default('0.00');
            $table->timestampsTz();

            $table->index(['tenant_id', 'invoice_id']);
        });
        DB::statement("ALTER TABLE invoice_items ADD CONSTRAINT invoice_items_type_check CHECK (item_type IN ('consultation','procedure','laboratory','radiology','pharmacy','room','blood_bank','package','other'))");
        DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT invoice_items_amounts_check CHECK (quantity > 0 AND unit_price >= 0 AND tax_rate >= 0 AND tax_amount >= 0 AND line_total >= 0)');

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('receipt_number', 40);
            $table->string('payment_type', 16)->default('payment');
            $table->string('payment_method', 24);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('USD');
            $table->string('reference_number', 100)->nullable();
            $table->timestampTz('paid_at');
            $table->uuid('received_by');
            $table->string('received_by_name', 150);
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'receipt_number']);
            $table->index(['tenant_id', 'invoice_id']);
            $table->index(['tenant_id', 'paid_at']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_type_check CHECK (payment_type IN ('payment','refund'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (payment_method IN ('cash','card','bank_transfer','insurance','mobile_money','cheque'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_pos CHECK (amount > 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_payment_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'payments are append-only immutable financial records; issue a refund entry instead';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_immutable
            BEFORE UPDATE OR DELETE ON payments
            FOR EACH ROW EXECUTE FUNCTION prevent_payment_mutation();
        SQL);

        foreach (self::RLS_TABLES as $tbl) {
            DB::statement("ALTER TABLE {$tbl} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$tbl} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY {$tbl}_tenant_isolation ON {$tbl} USING (current_setting('app.is_platform_admin', true) = 'true' OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')) WITH CHECK (current_setting('app.is_platform_admin', true) = 'true' OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS payments_immutable ON payments; DROP FUNCTION IF EXISTS prevent_payment_mutation();');
        foreach (array_reverse(self::RLS_TABLES) as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
