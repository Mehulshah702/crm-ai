<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_id')->nullable()->after('id');
            $table->dropUnique(['name', 'guard_name']);
            $table->unique(['admin_id', 'name', 'guard_name'], 'roles_admin_id_name_guard_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_admin_id_name_guard_name_unique');
            $table->dropColumn('admin_id');
            $table->unique(['name', 'guard_name']);
        });
    }
};
