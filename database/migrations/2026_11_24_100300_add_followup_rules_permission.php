<?php

use App\SetuPro\Services\Perm;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** "Auto call follow-ups" settings: the company owner always has it; Admin and Manager roles get it by default. */
return new class extends Migration
{
    public function up(): void
    {
        Perm::seedDefaults(['followup.rules.manage']);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('name', 'followup.rules.manage')->delete();
    }
};
