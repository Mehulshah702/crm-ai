<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'formula.rule.view',
            'formula.rule.create',
            'formula.rule.edit',
            'formula.rule.delete',
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insertOrIgnore([
                'name'       => $permission,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', [
            'formula.rule.view',
            'formula.rule.create',
            'formula.rule.edit',
            'formula.rule.delete',
        ])->delete();
    }
};
