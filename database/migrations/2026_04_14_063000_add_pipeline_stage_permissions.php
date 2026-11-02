<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permissions = [
            'pipeline.stage.create',
            'pipeline.stage.update',
            'pipeline.stage.delete',
            'pipeline.stage.change-position',
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'pipeline.stage.create',
            'pipeline.stage.update',
            'pipeline.stage.delete',
            'pipeline.stage.change-position',
        ];

        DB::table('permissions')->whereIn('name', $permissions)->delete();
    }
};
