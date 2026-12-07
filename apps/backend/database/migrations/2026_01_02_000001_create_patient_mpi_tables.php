<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'patients',
        'patient_emergency_contacts',
        'patient_insurances',
        'patient_consents',
        'patient_access_logs',
    ];

    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('home_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('patient_code', 40);
            $table->string('mrn', 40);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->date('date_of_birth');
            $table->string('sex', 16)->default('unknown');
            $table->string('gender_identity', 60)->nullable();
            $table->string('blood_group', 12)->nullable();
            $table->string('marital_status', 32)->nullable();
            $table->string('phone', 40);
            $table->string('secondary_phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('national_id_type', 40)->nullable();
            $table->string('national_id_number', 64)->nullable();
            $table->jsonb('address')->default('{}');
            $table->string('photo_url', 500)->nullable();
            $table->string('preferred_language', 16)->default('en');
            $table->string('status', 20)->default('active');
            $table->uuid('merged_into_patient_id')->nullable();
            $table->timestampTz('merged_at')->nullable();
            $table->uuid('merged_by')->nullable();
            $table->boolean('is_temporary')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'patient_code']);
            $table->unique(['tenant_id', 'mrn']);
            $table->index(['tenant_id', 'last_name', 'first_name']);
            $table->index(['tenant_id', 'phone']);
        });

        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_merged_fk FOREIGN KEY (merged_into_patient_id) REFERENCES patients(id) ON DELETE RESTRICT");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_sex_check CHECK (sex IN ('male','female','intersex','unknown'))");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_blood_group_check CHECK (blood_group IS NULL OR blood_group IN ('A+','A-','B+','B-','AB+','AB-','O+','O-','unknown'))");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_status_check CHECK (status IN ('active','inactive','deceased','merged'))");

        Schema::create('patient_emergency_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 60);
            $table->string('phone', 40);
            $table->string('email', 180)->nullable();
            $table->boolean('is_guardian')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('patient_insurances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('payer_name', 160);
            $table->string('plan_name', 120)->nullable();
            $table->string('policy_number', 80);
            $table->string('group_number', 80)->nullable();
            $table->string('member_id', 80)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('patient_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('consent_type', 32);
            $table->string('status', 20)->default('granted');
            $table->timestampTz('granted_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->uuid('recorded_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement("ALTER TABLE patient_consents ADD CONSTRAINT patient_consents_type_check CHECK (consent_type IN ('treatment','data_sharing','telemedicine','research','portal_access'))");
        DB::statement("ALTER TABLE patient_consents ADD CONSTRAINT patient_consents_status_check CHECK (status IN ('granted','revoked','expired'))");

        Schema::create('patient_access_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_name', 150);
            $table->string('action', 64);
            $table->string('context', 180)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestampTz('accessed_at');
            $table->index(['tenant_id', 'patient_id', 'accessed_at']);
        });

        DB::unprepared('CREATE TRIGGER patient_access_logs_immutable BEFORE UPDATE OR DELETE ON patient_access_logs FOR EACH ROW EXECUTE FUNCTION prevent_audit_log_mutation()');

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
