<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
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
            'source.create',
            'source.view',
            'source.edit',
            'source.delete',
            'contact_type.create',
            'contact_type.view',
            'contact_type.edit',
            'contact_type.delete',
            'transport.create',
            'transport.view',
            'transport.edit',
            'transport.delete',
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
            'source.create',
            'source.view',
            'source.edit',
            'source.delete',
            'contact_type.create',
            'contact_type.view',
            'contact_type.edit',
            'contact_type.delete',
            'transport.create',
            'transport.view',
            'transport.edit',
            'transport.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
