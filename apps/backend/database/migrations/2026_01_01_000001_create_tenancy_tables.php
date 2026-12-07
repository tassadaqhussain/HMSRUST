<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tenant-owned tables that get forced row-level security. */
    private const RLS_TABLES = ['users', 'branches'];

    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->decimal('monthly_price', 12, 2)->default(0);
            $table->string('currency', 3);
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedBigInteger('storage_quota_mb')->nullable();
            $table->jsonb('included_modules')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_price_nonneg CHECK (monthly_price >= 0)');

        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('status')->default('pending');
            $table->foreignUuid('subscription_plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->string('timezone')->default('UTC');
            $table->string('currency', 3);
            $table->string('locale', 10)->default('en');
            $table->jsonb('branding')->default('{}');
            $table->jsonb('settings')->default('{}');
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('pending','trial','active','suspended','archived'))");

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('user_type');
            $table->string('name');
            $table->string('email');
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->string('status')->default('active');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestampTz('locked_until')->nullable();
            $table->text('mfa_secret_encrypted')->nullable();
            $table->text('mfa_recovery_codes_encrypted')->nullable();
            $table->timestampTz('mfa_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'email']);
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_type_check CHECK (user_type IN ('platform_admin','staff','patient','caregiver'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active','disabled','locked'))");
        // Platform admins carry no tenant; everyone else must.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_tenant_required CHECK ((user_type = 'platform_admin') = (tenant_id IS NULL))");
        DB::statement('CREATE UNIQUE INDEX users_platform_email_unique ON users (lower(email)) WHERE tenant_id IS NULL');

        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('branch_type')->default('main');
            $table->string('timezone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE branches ADD CONSTRAINT branches_type_check CHECK (branch_type IN ('main','satellite','clinic','diagnostic'))");

        foreach (self::RLS_TABLES as $t) {
            $this->enableTenantRls($t);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('subscription_plans');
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
