<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'lab_tests',
        'lab_orders',
        'radiology_orders',
    ];

    public function up(): void
    {
        Schema::create('lab_tests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('category', 32)->default('biochemistry');
            $table->string('specimen_type', 24)->default('blood');
            $table->string('unit', 32)->nullable();
            $table->string('reference_range', 120)->nullable();
            $table->decimal('price', 14, 2)->default('0.00');
            $table->char('currency', 3)->default('USD');
            $table->unsignedSmallInteger('turnaround_hours')->default(4);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement('ALTER TABLE lab_tests ADD CONSTRAINT lab_tests_price_non_neg CHECK (price >= 0)');
        DB::statement("ALTER TABLE lab_tests ADD CONSTRAINT lab_tests_category_check CHECK (category IN ('hematology','biochemistry','microbiology','immunology','pathology','urinalysis'))");
        DB::statement("ALTER TABLE lab_tests ADD CONSTRAINT lab_tests_specimen_check CHECK (specimen_type IN ('blood','serum','urine','swab','tissue','csf'))");

        Schema::create('lab_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('ordered_by_doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('lab_test_id')->constrained('lab_tests')->restrictOnDelete();
            $table->string('order_number', 40);
            $table->string('priority', 16)->default('routine');
            $table->string('status', 24)->default('ordered');
            $table->string('specimen_barcode', 64)->nullable();
            $table->timestampTz('collected_at')->nullable();
            $table->string('collected_by_name', 150)->nullable();
            $table->string('result_value', 160)->nullable();
            $table->string('result_unit', 32)->nullable();
            $table->string('reference_range', 120)->nullable();
            $table->string('abnormal_flag', 16)->nullable();
            $table->text('result_notes')->nullable();
            $table->timestampTz('entered_at')->nullable();
            $table->string('entered_by_name', 150)->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->uuid('verified_by')->nullable();
            $table->string('verified_by_name', 150)->nullable();
            $table->timestampTz('critical_acknowledged_at')->nullable();
            $table->string('critical_acknowledged_by_name', 150)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'order_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE lab_orders ADD CONSTRAINT lab_orders_priority_check CHECK (priority IN ('routine','urgent','stat'))");
        DB::statement("ALTER TABLE lab_orders ADD CONSTRAINT lab_orders_status_check CHECK (status IN ('ordered','sample_collected','in_analysis','result_entered','verified','cancelled'))");
        DB::statement("ALTER TABLE lab_orders ADD CONSTRAINT lab_orders_flag_check CHECK (abnormal_flag IS NULL OR abnormal_flag IN ('normal','low','high','critical'))");

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_verified_lab_order_mutation() RETURNS trigger AS $$
BEGIN
  IF TG_OP = 'DELETE' AND OLD.status = 'verified' THEN
    RAISE EXCEPTION 'verified lab orders cannot be deleted' USING ERRCODE = 'insufficient_privilege';
  END IF;
  IF TG_OP = 'UPDATE' AND OLD.status = 'verified' THEN
    IF NEW.result_value IS DISTINCT FROM OLD.result_value
       OR NEW.status IS DISTINCT FROM OLD.status
       OR NEW.abnormal_flag IS DISTINCT FROM OLD.abnormal_flag THEN
      RAISE EXCEPTION 'verified lab results are immutable (% rejected)', TG_OP
        USING ERRCODE = 'insufficient_privilege';
    END IF;
  END IF;
  RETURN NEW;
END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER lab_orders_verified_immutable BEFORE UPDATE OR DELETE ON lab_orders FOR EACH ROW EXECUTE FUNCTION prevent_verified_lab_order_mutation()');

        Schema::create('radiology_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('ordered_by_doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->string('order_number', 40);
            $table->string('modality', 24);
            $table->string('study_name', 180);
            $table->text('clinical_indication');
            $table->string('priority', 16)->default('routine');
            $table->string('status', 24)->default('ordered');
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('performed_at')->nullable();
            $table->string('study_instance_uid', 120)->nullable();
            $table->text('findings')->nullable();
            $table->text('impression')->nullable();
            $table->string('reported_by_name', 150)->nullable();
            $table->uuid('verified_by')->nullable();
            $table->string('verified_by_name', 150)->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'order_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE radiology_orders ADD CONSTRAINT rad_modality_check CHECK (modality IN ('xray','ct','mri','ultrasound','mammography','fluoroscopy'))");
        DB::statement("ALTER TABLE radiology_orders ADD CONSTRAINT rad_priority_check CHECK (priority IN ('routine','urgent','stat'))");
        DB::statement("ALTER TABLE radiology_orders ADD CONSTRAINT rad_status_check CHECK (status IN ('ordered','scheduled','in_progress','reported','verified','cancelled'))");

        foreach (self::RLS_TABLES as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::RLS_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_verified_lab_order_mutation()');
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
