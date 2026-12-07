<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'encounters',
        'clinical_notes',
        'vital_signs',
        'patient_allergies',
        'patient_problems',
        'patient_medical_histories',
        'encounter_orders',
    ];

    public function up(): void
    {
        Schema::create('encounters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('appointment_id')->nullable()->constrained('appointments')->restrictOnDelete();
            $table->foreignUuid('queue_entry_id')->nullable()->constrained('queue_entries')->restrictOnDelete();
            $table->string('encounter_number', 40);
            $table->string('encounter_type', 24)->default('opd');
            $table->string('status', 24)->default('in_progress');
            $table->text('chief_complaint')->nullable();
            $table->text('history_of_present_illness')->nullable();
            $table->text('physical_exam')->nullable();
            $table->text('treatment_plan')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'encounter_number']);
            $table->index(['tenant_id', 'patient_id', 'started_at']);
            $table->index(['tenant_id', 'doctor_id', 'status']);
        });
        DB::statement("ALTER TABLE encounters ADD CONSTRAINT encounters_type_check CHECK (encounter_type IN ('opd','follow_up','emergency','telemedicine'))");
        DB::statement("ALTER TABLE encounters ADD CONSTRAINT encounters_status_check CHECK (status IN ('in_progress','completed','signed','cancelled'))");

        Schema::create('clinical_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->constrained('encounters')->restrictOnDelete();
            $table->uuid('parent_note_id')->nullable();
            $table->string('note_type', 24)->default('soap');
            $table->unsignedInteger('version')->default(1);
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->text('amendment_reason')->nullable();
            $table->string('status', 20)->default('draft');
            $table->uuid('author_id');
            $table->string('author_name', 150);
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'encounter_id', 'version']);
        });
        DB::statement('ALTER TABLE clinical_notes ADD CONSTRAINT clinical_notes_parent_fk FOREIGN KEY (parent_note_id) REFERENCES clinical_notes(id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE clinical_notes ADD CONSTRAINT clinical_notes_type_check CHECK (note_type IN ('soap','progress','referral','procedure','amendment'))");
        DB::statement("ALTER TABLE clinical_notes ADD CONSTRAINT clinical_notes_status_check CHECK (status IN ('draft','signed'))");

        // Signed clinical notes are strictly immutable at the database layer.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_signed_clinical_note_mutation() RETURNS trigger AS $$
BEGIN
  IF OLD.status = 'signed' THEN
    RAISE EXCEPTION 'signed clinical notes are immutable (% rejected); create a versioned amendment instead', TG_OP
      USING ERRCODE = 'insufficient_privilege';
  END IF;
  RETURN NEW;
END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER clinical_notes_signed_immutable BEFORE UPDATE OR DELETE ON clinical_notes FOR EACH ROW EXECUTE FUNCTION prevent_signed_clinical_note_mutation()');

        Schema::create('vital_signs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->uuid('recorded_by');
            $table->string('recorded_by_name', 150);
            $table->timestampTz('recorded_at');
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedSmallInteger('systolic_bp')->nullable();
            $table->unsignedSmallInteger('diastolic_bp')->nullable();
            $table->unsignedSmallInteger('heart_rate_bpm')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->decimal('spo2_percent', 4, 1)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->unsignedSmallInteger('pain_score')->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('notes', 500)->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id', 'recorded_at']);
        });
        DB::statement("ALTER TABLE vital_signs ADD CONSTRAINT vital_signs_pain_check CHECK (pain_score IS NULL OR (pain_score >= 0 AND pain_score <= 10))");
        DB::statement("ALTER TABLE vital_signs ADD CONSTRAINT vital_signs_source_check CHECK (source IN ('manual','device'))");

        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('allergen', 160);
            $table->string('category', 24)->default('medication');
            $table->string('reaction', 255)->nullable();
            $table->string('severity', 24)->default('moderate');
            $table->string('status', 20)->default('active');
            $table->uuid('recorded_by');
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id', 'status']);
        });
        DB::statement("ALTER TABLE patient_allergies ADD CONSTRAINT allergies_category_check CHECK (category IN ('medication','food','environmental','other'))");
        DB::statement("ALTER TABLE patient_allergies ADD CONSTRAINT allergies_severity_check CHECK (severity IN ('mild','moderate','severe','life_threatening'))");
        DB::statement("ALTER TABLE patient_allergies ADD CONSTRAINT allergies_status_check CHECK (status IN ('active','inactive','resolved'))");

        Schema::create('patient_problems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->string('coding_system', 32)->nullable();
            $table->string('code', 32)->nullable();
            $table->string('description', 300);
            $table->string('diagnosis_type', 24)->default('primary');
            $table->string('clinical_status', 24)->default('active');
            $table->date('onset_date')->nullable();
            $table->uuid('recorded_by');
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id', 'clinical_status']);
        });
        DB::statement("ALTER TABLE patient_problems ADD CONSTRAINT problems_diag_type_check CHECK (diagnosis_type IN ('primary','secondary','chronic','working'))");
        DB::statement("ALTER TABLE patient_problems ADD CONSTRAINT problems_status_check CHECK (clinical_status IN ('active','resolved','ruled_out'))");

        Schema::create('patient_medical_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('history_type', 24);
            $table->string('title', 200);
            $table->text('details')->nullable();
            $table->date('event_date')->nullable();
            $table->string('status', 20)->default('historical');
            $table->uuid('recorded_by');
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id', 'history_type']);
        });
        DB::statement("ALTER TABLE patient_medical_histories ADD CONSTRAINT med_hist_type_check CHECK (history_type IN ('medication','immunization','surgical','family','social'))");
        DB::statement("ALTER TABLE patient_medical_histories ADD CONSTRAINT med_hist_status_check CHECK (status IN ('active','completed','historical'))");

        Schema::create('encounter_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->constrained('encounters')->restrictOnDelete();
            $table->string('order_type', 24);
            $table->string('summary', 255);
            $table->text('instructions')->nullable();
            $table->string('priority', 16)->default('routine');
            $table->string('status', 20)->default('ordered');
            $table->uuid('ordered_by');
            $table->string('ordered_by_name', 150);
            $table->timestampsTz();
            $table->index(['tenant_id', 'encounter_id']);
        });
        DB::statement("ALTER TABLE encounter_orders ADD CONSTRAINT orders_type_check CHECK (order_type IN ('prescription','laboratory','radiology','referral','procedure'))");
        DB::statement("ALTER TABLE encounter_orders ADD CONSTRAINT orders_priority_check CHECK (priority IN ('routine','urgent','stat'))");
        DB::statement("ALTER TABLE encounter_orders ADD CONSTRAINT orders_status_check CHECK (status IN ('ordered','completed','cancelled'))");

        foreach (self::RLS_TABLES as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::RLS_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_signed_clinical_note_mutation()');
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
