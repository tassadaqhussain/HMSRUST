<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->unsignedBigInteger('token_id')->index();
            $table->string('device_name', 120)->default('Web Browser');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestampTz('last_active_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('break_glass_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('granted_to_user_id');
            $table->uuid('authorized_by_user_id');
            $table->text('reason');
            $table->string('scope', 80);
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
        });

        $pred = "current_setting('app.is_platform_admin', true) = 'true' "
            ."OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')";
        DB::statement('ALTER TABLE break_glass_grants ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE break_glass_grants FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY break_glass_grants_tenant_isolation ON break_glass_grants USING ({$pred}) WITH CHECK ({$pred})");
    }

    public function down(): void
    {
        Schema::dropIfExists('break_glass_grants');
        Schema::dropIfExists('user_sessions');
    }
};
