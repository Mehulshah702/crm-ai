<?php

use App\SetuPro\Services\Perm;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds the new modules' permissions (Chats, WhatsApp Lite, Lead Mail, Integrations, Setu AI, Insights,
 * duplicate control, Telecaller). Roles named Admin / Manager / Employee get the same access they had before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Perm::seedDefaults();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(Perm::ALL))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
