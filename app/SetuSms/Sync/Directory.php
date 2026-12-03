<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;

/**
 * `directory`: the small tables Setu-SMS needs to know who may see what (people, roles and their Setu-SMS permissions, pipelines and who is responsible,
 * lead shares, the SMS templates and the one company setting it reads), as ONE snapshot of a company. See docs/setu-sms-sync.md.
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
            'sms_templates' => $get('sms_templates', DB::table('sms_templates')->where('admin_id', $adminId), ['id']),
            'setu_settings' => $get('setu_settings', DB::table('setu_settings')->where('admin_id', $adminId)->whereIn('key', Tables::SETTING_KEYS), ['id']),
        ];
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
