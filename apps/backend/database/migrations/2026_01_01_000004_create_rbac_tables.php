<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('module');
            $table->timestampsTz();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // NULL tenant = system role shared by all hospitals (immutable to tenants).
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('scope');
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_scope_check CHECK (scope IN ('platform','hospital','branch','department','patient'))");
        DB::statement('CREATE UNIQUE INDEX roles_system_code_unique ON roles (code) WHERE tenant_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX roles_tenant_code_unique ON roles (tenant_id, code) WHERE tenant_id IS NOT NULL');

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUuid('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignUuid('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('role_id')->constrained('roles')->restrictOnDelete();
            // NULL branch = all branches of the tenant.
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX user_roles_unique ON user_roles (user_id, role_id, coalesce(branch_id, \'00000000-0000-0000-0000-000000000000\'::uuid))');

        $match = "current_setting('app.is_platform_admin', true) = 'true' OR tenant_id::text = NULLIF(current_setting('app.current_tenant_id', true), '')";
        $this->rls('user_roles', $match);

        // Roles: everyone may read system roles; only the owning tenant (or platform) may write its own.
        DB::statement('ALTER TABLE roles ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE roles FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY roles_select ON roles FOR SELECT USING (tenant_id IS NULL OR {$match})");
        DB::statement("CREATE POLICY roles_insert ON roles FOR INSERT WITH CHECK ({$match})");
        DB::statement("CREATE POLICY roles_update ON roles FOR UPDATE USING ({$match}) WITH CHECK ({$match})");
        DB::statement("CREATE POLICY roles_delete ON roles FOR DELETE USING ({$match})");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }

    private function rls(string $table, string $pred): void
    {
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY {$table}_tenant_isolation ON {$table} USING ({$pred}) WITH CHECK ({$pred})");
    }
};
