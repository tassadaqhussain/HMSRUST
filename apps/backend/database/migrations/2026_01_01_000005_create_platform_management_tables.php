<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->decimal('annual_price', 12, 2)->default(0);
            $table->unsignedInteger('max_users')->nullable();
            $table->text('description')->nullable();
        });
        DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_annual_nonneg CHECK (annual_price >= 0)');

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('legal_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->timestampTz('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->jsonb('address')->default('{}');
        });

        Schema::create('tenant_module_licenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('module_code', 64);
            $table->boolean('is_enabled')->default(true);
            $table->timestampTz('enabled_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->jsonb('config')->default('{}');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'module_code']);
        });

        Schema::create('feature_flags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 80)->unique();
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->boolean('is_global_enabled')->default(false);
            $table->jsonb('tenant_overrides')->default('{}');
            $table->timestampsTz();
        });

        Schema::create('system_announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 180);
            $table->text('body');
            $table->string('severity', 20)->default('info');
            $table->foreignUuid('target_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE system_announcements ADD CONSTRAINT announcements_severity_check CHECK (severity IN ('info','warning','critical'))");

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ticket_number', 32)->unique();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('created_by')->nullable();
            $table->string('subject', 180);
            $table->text('description');
            $table->string('category', 60)->default('general');
            $table->string('priority', 20)->default('medium');
            $table->string('status', 24)->default('open');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_check CHECK (priority IN ('low','medium','high','urgent'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_check CHECK (status IN ('open','in_progress','waiting_customer','resolved','closed'))");

        Schema::create('support_ticket_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('support_tickets')->restrictOnDelete();
            $table->uuid('author_id')->nullable();
            $table->string('author_name', 120);
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestampsTz();
        });

        Schema::create('provider_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('category', 24);
            $table->string('driver', 40);
            $table->string('name', 120);
            $table->text('credentials_encrypted')->nullable();
            $table->string('masked_hint', 64)->nullable();
            $table->jsonb('settings')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE provider_configs ADD CONSTRAINT provider_configs_category_check CHECK (category IN ('payment','email','sms','storage','push'))");

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->jsonb('value')->default('{}');
            $table->uuid('updated_by')->nullable();
            $table->timestampsTz();
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('event_type', 120);
            $table->string('contract_version', 16)->default('v1');
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 64);
            $table->jsonb('payload')->default('{}');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE outbox_events ADD CONSTRAINT outbox_events_status_check CHECK (status IN ('pending','published','failed'))");

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->string('key', 128);
            $table->string('method', 12);
            $table->string('path', 255);
            $table->unsignedSmallInteger('response_status');
            $table->jsonb('response_body')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'user_id', 'key', 'method', 'path']);
        });

        foreach (['tenant_module_licenses', 'support_tickets'] as $table) {
            $this->enableTenantRls($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('provider_configs');
        Schema::dropIfExists('support_ticket_comments');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('system_announcements');
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('tenant_module_licenses');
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
