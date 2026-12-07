<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'wards',
        'rooms',
        'beds',
        'admissions',
        'bed_transfers',
        'ipd_progress_notes',
    ];

    public function up(): void
    {
        Schema::create('wards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 140);
            $table->string('ward_type', 24)->default('general');
            $table->string('floor', 40)->nullable();
            $table->string('nursing_station_phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'branch_id']);
        });
        DB::statement("ALTER TABLE wards ADD CONSTRAINT wards_type_check CHECK (ward_type IN ('general','semi_private','private','icu','nicu','maternity','emergency','isolation'))");

        Schema::create('rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('ward_id')->constrained('wards')->restrictOnDelete();
            $table->string('room_number', 32);
            $table->string('room_type', 24)->default('standard');
            $table->decimal('daily_rate', 14, 2)->default('0.00');
            $table->char('currency', 3)->default('USD');
            $table->string('gender_restriction', 16)->default('any');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'ward_id', 'room_number']);
        });
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_rate_non_neg CHECK (daily_rate >= 0)');
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_type_check CHECK (room_type IN ('standard','private','isolation','icu_bay','delivery_suite'))");
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_gender_check CHECK (gender_restriction IN ('any','male','female'))");

        Schema::create('beds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('ward_id')->constrained('wards')->restrictOnDelete();
            $table->foreignUuid('room_id')->constrained('rooms')->restrictOnDelete();
            $table->string('bed_number', 32);
            $table->string('bed_type', 24)->default('standard');
            $table->string('status', 24)->default('available');
            $table->boolean('has_oxygen')->default(true);
            $table->boolean('has_monitor')->default(false);
            $table->uuid('current_admission_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'ward_id', 'bed_number']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE beds ADD CONSTRAINT beds_type_check CHECK (bed_type IN ('standard','electric','icu_ventilator','pediatric','bariatric','bassinet'))");
        DB::statement("ALTER TABLE beds ADD CONSTRAINT beds_status_check CHECK (status IN ('available','reserved','occupied','cleaning','maintenance','out_of_service'))");

        Schema::create('admissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('attending_doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained('encounters')->restrictOnDelete();
            $table->string('admission_number', 40);
            $table->string('admission_type', 24)->default('elective');
            $table->string('status', 32)->default('requested');
            $table->foreignUuid('current_ward_id')->nullable()->constrained('wards')->restrictOnDelete();
            $table->foreignUuid('current_bed_id')->nullable()->constrained('beds')->restrictOnDelete();
            $table->text('admission_reason');
            $table->text('provisional_diagnosis')->nullable();
            $table->smallInteger('estimated_los_days')->nullable();
            $table->string('discharge_type', 32)->nullable();
            $table->text('discharge_summary')->nullable();
            $table->text('discharge_instructions')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('requested_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('admitted_at')->nullable();
            $table->timestampTz('discharge_requested_at')->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampTz('discharged_at')->nullable();
            $table->uuid('discharged_by')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'admission_number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE admissions ADD CONSTRAINT admissions_type_check CHECK (admission_type IN ('elective','emergency','maternity','transfer_in','icu_direct'))");
        DB::statement("ALTER TABLE admissions ADD CONSTRAINT admissions_status_check CHECK (status IN ('requested','approved','admitted','transferred','discharge_requested','cleared','discharged','against_medical_advice','cancelled'))");
        DB::statement("ALTER TABLE admissions ADD CONSTRAINT admissions_discharge_type_check CHECK (discharge_type IS NULL OR discharge_type IN ('normal','against_medical_advice','referred','deceased'))");
        DB::statement('ALTER TABLE beds ADD CONSTRAINT beds_current_admission_fk FOREIGN KEY (current_admission_id) REFERENCES admissions(id) ON DELETE RESTRICT');
        DB::statement("CREATE UNIQUE INDEX admissions_active_bed_unique ON admissions (tenant_id, current_bed_id) WHERE status IN ('admitted','transferred','discharge_requested','cleared') AND current_bed_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX admissions_active_patient_unique ON admissions (tenant_id, patient_id) WHERE status IN ('admitted','transferred','discharge_requested','cleared')");

        Schema::create('bed_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('from_bed_id')->nullable()->constrained('beds')->restrictOnDelete();
            $table->foreignUuid('to_bed_id')->nullable()->constrained('beds')->restrictOnDelete();
            $table->string('movement_type', 24);
            $table->string('reason', 300)->nullable();
            $table->uuid('transferred_by')->nullable();
            $table->string('transferred_by_name', 150);
            $table->timestampTz('transferred_at');
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id', 'transferred_at']);
        });
        DB::statement("ALTER TABLE bed_transfers ADD CONSTRAINT bed_transfers_movement_check CHECK (movement_type IN ('admit','transfer','discharge'))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_bed_transfer_mutation() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'bed_transfers history is append-only (% rejected)', TG_OP
    USING ERRCODE = 'insufficient_privilege';
END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER bed_transfers_immutable BEFORE UPDATE OR DELETE ON bed_transfers FOR EACH ROW EXECUTE FUNCTION prevent_bed_transfer_mutation()');

        Schema::create('ipd_progress_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->uuid('parent_note_id')->nullable();
            $table->string('note_type', 24)->default('ward_round');
            $table->unsignedInteger('version')->default(1);
            $table->text('clinical_findings')->nullable();
            $table->text('care_plan')->nullable();
            $table->text('amendment_reason')->nullable();
            $table->string('status', 20)->default('draft');
            $table->uuid('author_id');
            $table->string('author_name', 150);
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('signed_by')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id', 'version']);
        });
        DB::statement('ALTER TABLE ipd_progress_notes ADD CONSTRAINT ipd_notes_parent_fk FOREIGN KEY (parent_note_id) REFERENCES ipd_progress_notes(id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE ipd_progress_notes ADD CONSTRAINT ipd_notes_type_check CHECK (note_type IN ('ward_round','progress','discharge_summary','amendment'))");
        DB::statement("ALTER TABLE ipd_progress_notes ADD CONSTRAINT ipd_notes_status_check CHECK (status IN ('draft','signed'))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION prevent_signed_ipd_note_mutation() RETURNS trigger AS $$
BEGIN
  IF OLD.status = 'signed' THEN
    RAISE EXCEPTION 'signed ipd progress notes are immutable (% rejected); create a versioned amendment instead', TG_OP
      USING ERRCODE = 'insufficient_privilege';
  END IF;
  RETURN NEW;
END
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('CREATE TRIGGER ipd_notes_signed_immutable BEFORE UPDATE OR DELETE ON ipd_progress_notes FOR EACH ROW EXECUTE FUNCTION prevent_signed_ipd_note_mutation()');

        foreach (self::RLS_TABLES as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('beds')) {
            DB::statement('ALTER TABLE beds DROP CONSTRAINT IF EXISTS beds_current_admission_fk');
        }
        foreach (array_reverse(self::RLS_TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_signed_ipd_note_mutation()');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_bed_transfer_mutation()');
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
