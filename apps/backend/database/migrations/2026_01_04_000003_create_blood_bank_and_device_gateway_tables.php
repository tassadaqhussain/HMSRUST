<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'blood_units',
        'blood_transfusions',
        'medical_devices',
        'device_ingestions',
    ];

    public function up(): void
    {
        Schema::create('blood_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('unit_number', 40);
            $table->string('blood_group', 8);
            $table->string('component_type', 24)->default('prbc');
            $table->unsignedSmallInteger('volume_ml')->default(350);
            $table->timestampTz('collected_at');
            $table->timestampTz('expires_at');
            $table->string('status', 24)->default('available');
            $table->boolean('screening_passed')->default(true);
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'unit_number']);
            $table->index(['tenant_id', 'blood_group', 'status']);
        });
        DB::statement("ALTER TABLE blood_units ADD CONSTRAINT blood_units_group_check CHECK (blood_group IN ('A+','A-','B+','B-','AB+','AB-','O+','O-'))");
        DB::statement("ALTER TABLE blood_units ADD CONSTRAINT blood_units_component_check CHECK (component_type IN ('whole_blood','prbc','ffp','platelets','cryoprecipitate'))");
        DB::statement("ALTER TABLE blood_units ADD CONSTRAINT blood_units_status_check CHECK (status IN ('available','reserved','cross_matched','transfused','discarded','quarantined'))");

        Schema::create('blood_transfusions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('blood_unit_id')->constrained('blood_units')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('admission_id')->nullable()->constrained('admissions')->restrictOnDelete();
            $table->foreignUuid('ordered_by_doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->string('request_number', 40);
            $table->string('cross_match_status', 20)->default('pending');
            $table->string('status', 24)->default('requested');
            $table->text('pre_transfusion_vitals')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->text('reaction_notes')->nullable();
            $table->string('performed_by_name', 150)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'request_number']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE blood_transfusions ADD CONSTRAINT bt_cross_match_check CHECK (cross_match_status IN ('pending','compatible','incompatible'))");
        DB::statement("ALTER TABLE blood_transfusions ADD CONSTRAINT bt_status_check CHECK (status IN ('requested','cross_matched','transfusing','completed','reaction_reported','cancelled'))");

        Schema::create('medical_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('device_code', 64);
            $table->string('name', 140);
            $table->string('category', 32);
            $table->string('protocol', 24);
            $table->string('manufacturer', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('endpoint_host', 160)->nullable();
            $table->string('connectivity_status', 20)->default('online');
            $table->timestampTz('last_heartbeat_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'device_code']);
        });
        DB::statement("ALTER TABLE medical_devices ADD CONSTRAINT med_devices_cat_check CHECK (category IN ('patient_monitor','lab_analyzer','ventilator','imaging_modality','infusion_pump'))");
        DB::statement("ALTER TABLE medical_devices ADD CONSTRAINT med_devices_proto_check CHECK (protocol IN ('hl7_mllp','fhir_r4','astm','dicom','serial_bridge'))");
        DB::statement("ALTER TABLE medical_devices ADD CONSTRAINT med_devices_conn_check CHECK (connectivity_status IN ('online','stale','offline'))");

        Schema::create('device_ingestions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('medical_device_id')->constrained('medical_devices')->restrictOnDelete();
            $table->foreignUuid('patient_id')->nullable()->constrained('patients')->restrictOnDelete();
            $table->string('protocol', 24);
            $table->string('message_type', 40);
            $table->string('external_message_id', 120)->nullable();
            $table->jsonb('payload_summary')->default('{}');
            $table->string('validation_status', 20)->default('accepted');
            $table->timestampTz('received_at');
            $table->timestampsTz();

            $table->index(['tenant_id', 'medical_device_id', 'received_at']);
        });
        DB::statement("ALTER TABLE device_ingestions ADD CONSTRAINT dev_ingest_status_check CHECK (validation_status IN ('accepted','rejected','duplicate'))");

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
