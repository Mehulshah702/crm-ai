<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $oldPermissions = [
            'connect_website.create',
            'connect_website.view',
            'connect_website.edit',
            'connect_website.delete',
        ];

        $newPermissions = [
            'email_marketing.create',
            'email_marketing.view',
            'email_marketing.edit',
            'email_marketing.delete',
        ];

        foreach ($newPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $adminRole = Role::where('name', 'Admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($newPermissions);
        }

        foreach ($oldPermissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $oldPermissions = [
            'connect_website.create',
            'connect_website.view',
            'connect_website.edit',
            'connect_website.delete',
        ];

        $newPermissions = [
            'email_marketing.create',
            'email_marketing.view',
            'email_marketing.edit',
            'email_marketing.delete',
        ];

        foreach ($oldPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $adminRole = Role::where('name', 'Admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($oldPermissions);
        }

        foreach ($newPermissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
