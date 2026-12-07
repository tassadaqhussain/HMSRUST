<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'operation_theatres',
        'surgeries',
        'icu_device_bindings',
        'icu_observations',
        'maternity_records',
        'newborn_records',
    ];

    public function up(): void
    {
        Schema::create('operation_theatres', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 140);
            $table->string('theatre_type', 24)->default('major');
            $table->string('status', 24)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE operation_theatres ADD CONSTRAINT ot_type_check CHECK (theatre_type IN ('major','minor','cardiac','orthopedic','neuro','obstetric','emergency'))");
        DB::statement("ALTER TABLE operation_theatres ADD CONSTRAINT ot_status_check CHECK (status IN ('available','in_surgery','cleaning','maintenance'))");

        Schema::create('surgeries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('operation_theatre_id')->constrained('operation_theatres')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('lead_surgeon_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('anesthetist_id')->nullable()->constrained('doctors')->restrictOnDelete();
            $table->string('surgery_number', 40);
            $table->string('procedure_name', 200);
            $table->text('pre_op_diagnosis');
            $table->text('post_op_diagnosis')->nullable();
            $table->string('anesthesia_type', 24)->nullable();
            $table->string('priority', 20)->default('elective');
            $table->string('status', 24)->default('scheduled');
            $table->timestampTz('scheduled_start');
            $table->timestampTz('scheduled_end');
            $table->timestampTz('actual_start')->nullable();
            $table->timestampTz('actual_end')->nullable();
            $table->jsonb('who_checklist')->default('{}');
            $table->text('operative_notes')->nullable();
            $table->text('emergency_override_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'surgery_number']);
            $table->index(['tenant_id', 'operation_theatre_id', 'scheduled_start']);
        });
        DB::statement('ALTER TABLE surgeries ADD CONSTRAINT surgeries_window_check CHECK (scheduled_end > scheduled_start)');
        DB::statement("ALTER TABLE surgeries ADD CONSTRAINT surgeries_anesthesia_check CHECK (anesthesia_type IS NULL OR anesthesia_type IN ('general','regional','spinal','epidural','local','sedation'))");
        DB::statement("ALTER TABLE surgeries ADD CONSTRAINT surgeries_priority_check CHECK (priority IN ('elective','urgent','emergency'))");
        DB::statement("ALTER TABLE surgeries ADD CONSTRAINT surgeries_status_check CHECK (status IN ('scheduled','pre_op_ready','in_progress','recovery','completed','cancelled'))");

        Schema::create('icu_device_bindings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('bed_id')->constrained('beds')->restrictOnDelete();
            $table->string('device_code', 64);
            $table->string('device_type', 32);
            $table->string('connectivity_status', 20)->default('online');
            $table->timestampTz('last_heartbeat_at')->nullable();
            $table->timestampTz('bound_at');
            $table->timestampTz('unbound_at')->nullable();
            $table->string('bound_by_name', 150);
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id']);
        });
        DB::statement("ALTER TABLE icu_device_bindings ADD CONSTRAINT icu_device_type_check CHECK (device_type IN ('multipara_monitor','ventilator','infusion_pump','arterial_line'))");
        DB::statement("ALTER TABLE icu_device_bindings ADD CONSTRAINT icu_connectivity_check CHECK (connectivity_status IN ('online','stale','offline'))");
        DB::statement('CREATE UNIQUE INDEX icu_active_device_unique ON icu_device_bindings (tenant_id, device_code) WHERE unbound_at IS NULL');

        Schema::create('icu_observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('device_binding_id')->nullable()->constrained('icu_device_bindings')->restrictOnDelete();
            $table->string('device_code', 64)->nullable();
            $table->string('parameter_name', 80);
            $table->string('parameter_value', 60);
            $table->string('unit', 24);
            $table->boolean('is_critical')->default(false);
            $table->timestampTz('measured_at');
            $table->timestampTz('ingested_at');
            $table->string('recorded_by_name', 150);
            $table->uuid('acknowledged_by')->nullable();
            $table->string('acknowledged_by_name', 150)->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->string('acknowledgment_note', 300)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id', 'measured_at']);
        });

        Schema::create('maternity_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('mother_patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('obstetrician_id')->constrained('doctors')->restrictOnDelete();
            $table->string('maternity_number', 40);
            $table->unsignedSmallInteger('gravida')->default(1);
            $table->unsignedSmallInteger('para')->default(0);
            $table->date('lmp_date')->nullable();
            $table->date('edd_date')->nullable();
            $table->unsignedSmallInteger('gestational_weeks')->nullable();
            $table->string('risk_level', 16)->default('low');
            $table->string('status', 24)->default('antenatal');
            $table->string('delivery_mode', 32)->default('pending');
            $table->timestampTz('delivery_at')->nullable();
            $table->text('delivery_notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'maternity_number']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE maternity_records ADD CONSTRAINT maternity_risk_check CHECK (risk_level IN ('low','moderate','high'))");
        DB::statement("ALTER TABLE maternity_records ADD CONSTRAINT maternity_status_check CHECK (status IN ('antenatal','in_labor','delivered','postnatal','discharged'))");
        DB::statement("ALTER TABLE maternity_records ADD CONSTRAINT maternity_delivery_check CHECK (delivery_mode IN ('pending','spontaneous_vaginal','assisted_vaginal','cesarean_elective','cesarean_emergency'))");

        Schema::create('newborn_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('maternity_record_id')->constrained('maternity_records')->restrictOnDelete();
            $table->foreignUuid('mother_patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('baby_patient_id')->nullable()->constrained('patients')->restrictOnDelete();
            $table->unsignedSmallInteger('birth_order')->default(1);
            $table->string('sex', 16)->default('unknown');
            $table->timestampTz('delivered_at');
            $table->unsignedInteger('birth_weight_grams');
            $table->decimal('length_cm', 4, 1)->nullable();
            $table->decimal('head_circumference_cm', 4, 1)->nullable();
            $table->unsignedSmallInteger('apgar_1min')->nullable();
            $table->unsignedSmallInteger('apgar_5min')->nullable();
            $table->boolean('resuscitation_required')->default(false);
            $table->boolean('nicu_admission_required')->default(false);
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'maternity_record_id']);
        });
        DB::statement("ALTER TABLE newborn_records ADD CONSTRAINT newborn_sex_check CHECK (sex IN ('male','female','intersex','unknown'))");
        DB::statement('ALTER TABLE newborn_records ADD CONSTRAINT newborn_apgar1_check CHECK (apgar_1min IS NULL OR (apgar_1min >= 0 AND apgar_1min <= 10))');
        DB::statement('ALTER TABLE newborn_records ADD CONSTRAINT newborn_apgar5_check CHECK (apgar_5min IS NULL OR (apgar_5min >= 0 AND apgar_5min <= 10))');

        foreach (self::RLS_TABLES as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::RLS_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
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
