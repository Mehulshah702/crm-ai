<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $systemRoles = ['Super Admin', 'Admin'];

        // Get all non-system global roles (admin_id = NULL)
        $globalRoles = DB::table('roles')
            ->whereNull('admin_id')
            ->whereNotIn('name', $systemRoles)
            ->get();

        foreach ($globalRoles as $role) {
            // Find all employees assigned to this role, grouped by their admin_id
            $assignments = DB::table('model_has_roles')
                ->where('role_id', $role->id)
                ->where('model_type', 'App\\Models\\User')
                ->get();

            if ($assignments->isEmpty()) {
                // No employees assigned — just scope it to no one, leave or delete
                DB::table('roles')->where('id', $role->id)->delete();
                continue;
            }

            // Group employees by admin_id
            $adminGroups = [];
            foreach ($assignments as $assignment) {
                $user = DB::table('users')->find($assignment->model_id);
                if (!$user) continue;

                // Determine the admin for this user
                $adminId = $user->admin_id ?? null;
                if (!$adminId) continue; // skip actual admins assigned to this role

                if (!isset($adminGroups[$adminId])) {
                    $adminGroups[$adminId] = [];
                }
                $adminGroups[$adminId][] = $assignment->model_id;
            }

            // Get the permissions this role currently has
            $permissionIds = DB::table('role_has_permissions')
                ->where('role_id', $role->id)
                ->pluck('permission_id')
                ->toArray();

            // For each admin, create a scoped copy of the role and reassign their employees
            foreach ($adminGroups as $adminId => $userIds) {
                // Check if an admin-scoped role with same name already exists
                $existingRole = DB::table('roles')
                    ->where('name', $role->name)
                    ->where('guard_name', $role->guard_name)
                    ->where('admin_id', $adminId)
                    ->first();

                if ($existingRole) {
                    $newRoleId = $existingRole->id;
                } else {
                    $newRoleId = DB::table('roles')->insertGetId([
                        'admin_id'   => $adminId,
                        'name'       => $role->name,
                        'guard_name' => $role->guard_name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    // Copy permissions to the new scoped role
                    foreach ($permissionIds as $permissionId) {
                        DB::table('role_has_permissions')->insertOrIgnore([
                            'permission_id' => $permissionId,
                            'role_id'       => $newRoleId,
                        ]);
                    }
                }

                // Reassign employees to the new admin-scoped role
                foreach ($userIds as $userId) {
                    DB::table('model_has_roles')
                        ->where('role_id', $role->id)
                        ->where('model_id', $userId)
                        ->where('model_type', 'App\\Models\\User')
                        ->update(['role_id' => $newRoleId]);
                }
            }

            // Delete the original global role (permissions pivot will cascade)
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            DB::table('model_has_roles')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        }

        // Clear Spatie permission cache
        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        // Not reversible — would require backup of original data
    }
};
