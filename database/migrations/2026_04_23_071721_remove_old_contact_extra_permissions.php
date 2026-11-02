<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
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

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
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
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }
};
