<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'lead.view',
            'lead.create',
            'lead.edit',
            'lead.delete',
            'lead.assign',
        ];

        foreach ($permissions as $permission) {
            \DB::table('permissions')->insertOrIgnore([
                'name'       => $permission,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        \DB::table('permissions')->whereIn('name', [
            'lead.view',
            'lead.create',
            'lead.edit',
            'lead.delete',
            'lead.assign',
        ])->delete();
    }
};
