<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;

/**
 * `directory`: the small tables Setu-SMS needs to know who may see what (people, roles and their Setu-SMS permissions, pipelines and who is responsible,
 * lead shares, the Setu-SMS templates (never MSG91's) and the one company setting it reads), as ONE snapshot of a company. See docs/setu-sms-sync.md.
 *
 * `hash` identifies the snapshot: sha1 of the JSON of the `tables` array exactly as answered (tables in Tables::DIRECTORY order, rows sorted by their key, columns in
 * Tables::COLUMNS order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION). A caller that sends the hash it last applied gets
 * {hash, unchanged:true} instead of the tables while nothing changed.
 * Never sent: passwords, tokens. `permissions` is global (every company shares the rows): Setu-SMS only adds to it.
 */
class Directory
{
    public static function answer(int $adminId, ?string $knownHash): array
    {
        $tables = self::tables($adminId);
        $hash = self::hash($tables);
        if ($knownHash !== null && $knownHash !== '' && hash_equals($hash, $knownHash)) {
            return ['hash' => $hash, 'unchanged' => true];
        }

        return ['hash' => $hash, 'unchanged' => false, 'tables' => $tables];
    }

    public static function hash(array $tables): string
    {
        return sha1(json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** @return array<string, list<array>> */
    public static function tables(int $adminId): array
    {
        $userIds = DB::table('users')->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->pluck('id')->map(fn ($v) => (int) $v)->all();
        // the company's own roles AND the global ones (admin_id NULL: roles made before roles became company-scoped, and the demo/seeded ones): people may hold either
        $roleIds = DB::table('roles')->where(fn ($q) => $q->where('admin_id', $adminId)->orWhereNull('admin_id'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $pipelineIds = DB::table('pipelines')->where('admin_id', $adminId)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $userModel = \App\Models\User::class;

        $get = fn (string $table, $query, array $order) => self::rows($table, $query, $order);

        return [
            'users' => $get('users', DB::table('users')->whereIn('id', $userIds), ['id']),
            'roles' => $get('roles', DB::table('roles')->whereIn('id', $roleIds), ['id']),
            'permissions' => $get('permissions', DB::table('permissions'), ['id']),
            'role_has_permissions' => $get('role_has_permissions', DB::table('role_has_permissions')->whereIn('role_id', $roleIds), ['role_id', 'permission_id']),
            'model_has_roles' => $get('model_has_roles', DB::table('model_has_roles')->where('model_type', $userModel)->whereIn('model_id', $userIds), ['model_id', 'role_id']),
            'model_has_permissions' => $get('model_has_permissions', DB::table('model_has_permissions')->where('model_type', $userModel)->whereIn('model_id', $userIds), ['model_id', 'permission_id']),
            'pipelines' => $get('pipelines', DB::table('pipelines')->whereIn('id', $pipelineIds), ['id']),
            'pipleline_stages' => $get('pipleline_stages', DB::table('pipleline_stages')->whereIn('pipeline_id', $pipelineIds), ['id']),
            'pipeline_responsibles' => $get('pipeline_responsibles', DB::table('pipeline_responsibles')->whereIn('pipeline_id', $pipelineIds), ['id']),
            'setu_lead_shares' => $get('setu_lead_shares', DB::table('setu_lead_shares')->where('admin_id', $adminId), ['id']),
            'setusms_templates' => $get('setusms_templates', DB::table('setusms_templates')->where('admin_id', $adminId), ['id']),
            'setu_settings' => $get('setu_settings', DB::table('setu_settings')->where('admin_id', $adminId)->whereIn('key', Tables::SETTING_KEYS), ['id']),
        ] + self::legacy($adminId);
    }

    /**
     * HAND-OVER ONLY (remove in the cleanup release, see docs/setu-sms-sync.md "Hand-over"): the old Setu-SMS website still copies a key called `sms_templates` and
     * would otherwise delete its whole template list the moment this release is live. It gets the Setu-SMS templates under that old name (and NEVER an MSG91 one).
     * The new website ignores this key.
     *
     * @return array<string, list<array>>
     */
    private static function legacy(int $adminId): array
    {
        if (! config('services.setu_sms.legacy_template_key', true)) {
            return [];
        }

        return ['sms_templates' => DB::table('setusms_templates')->where('admin_id', $adminId)->orderBy('id')->get()
            ->map(fn ($r) => Tables::shape('sms_templates', ['id' => $r->id, 'admin_id' => $r->admin_id, 'name' => $r->name, 'provider' => 'Setu-SMS (employee phones)',
                'template_id' => null, 'message' => $r->message, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at]))->values()->all()];
    }

    /** @return list<array> */
    private static function rows(string $table, $query, array $order): array
    {
        foreach ($order as $col) {
            $query->orderBy($col);
        }

        return $query->get(Tables::columns($table))->map(fn ($r) => Tables::shape($table, $r))->values()->all();
    }
}
