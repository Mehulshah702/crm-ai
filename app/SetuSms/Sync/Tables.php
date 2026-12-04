<?php

namespace App\SetuSms\Sync;

/**
 * The tables Setu-SMS copies and exactly which columns of each (docs/setu-sms-sync.md, "What is copied"). One place, used by the directory,
 * the row export, the change feed and the fingerprint, so they can never disagree about what a row looks like.
 *
 * Column types: int, str, bool, dec (decimal kept as the string MySQL gives, "1500.00"), dt (a 'Y-m-d H:i:s' string, as stored).
 * Never listed on purpose: passwords, tokens, last_activity_at, pan_no, adhaar_no.
 */
class Tables
{
    /** The four big tables, in the order the answers list them. */
    public const BIG = ['leads', 'contacts', 'contact_company_phones', 'contact_company_emails'];

    /** The directory tables, in the order of the answer (and of the hash). */
    public const DIRECTORY = ['users', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'pipelines', 'pipleline_stages',
        'pipeline_responsibles', 'setu_lead_shares', 'setusms_templates', 'setu_settings'];

    /** Hand-over only: sent after DIRECTORY for the old website (Directory::legacy), never read by the new one. Remove with it. */
    public const LEGACY = ['sms_templates'];

    /** The setu_settings keys Setu-SMS may read. */
    public const SETTING_KEYS = ['shares.enabled'];

    public const COLUMNS = [
        'users' => ['id' => 'int', 'name' => 'str', 'email' => 'str', 'phone' => 'str', 'is_super_admin' => 'bool', 'admin_id' => 'int', 'created_by' => 'int', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'roles' => ['id' => 'int', 'admin_id' => 'int', 'name' => 'str', 'guard_name' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'permissions' => ['id' => 'int', 'name' => 'str', 'guard_name' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'role_has_permissions' => ['permission_id' => 'int', 'role_id' => 'int'],
        'model_has_roles' => ['role_id' => 'int', 'model_type' => 'str', 'model_id' => 'int'],
        'model_has_permissions' => ['permission_id' => 'int', 'model_type' => 'str', 'model_id' => 'int'],
        'pipelines' => ['id' => 'int', 'name' => 'str', 'is_master' => 'bool', 'datasource_pipeline_id' => 'int', 'is_paused' => 'bool', 'created_by' => 'int', 'created_at' => 'dt', 'updated_at' => 'dt', 'admin_id' => 'int'],
        'pipleline_stages' => ['id' => 'int', 'pipeline_id' => 'int', 'master_stage_id' => 'int', 'datasource_stage_id' => 'int', 'name' => 'str', 'position' => 'int', 'is_locked' => 'bool', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'pipeline_responsibles' => ['id' => 'int', 'pipeline_id' => 'int', 'responsible_id' => 'int', 'assigned_by' => 'int', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'setu_lead_shares' => ['id' => 'int', 'admin_id' => 'int', 'lead_id' => 'int', 'user_id' => 'int', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'setusms_templates' => ['id' => 'int', 'admin_id' => 'int', 'name' => 'str', 'message' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'sms_templates' => ['id' => 'int', 'admin_id' => 'int', 'name' => 'str', 'provider' => 'str', 'template_id' => 'str', 'message' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],   // hand-over only (LEGACY)
        'setu_settings' => ['id' => 'int', 'admin_id' => 'int', 'key' => 'str', 'value' => 'str', 'updated_at' => 'dt'],
        'leads' => ['id' => 'int', 'contact_id' => 'int', 'source_id' => 'int', 'title' => 'str', 'assigned_to' => 'int', 'pipeline_id' => 'int', 'stage_id' => 'int', 'status' => 'str', 'value' => 'dec',
            'priority' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt', 'admin_id' => 'int', 'deleted_at' => 'dt'],
        'contacts' => ['id' => 'int', 'name' => 'str', 'source_id' => 'int', 'created_by' => 'int', 'created_at' => 'dt', 'updated_at' => 'dt', 'address' => 'str', 'city' => 'str', 'taluka' => 'str',
            'district' => 'str', 'state' => 'str', 'country' => 'str', 'zip_code' => 'str', 'admin_id' => 'int', 'deleted_at' => 'dt'],
        'contact_company_phones' => ['id' => 'int', 'phone' => 'str', 'contact_id' => 'int', 'company_id' => 'int', 'type' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],
        'contact_company_emails' => ['id' => 'int', 'email' => 'str', 'contact_id' => 'int', 'company_id' => 'int', 'type' => 'str', 'created_at' => 'dt', 'updated_at' => 'dt'],
    ];

    /** The columns the fingerprint covers (the same list on both sides; see docs/setu-sms-sync.md). */
    public const FINGERPRINT = [
        'leads' => ['id', 'contact_id', 'title', 'assigned_to', 'pipeline_id', 'stage_id', 'status', 'deleted_at'],
        'contacts' => ['id', 'name', 'deleted_at'],
        'contact_company_phones' => ['id', 'contact_id', 'phone'],
        'contact_company_emails' => ['id', 'contact_id', 'email'],
    ];

    /** Columns whose change makes a row worth logging (a change to anything else, such as last_activity_at, is not a change Setu-SMS can see). */
    public const WATCH = [
        'leads' => ['contact_id', 'source_id', 'title', 'assigned_to', 'pipeline_id', 'stage_id', 'status', 'value', 'priority', 'deleted_at'],
        'contacts' => ['name', 'source_id', 'address', 'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'deleted_at'],
        'contact_company_phones' => ['phone', 'contact_id', 'company_id', 'type'],
        'contact_company_emails' => ['email', 'contact_id', 'company_id', 'type'],
    ];

    public static function columns(string $table): array
    {
        return array_keys(self::COLUMNS[$table]);
    }

    /** The row as the contract shows it: exactly the listed columns, with the right types (null stays null). */
    public static function shape(string $table, object|array $row): array
    {
        $row = (array) $row;
        $out = [];
        foreach (self::COLUMNS[$table] as $col => $type) {
            $v = $row[$col] ?? null;
            $out[$col] = $v === null ? null : match ($type) {
                'int' => (int) $v,
                'bool' => (bool) $v,
                default => (string) $v,
            };
        }

        return $out;
    }
}
