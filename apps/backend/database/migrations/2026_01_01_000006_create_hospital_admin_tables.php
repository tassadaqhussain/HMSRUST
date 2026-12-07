<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RLS_TABLES = [
        'departments',
        'specialties',
        'operating_hours',
        'holidays',
        'service_catalog_items',
        'hospital_policies',
        'numbering_sequences',
    ];

    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 140);
            $table->string('category', 60);
            $table->uuid('head_user_id')->nullable();
            $table->string('cost_center_code', 32)->nullable();
            $table->string('phone_extension', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'branch_id', 'code']);
        });

        Schema::create('specialties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('operating_hours', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->unsignedSmallInteger('day_of_week');
            $table->string('opens_at', 8)->nullable();
            $table->string('closes_at', 8)->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE operating_hours ADD CONSTRAINT operating_hours_dow_check CHECK (day_of_week >= 0 AND day_of_week <= 6)');

        Schema::create('holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('name', 140);
            $table->date('holiday_date');
            $table->boolean('is_recurring')->default(false);
            $table->text('description')->nullable();
            $table->timestampsTz();
        });

        Schema::create('service_catalog_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('category', 32);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE service_catalog_items ADD CONSTRAINT service_catalog_category_check CHECK (category IN ('consultation','procedure','laboratory','radiology','room','pharmacy','package','other'))");
        DB::statement('ALTER TABLE service_catalog_items ADD CONSTRAINT service_catalog_price_nonneg CHECK (unit_price >= 0)');
        DB::statement('ALTER TABLE service_catalog_items ADD CONSTRAINT service_catalog_tax_nonneg CHECK (tax_rate >= 0)');

        Schema::create('hospital_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('title', 180);
            $table->string('category', 60);
            $table->unsignedInteger('version')->default(1);
            $table->text('content');
            $table->string('status', 24)->default('draft');
            $table->date('effective_from')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code', 'version']);
        });
        DB::statement("ALTER TABLE hospital_policies ADD CONSTRAINT hospital_policies_status_check CHECK (status IN ('draft','active','superseded','archived'))");

        Schema::create('numbering_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('entity_type', 40);
            $table->string('prefix', 16);
            $table->string('suffix', 16)->nullable();
            $table->unsignedBigInteger('current_value')->default(0);
            $table->unsignedSmallInteger('padding_length')->default(6);
            $table->string('reset_policy', 16)->default('never');
            $table->timestampTz('last_reset_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE numbering_sequences ADD CONSTRAINT numbering_reset_policy_check CHECK (reset_policy IN ('never','yearly','monthly'))");
        DB::statement("CREATE UNIQUE INDEX numbering_sequences_unique ON numbering_sequences (tenant_id, coalesce(branch_id, '00000000-0000-0000-0000-000000000000'::uuid), entity_type)");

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
