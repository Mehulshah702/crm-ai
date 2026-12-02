<?php

namespace App\SetuPro\Services;

/**
 * Permissions of the new modules (Users → Roles shows them as tick boxes, grouped by the part before the dot).
 * The company owner always passes, so an owner can never lock themselves out; Super Admin passes through Gate::before.
 */
class Perm
{
    /** name => [label for the Roles screen (informative), default roles] */
    public const ALL = [
        'inbox.view' => ['Open Chats: WhatsApp inbox, Instagram, Messenger', ['Admin', 'Manager', 'Employee']],
        'inbox.view_all' => ['See every employee\'s WhatsApp numbers and chats, and whole pipelines', ['Admin']],
        'whatsapp_lite.manage_numbers' => ['Add, edit and remove WhatsApp Lite numbers', ['Admin']],
        'whatsapp_lite.templates' => ['Create and edit WhatsApp templates', ['Admin']],
        'whatsapp_lite.salesbot' => ['Create, edit and run Salesbots', ['Admin']],
        'whatsapp_lite.broadcasts' => ['Send WhatsApp broadcasts', ['Admin']],
        'lead_mail.send' => ['Send emails from leads', ['Admin', 'Manager', 'Employee']],
        'lead_mail.manage_accounts' => ['Connect company mailboxes (Gmail / SMTP)', ['Admin']],
        'lead_mail.templates' => ['Edit everyone\'s email templates', ['Admin']],
        'integrations.view' => ['Open Integrations', ['Admin', 'Manager', 'Employee']],
        'integrations.manage' => ['Connect and change Instagram, Facebook, LinkedIn, IndiaMART', ['Admin']],
        'ai.use' => ['Use Setu AI: assistant, reply suggestions', ['Admin', 'Manager', 'Employee']],
        'ai.manage' => ['Set up the Setu AI connector', ['Admin', 'Manager']],
        'insights.view' => ['See own sales insights', ['Admin', 'Manager', 'Employee']],
        'insights.view_team' => ['See the team\'s insights and AI coach for the team', ['Admin', 'Manager']],
        'lead_duplicates.find' => ['Find lead across the company and request a lead', ['Admin', 'Manager', 'Employee']],
        'lead_duplicates.approve' => ['Approve or decline any lead request', ['Admin', 'Manager']],
        'telecaller.use' => ['Telecaller app: own API key, own calls', ['Admin', 'Manager', 'Employee']],
        'telecaller.manage' => ['Telecaller app: everyone\'s keys, call routing', ['Admin', 'Manager']],
        'whatsapp_lite.groups' => ['WhatsApp groups: see and message the groups you are in', ['Admin', 'Manager', 'Employee']],
        'whatsapp_lite.groups_manage' => ['WhatsApp groups: company settings, posting number, any group', ['Admin']],
        'lead_shares.manage' => ['Share leads with colleagues and remove shares', ['Admin', 'Manager', 'Employee']],
        'followup.rules.manage' => ['Auto call follow-ups: rules, who gets them, pinned customers', ['Admin', 'Manager']],
        // Setu-SMS (the separate SMS website and app, same database). Not "sms.*": those names already guard SMS templates and the MSG91 provider.
        'sms_chat.view' => ['Setu-SMS: open the website and the app (own phone)', ['Admin', 'Manager', 'Employee']],
        'sms_chat.view_all' => ['Setu-SMS: see every employee\'s chats and reply from their phones', ['Admin', 'Manager']],
        'sms_chat.send' => ['Setu-SMS: send SMS to customers', ['Admin', 'Manager', 'Employee']],
        'sms_chat.manage_phones' => ['Setu-SMS: see and sign out employees\' phones, set limits, company SMS settings', ['Admin']],
        'sms_chat.reports' => ['Setu-SMS: team reports', ['Admin', 'Manager']],
        'sms_chat.bulk' => ['Setu-SMS: send SMS campaigns to many leads through the phones', ['Admin', 'Manager']],
    ];

    public static function allows(string $perm, $user = null): bool
    {
        $user = $user ?: auth()->user();
        if (! $user) {
            return false;
        }
        if ((int) $user->id === (int) ($user->admin_id ?? $user->id) || ! empty($user->is_super_admin)) {
            return true;
        }
        try {
            return $user->can($perm);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Create the permissions and give them to roles named Admin / Manager / Employee (migration and seeder). */
    public static function seedDefaults(?array $only = null): void
    {
        $reg = app(\Spatie\Permission\PermissionRegistrar::class);
        $reg->forgetCachedPermissions();
        $all = $only ? array_intersect_key(self::ALL, array_flip($only)) : self::ALL;
        // Keep the models: giving them to a role by NAME goes through Spatie's permission cache, which can be
        // stale on a server (Redis/shared cache) and throws PermissionDoesNotExist for a row we just created.
        $perms = [];
        foreach (array_keys($all) as $name) {
            $perms[$name] = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (\Spatie\Permission\Models\Role::where('guard_name', 'web')->get() as $role) {
            $grant = array_keys(array_filter($all, fn ($d) => in_array($role->name, $d[1], true)));
            if ($grant) {
                $role->givePermissionTo(array_map(fn ($n) => $perms[$n], $grant));
            }
        }
        $reg->forgetCachedPermissions();
    }

    /** For the page scripts (which header buttons and menu items to show). */
    public static function forJs($user = null): array
    {
        $out = [];
        foreach (array_keys(self::ALL) as $p) {
            $out[$p] = self::allows($p, $user);
        }

        return $out;
    }
}
