<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = ['appointments', 'appointment_waitlists', 'queue_entries'];

    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->string('appointment_number', 40);
            $table->string('appointment_type', 24)->default('consultation');
            $table->string('status', 24)->default('scheduled');
            $table->timestampTz('scheduled_start');
            $table->timestampTz('scheduled_end');
            $table->unsignedSmallInteger('duration_minutes')->default(20);
            $table->string('reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('booking_source', 20)->default('desk');
            $table->boolean('is_walk_in')->default(false);
            $table->uuid('recurrence_group_id')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'appointment_number']);
            $table->index(['tenant_id', 'doctor_id', 'scheduled_start']);
            $table->index(['tenant_id', 'patient_id', 'scheduled_start']);
        });
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_type_check CHECK (appointment_type IN ('consultation','follow_up','procedure','walk_in','telemedicine'))");
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_check CHECK (status IN ('scheduled','confirmed','checked_in','in_progress','completed','cancelled','no_show','rescheduled'))");
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_source_check CHECK (booking_source IN ('desk','portal','phone','referral'))");
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_time_check CHECK (scheduled_end > scheduled_start)');
        DB::statement("CREATE UNIQUE INDEX appointments_no_exact_double_book ON appointments (tenant_id, doctor_id, scheduled_start) WHERE status NOT IN ('cancelled','no_show','rescheduled')");

        Schema::create('appointment_waitlists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->nullable()->constrained('doctors')->restrictOnDelete();
            $table->date('preferred_date');
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('waiting');
            $table->string('notes', 500)->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'preferred_date', 'status']);
        });
        DB::statement("ALTER TABLE appointment_waitlists ADD CONSTRAINT waitlists_priority_check CHECK (priority IN ('normal','priority','urgent'))");
        DB::statement("ALTER TABLE appointment_waitlists ADD CONSTRAINT waitlists_status_check CHECK (status IN ('waiting','booked','cancelled'))");

        Schema::create('queue_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignUuid('doctor_id')->nullable()->constrained('doctors')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignUuid('appointment_id')->nullable()->constrained('appointments')->restrictOnDelete();
            $table->date('queue_date');
            $table->string('token_number', 24);
            $table->string('priority', 20)->default('normal');
            $table->string('status', 24)->default('waiting');
            $table->timestampTz('checked_in_at');
            $table->timestampTz('called_at')->nullable();
            $table->timestampTz('consultation_started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->string('counter_or_room', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'branch_id', 'queue_date', 'token_number']);
            $table->index(['tenant_id', 'branch_id', 'queue_date', 'status']);
        });
        DB::statement("ALTER TABLE queue_entries ADD CONSTRAINT queue_priority_check CHECK (priority IN ('normal','priority','urgent'))");
        DB::statement("ALTER TABLE queue_entries ADD CONSTRAINT queue_status_check CHECK (status IN ('waiting','called','in_consultation','completed','transferred','no_show','cancelled'))");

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
