<?php

use App\SetuPro\Services\Perm;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Setu-SMS permissions (the separate SMS website and app): they show under Users → Roles; the owner always has them; roles get the defaults in Perm::ALL. */
return new class extends Migration
{
    private const KEYS = ['sms_chat.view', 'sms_chat.view_all', 'sms_chat.send', 'sms_chat.manage_phones', 'sms_chat.reports', 'sms_chat.bulk'];

    public function up(): void
    {
        Perm::seedDefaults(self::KEYS);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', self::KEYS)->delete();
    }
};
