<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = ['doctors', 'doctor_schedules', 'doctor_leaves'];

    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('primary_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignUuid('specialty_id')->nullable()->constrained('specialties')->restrictOnDelete();
            $table->string('doctor_code', 32);
            $table->string('title', 20)->default('Dr.');
            $table->string('full_name', 160);
            $table->string('license_number', 80);
            $table->string('license_authority', 120)->nullable();
            $table->string('credential_status', 20)->default('verified');
            $table->jsonb('qualifications')->default('[]');
            $table->decimal('consultation_fee', 14, 2)->default(0);
            $table->decimal('follow_up_fee', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('default_slot_minutes')->default(20);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'doctor_code']);
            $table->index(['tenant_id', 'primary_branch_id', 'is_active']);
        });
        DB::statement("ALTER TABLE doctors ADD CONSTRAINT doctors_credential_check CHECK (credential_status IN ('pending','verified','expired','suspended'))");
        DB::statement('ALTER TABLE doctors ADD CONSTRAINT doctors_fees_nonneg CHECK (consultation_fee >= 0 AND follow_up_fee >= 0)');
        DB::statement('ALTER TABLE doctors ADD CONSTRAINT doctors_slot_range CHECK (default_slot_minutes >= 5 AND default_slot_minutes <= 180)');

        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('day_of_week');
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->unsignedSmallInteger('slot_duration_minutes')->default(20);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['tenant_id', 'doctor_id', 'day_of_week']);
        });
        DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT doctor_schedules_dow_check CHECK (day_of_week >= 0 AND day_of_week <= 6)');

        Schema::create('doctor_leaves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 255)->nullable();
            $table->string('status', 20)->default('approved');
            $table->timestampsTz();
            $table->index(['tenant_id', 'doctor_id', 'starts_at']);
        });
        DB::statement("ALTER TABLE doctor_leaves ADD CONSTRAINT doctor_leaves_status_check CHECK (status IN ('approved','cancelled'))");
        DB::statement('ALTER TABLE doctor_leaves ADD CONSTRAINT doctor_leaves_range_check CHECK (ends_at > starts_at)');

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
