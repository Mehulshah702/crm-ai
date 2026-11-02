<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permissions = [
            'contact.view',
            'contact.create',
            'contact.edit',
            'contact.delete',
        ];

        foreach ($permissions as $permission) {
            \DB::table('permissions')->insert([
                'name' => $permission,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'contact.view',
            'contact.create',
            'contact.edit',
            'contact.delete',
        ];

        \DB::table('permissions')->whereIn('name', $permissions)->delete();
    }
};
