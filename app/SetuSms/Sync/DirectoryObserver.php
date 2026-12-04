<?php

namespace App\SetuSms\Sync;

use App\SetuSms\SetuSms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Tells Setu-SMS (a nudge, scope "directory") when something it copies from the small tables changes: people, roles, pipelines and their stages and
 * responsible people, Setu-SMS templates. One instance per kind. Best effort: the directory hash that Setu-SMS compares every minute is what guarantees it.
 */
class DirectoryObserver
{
    /** The columns whose change matters per kind. */
    private const WATCH = [
        'user' => ['name', 'email', 'phone', 'is_super_admin', 'admin_id', 'created_by'],
        'role' => ['name', 'guard_name', 'admin_id'],
        'pipeline' => ['name', 'is_master', 'datasource_pipeline_id', 'is_paused', 'admin_id'],
        'stage' => ['pipeline_id', 'master_stage_id', 'datasource_stage_id', 'name', 'position', 'is_locked'],
        'responsible' => ['pipeline_id', 'responsible_id', 'assigned_by'],
        'template' => ['name', 'message', 'admin_id'],   // a Setu-SMS template (SetuSmsTemplate); the AI hint is not copied
    ];

    public function __construct(private string $kind)
    {
    }

    public function created(Model $m): void
    {
        if (SetuSms::enabled()) {
            $this->nudge($m);
        }
    }

    /** Only a change to a column that is copied (a token, a last-seen time, an AI hint is not news). */
    public function updated(Model $m): void
    {
        if (SetuSms::enabled() && $m->wasChanged(self::WATCH[$this->kind])) {
            $this->nudge($m);
        }
    }

    public function deleted(Model $m): void
    {
        if (SetuSms::enabled()) {
            $this->nudge($m);
        }
    }

    private function nudge(Model $m): void
    {
        SetuSms::nudge(self::company($this->kind, $m), ['directory']);
    }

    /** The company of a directory row (0 when it cannot be told). */
    public static function company(string $kind, Model $m): int
    {
        return match ($kind) {
            'user' => (int) ($m->admin_id ?? $m->id),
            'stage', 'responsible' => (int) DB::table('pipelines')->where('id', $m->pipeline_id)->value('admin_id'),
            default => (int) $m->admin_id,
        };
    }

    /** A Spatie role or permission was attached or detached (events RoleAttached, RoleDetached, PermissionAttached, PermissionDetached): the person's, or the role's, company. */
    public static function spatie(object $event): void
    {
        if (! SetuSms::enabled() || ! ($event->model ?? null) instanceof Model) {
            return;
        }
        $m = $event->model;
        $admin = $m instanceof \App\Models\User ? (int) ($m->admin_id ?? $m->id) : (int) ($m->admin_id ?? 0);
        SetuSms::nudge($admin, ['directory']);
    }
}
