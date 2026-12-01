<?php

namespace App\CallFollowups\Services;

use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Models\CallFollowupSetting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The auto follow-up rules every company has, written by the system and never by a person (followups:plan does it
 * every minute, so a company created tomorrow has them tomorrow). docs/call-followups.md.
 *
 *   - a new lead  -> a call follow-up, due at once (inside calling hours)
 *   - a new lead  -> a WhatsApp follow-up with the built-in message, due at once
 *   - a call that was not answered -> the same person calls again after 2 hours, 3 calls in all
 *
 * They name no pipeline, stage or source, so each one covers ALL of a company's pipelines: nothing here depends on ids,
 * which differ from one company (and from one database) to the next. Leads that were already there are caught up
 * gradually by Planner::sweepBackfill.
 *
 * A rule is looked for by trigger and channel among the built-in ones only, so a rule somebody wrote by hand before
 * (it is not marked built-in) never stops the built-in one from being written, and this never touches it.
 *
 * Each rule is a per-company switch in call_followup_settings (SETTINGS below), OFF by default. The rule row is always
 * written; its is_active follows the switch (ensureAll keeps them in step every minute), and the Planner checks the switch
 * again before it books anything. Manual follow-ups never go through these rules.
 */
class BuiltInRules
{
    /** Setting column => the built-in rule it switches on. */
    public const SETTINGS = [
        'builtin_new_lead_whatsapp' => 'Built-in: new lead - WhatsApp',
        'builtin_new_lead_call' => 'Built-in: new lead - call',
        'builtin_call_not_answered_retry' => 'Built-in: call not answered - retry',
    ];

    /** @return array<int, array<string, mixed>> the rules, in the order they are created */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'Built-in: new lead - call', 'setting' => 'builtin_new_lead_call',
                'trigger' => CallFollowupRule::NEW_LEAD, 'channel' => CallFollowupRule::CALL,
                'priority' => 'high', 'title' => 'Call {{name}}',
            ],
            [
                'name' => 'Built-in: new lead - WhatsApp', 'setting' => 'builtin_new_lead_whatsapp',
                'trigger' => CallFollowupRule::NEW_LEAD, 'channel' => CallFollowupRule::WHATSAPP,
                'priority' => 'high', 'title' => 'WhatsApp {{name}}',
            ],
            [
                'name' => 'Built-in: call not answered - retry', 'setting' => 'builtin_call_not_answered_retry',
                'trigger' => CallFollowupRule::NOT_ANSWERED, 'channel' => CallFollowupRule::CALL,
                'priority' => 'medium', 'title' => 'Call {{name}}', 'max_attempts' => 3, 'retry_delay_minutes' => 120,
            ],
        ];
    }

    /**
     * The companies: the Admin accounts that own a company. An owner has no admin_id, or is its own admin_id
     * (the app treats both the same: `$user->admin_id ?? $user->id`). An employee who was given the Admin role by mistake
     * belongs to somebody else's company and is not one.
     *
     * @param  array<int, string|int>  $only  company ids or admin e-mails; empty = every company
     */
    public static function companies(array $only = []): Collection
    {
        $query = User::role('Admin')->where(fn ($q) => $q->whereNull('admin_id')->orWhereColumn('admin_id', 'id'))->orderBy('id');

        $only = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $only), fn ($v) => $v !== ''));
        if ($only) {
            $ids = array_values(array_filter($only, 'ctype_digit'));
            $query->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('email', $only));
        }

        return $query->get(['id', 'name', 'email']);
    }

    /**
     * Write every built-in rule a company does not have yet. Two queries when nothing is missing, so it is cheap enough
     * to run every minute.
     *
     * @param  array<int, string|int>  $only  company ids or admin e-mails; empty = every company
     * @return array<int, array{company: int, name: string, rule: string}> the rules written
     */
    public static function ensureAll(array $only = []): array
    {
        $companies = self::companies($only);
        if ($companies->isEmpty()) {
            return [];
        }

        $have = CallFollowupRule::where('is_system', true)->whereIn('admin_id', $companies->pluck('id'))
            ->get(['admin_id', 'trigger', 'channel'])
            ->map(fn ($r) => $r->admin_id.'/'.$r->trigger.'/'.$r->type())->flip();
        $switches = self::switchesFor($companies->pluck('id')->all());

        $created = [];
        foreach ($companies as $company) {
            foreach (self::definitions() as $def) {
                if ($have->has($company->id.'/'.$def['trigger'].'/'.$def['channel'])) {
                    continue;
                }
                CallFollowupRule::create([
                    'admin_id' => $company->id,
                    'name' => $def['name'],
                    'trigger' => $def['trigger'],
                    'channel' => $def['channel'],
                    'is_system' => true,
                    'is_active' => $switches[$company->id][$def['setting']],
                    'dry_run' => false,
                    // Leads created from this moment on are the new-lead sweep's; the ones before it are caught up by the backfill.
                    'activated_at' => now(),
                    'delay_minutes' => 0,
                    'business_hours' => true,
                    'max_attempts' => $def['max_attempts'] ?? 3,
                    'retry_delay_minutes' => $def['retry_delay_minutes'] ?? 120,
                    'title' => $def['title'],
                    'message' => null,   // a WhatsApp follow-up uses CallFollowupRule::DEFAULT_MESSAGE
                    'priority' => $def['priority'],
                    'daily_cap' => 3,
                ]);
                $created[] = ['company' => (int) $company->id, 'name' => (string) $company->name, 'rule' => $def['name']];
            }
        }

        self::syncActive($companies->pluck('id')->all(), $switches);

        return $created;
    }

    /** The definition for one setting column. */
    public static function definitionFor(string $setting): array
    {
        foreach (self::definitions() as $def) {
            if ($def['setting'] === $setting) {
                return $def;
            }
        }
        throw new \InvalidArgumentException('Unknown built-in rule setting '.$setting);
    }

    /** The setting column that switches a built-in rule, by its trigger and channel; null for a rule that is not built in. */
    public static function settingFor(CallFollowupRule $rule): ?string
    {
        if (! $rule->is_system) {
            return null;
        }
        foreach (self::definitions() as $def) {
            if ($def['trigger'] === $rule->trigger && $def['channel'] === $rule->type()) {
                return $def['setting'];
            }
        }

        return null;
    }

    /** May this rule book follow-ups for its company? A rule written by hand: yes (its own is_active decides). */
    public static function allows(CallFollowupRule $rule, ?CallFollowupSetting $settings = null): bool
    {
        $setting = self::settingFor($rule);
        if ($setting === null) {
            return ! $rule->is_system;
        }
        $settings ??= CallFollowupSetting::where('admin_id', $rule->admin_id)->first();

        return (bool) ($settings?->{$setting} ?? false);
    }

    /**
     * Each company's switches; a company with no settings row yet has them all off.
     *
     * @param  array<int, int>  $adminIds
     * @return array<int, array<string, bool>>
     */
    public static function switchesFor(array $adminIds): array
    {
        $rows = CallFollowupSetting::whereIn('admin_id', $adminIds)->get(['admin_id', ...array_keys(self::SETTINGS)])->keyBy('admin_id');
        $out = [];
        foreach ($adminIds as $id) {
            foreach (array_keys(self::SETTINGS) as $col) {
                $out[$id][$col] = (bool) ($rows[$id]->{$col} ?? false);
            }
        }

        return $out;
    }

    /**
     * Turn a company's switches on or off and bring its built-in rule rows in step at once.
     *
     * @param  array<string, bool>  $changes  setting column => on/off; columns not given are left as they are
     * @return array<string, bool> every switch after the change
     */
    public static function update(int $adminId, array $changes): array
    {
        $changes = array_intersect_key($changes, self::SETTINGS);
        $settings = CallFollowupSetting::forAdmin($adminId);
        if ($changes) {
            $settings->update(array_map(fn ($v) => (bool) $v, $changes));
        }
        // Writes any rule row still missing (with the right state) and syncs the rest.
        self::ensureAll([$adminId]);

        return self::switchesFor([$adminId])[$adminId];
    }

    /**
     * is_active of each built-in rule row follows its switch. Only built-in rows (is_system) are touched; a rule switched on
     * again starts from now (activated_at), so the leads that came in while it was off are left to the catch-up, as for a new rule.
     *
     * @param  array<int, int>  $adminIds
     * @param  array<int, array<string, bool>>  $switches
     */
    private static function syncActive(array $adminIds, array $switches): void
    {
        $rules = CallFollowupRule::where('is_system', true)->whereIn('admin_id', $adminIds)->get();
        foreach ($rules as $rule) {
            $setting = self::settingFor($rule);
            $want = $setting !== null && ($switches[$rule->admin_id][$setting] ?? false);
            if ((bool) $rule->is_active !== $want) {
                $rule->update($want ? ['is_active' => true, 'activated_at' => now()] : ['is_active' => false]);
            }
        }
    }
}
