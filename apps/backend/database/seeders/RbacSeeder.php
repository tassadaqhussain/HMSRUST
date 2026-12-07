<?php

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Idempotent: seeds the permission catalog and the 19 system roles from config/permissions.php. */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        app(TenantContext::class)->run(null, function () {
            $ids = [];
            foreach (config('permissions.catalog') as $code) {
                $ids[$code] = Permission::firstOrCreate(['code' => $code], ['module' => explode('.', $code)[0]])->id;
            }
            foreach (config('permissions.roles') as $code => $scope) {
                $role = Role::withoutGlobalScopes()->firstOrCreate(
                    ['tenant_id' => null, 'code' => $code],
                    ['name' => ucwords(str_replace('_', ' ', $code)), 'scope' => $scope, 'is_system' => true],
                );
                $want = array_map(fn ($c) => $ids[$c], config("permissions.default_roles.{$code}", []));
                DB::table('role_permissions')->where('role_id', $role->id)->whereNotIn('permission_id', $want)->delete();
                foreach ($want as $pid) {
                    DB::table('role_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $pid]);
                }
            }
        }, true);
    }
}
