<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'bulk_whatsapp.view',
            'bulk_whatsapp.create',
            'bulk_whatsapp.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Grant the Bulk WhatsApp permissions to every Admin role by default.
        $adminRoles = Role::where('name', 'Admin')->get();
        foreach ($adminRoles as $adminRole) {
            $adminRole->givePermissionTo($permissions);
        }
    }

    public function down(): void
    {
        $permissions = [
            'bulk_whatsapp.view',
            'bulk_whatsapp.create',
            'bulk_whatsapp.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
