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

        $permissions = [
            'contact.source.create',
            'contact.source.view',
            'contact.source.edit',
            'contact.source.delete',
            'contact.type.create',
            'contact.type.view',
            'contact.type.edit',
            'contact.type.delete',
            'contact.transport.create',
            'contact.transport.view',
            'contact.transport.edit',
            'contact.transport.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $adminRole = Role::where('name', 'Admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permissions);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'contact.source.create',
            'contact.source.view',
            'contact.source.edit',
            'contact.source.delete',
            'contact.type.create',
            'contact.type.view',
            'contact.type.edit',
            'contact.type.delete',
            'contact.transport.create',
            'contact.transport.view',
            'contact.transport.edit',
            'contact.transport.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
