<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'medication_administrations',
        'nursing_care_entries',
        'emergency_visits',
    ];

    public function up(): void
    {
        Schema::create('medication_administrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('medication_name', 180);
            $table->string('dose', 80);
            $table->string('route', 24)->default('oral');
            $table->string('frequency', 80);
            $table->timestampTz('scheduled_for');
            $table->string('status', 24)->default('scheduled');
            $table->timestampTz('administered_at')->nullable();
            $table->uuid('administered_by')->nullable();
            $table->string('administered_by_name', 150)->nullable();
            $table->text('hold_or_refusal_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('ordered_by_name', 150);
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id', 'scheduled_for']);
        });
        DB::statement("ALTER TABLE medication_administrations ADD CONSTRAINT mar_route_check CHECK (route IN ('oral','iv','im','sc','inhalation','topical','other'))");
        DB::statement("ALTER TABLE medication_administrations ADD CONSTRAINT mar_status_check CHECK (status IN ('scheduled','administered','held','refused','omitted'))");

        Schema::create('nursing_care_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('admission_id')->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('entry_type', 28);
            $table->string('shift', 16)->nullable();
            $table->unsignedInteger('intake_ml')->nullable();
            $table->unsignedInteger('output_ml')->nullable();
            $table->string('fluid_type', 80)->nullable();
            $table->string('summary', 200);
            $table->text('details')->nullable();
            $table->string('outgoing_nurse_name', 150)->nullable();
            $table->string('incoming_nurse_name', 150)->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->string('acknowledged_by_name', 150)->nullable();
            $table->uuid('recorded_by');
            $table->string('recorded_by_name', 150);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();

            $table->index(['tenant_id', 'admission_id', 'recorded_at']);
        });
        DB::statement("ALTER TABLE nursing_care_entries ADD CONSTRAINT nursing_care_type_check CHECK (entry_type IN ('care_plan','shift_handover','intake_output','nursing_assessment'))");
        DB::statement("ALTER TABLE nursing_care_entries ADD CONSTRAINT nursing_care_shift_check CHECK (shift IS NULL OR shift IN ('morning','evening','night'))");

        Schema::create('emergency_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('attending_doctor_id')->nullable()->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('linked_admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->string('ed_number', 40);
            $table->string('arrival_mode', 24)->default('walk_in');
            $table->unsignedTinyInteger('acuity_level');
            $table->text('chief_complaint');
            $table->text('triage_notes')->nullable();
            $table->string('bay_label', 40)->nullable();
            $table->string('status', 32)->default('triaged');
            $table->text('disposition_notes')->nullable();
            $table->string('triaged_by_name', 150);
            $table->timestampTz('arrived_at');
            $table->timestampTz('triaged_at');
            $table->timestampTz('disposition_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'ed_number']);
            $table->index(['tenant_id', 'status', 'acuity_level']);
        });
        DB::statement('ALTER TABLE emergency_visits ADD CONSTRAINT ed_acuity_check CHECK (acuity_level BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE emergency_visits ADD CONSTRAINT ed_arrival_mode_check CHECK (arrival_mode IN ('walk_in','ambulance','police','referral','air_transport'))");
        DB::statement("ALTER TABLE emergency_visits ADD CONSTRAINT ed_status_check CHECK (status IN ('triaged','in_treatment','observation','admitted_to_ipd','discharged','transferred_out','left_without_being_seen','deceased'))");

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
