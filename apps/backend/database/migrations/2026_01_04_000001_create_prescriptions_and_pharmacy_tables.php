<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'medications',
        'medication_batches',
        'prescriptions',
        'prescription_items',
        'pharmacy_dispenses',
    ];

    public function up(): void
    {
        Schema::create('medications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('generic_name', 160);
            $table->string('brand_name', 160)->nullable();
            $table->string('dosage_form', 24)->default('tablet');
            $table->string('strength', 60);
            $table->decimal('unit_price', 14, 2)->default('0.00');
            $table->char('currency', 3)->default('USD');
            $table->boolean('requires_prescription')->default(true);
            $table->boolean('is_controlled_substance')->default(false);
            $table->unsignedInteger('reorder_level')->default(25);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'generic_name']);
        });
        DB::statement('ALTER TABLE medications ADD CONSTRAINT medications_price_non_neg CHECK (unit_price >= 0)');
        DB::statement("ALTER TABLE medications ADD CONSTRAINT medications_form_check CHECK (dosage_form IN ('tablet','capsule','syrup','injection','inhaler','ointment','drops','iv_fluid'))");

        Schema::create('medication_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('medication_id')->constrained('medications')->restrictOnDelete();
            $table->string('batch_number', 60);
            $table->date('expiry_date');
            $table->unsignedInteger('quantity_received');
            $table->unsignedInteger('quantity_available');
            $table->decimal('unit_cost', 14, 2)->default('0.00');
            $table->timestampTz('received_at');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'branch_id', 'medication_id', 'batch_number'], 'med_batches_unique');
            $table->index(['tenant_id', 'medication_id', 'expiry_date']);
        });
        DB::statement('ALTER TABLE medication_batches ADD CONSTRAINT med_batches_qty_non_neg CHECK (quantity_available >= 0)');
        DB::statement('ALTER TABLE medication_batches ADD CONSTRAINT med_batches_cost_non_neg CHECK (unit_cost >= 0)');

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('prescriber_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->string('prescription_number', 40);
            $table->string('status', 28)->default('draft');
            $table->boolean('allergy_acknowledged')->default(false);
            $table->text('clinical_notes')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'prescription_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE prescriptions ADD CONSTRAINT prescriptions_status_check CHECK (status IN ('draft','signed','partially_dispensed','dispensed','cancelled'))");

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('prescription_id')->constrained('prescriptions')->restrictOnDelete();
            $table->foreignUuid('medication_id')->constrained('medications')->restrictOnDelete();
            $table->string('medication_name', 180);
            $table->string('dose', 80);
            $table->string('route', 24)->default('oral');
            $table->string('frequency', 80);
            $table->unsignedInteger('duration_days')->default(5);
            $table->unsignedInteger('quantity_prescribed');
            $table->unsignedInteger('quantity_dispensed')->default(0);
            $table->text('instructions')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'prescription_id']);
        });
        DB::statement('ALTER TABLE prescription_items ADD CONSTRAINT rx_items_qty_check CHECK (quantity_prescribed > 0 AND quantity_dispensed >= 0)');

        Schema::create('pharmacy_dispenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('prescription_id')->constrained('prescriptions')->restrictOnDelete();
            $table->foreignUuid('prescription_item_id')->constrained('prescription_items')->restrictOnDelete();
            $table->foreignUuid('medication_batch_id')->constrained('medication_batches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('dispense_number', 40);
            $table->unsignedInteger('quantity_dispensed');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->char('currency', 3)->default('USD');
            $table->uuid('dispensed_by');
            $table->string('dispensed_by_name', 150);
            $table->timestampTz('dispensed_at');
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'dispense_number']);
            $table->index(['tenant_id', 'prescription_id']);
        });
        DB::statement('ALTER TABLE pharmacy_dispenses ADD CONSTRAINT dispense_qty_pos CHECK (quantity_dispensed > 0)');
        DB::statement('ALTER TABLE pharmacy_dispenses ADD CONSTRAINT dispense_amt_non_neg CHECK (unit_price >= 0 AND total_amount >= 0)');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_pharmacy_dispense_mutation() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'pharmacy_dispenses ledger is append-only (% rejected)', TG_OP
    USING ERRCODE = 'insufficient_privilege';
END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER pharmacy_dispenses_immutable BEFORE UPDATE OR DELETE ON pharmacy_dispenses FOR EACH ROW EXECUTE FUNCTION prevent_pharmacy_dispense_mutation()');

        foreach (self::RLS_TABLES as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::RLS_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_pharmacy_dispense_mutation()');
    }

    private function enableTenantRls(string $table): void
    {
        $pred = "current_setting('app.is_platform_admin', true) = 'true' "
            ."OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')";
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY {$table}_tenant_isolation ON {$table} USING ({$pred}) WITH CHECK ({$pred})");
    }
};
