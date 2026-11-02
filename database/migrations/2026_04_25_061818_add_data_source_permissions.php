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
            'datasource.view',
            'datasource.create',
            'datasource.edit',
            'datasource.delete',
            'datasource.pipeline.view',
            'datasource.pipeline.create',
            'datasource.pipeline.edit',
            'datasource.pipeline.delete',
            'datasource.stage.view',
            'datasource.stage.create',
            'datasource.stage.edit',
            'datasource.stage.delete',
            'datasource.contact.move',
            'datasource.contact.convert',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'datasource.view',
            'datasource.create',
            'datasource.edit',
            'datasource.delete',
            'datasource.pipeline.view',
            'datasource.pipeline.create',
            'datasource.pipeline.edit',
            'datasource.pipeline.delete',
            'datasource.stage.view',
            'datasource.stage.create',
            'datasource.stage.edit',
            'datasource.stage.delete',
            'datasource.contact.move',
            'datasource.contact.convert',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
