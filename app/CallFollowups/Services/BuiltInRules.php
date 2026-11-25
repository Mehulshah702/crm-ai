<?php

namespace App\CallFollowups\Services;

use App\CallFollowups\Models\CallFollowupRule;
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
 */
class BuiltInRules
{
    /** @return array<int, array<string, mixed>> the rules, in the order they are created */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'Built-in: new lead - call', 'trigger' => CallFollowupRule::NEW_LEAD, 'channel' => CallFollowupRule::CALL,
                'priority' => 'high', 'title' => 'Call {{name}}',
            ],
            [
                'name' => 'Built-in: new lead - WhatsApp', 'trigger' => CallFollowupRule::NEW_LEAD, 'channel' => CallFollowupRule::WHATSAPP,
                'priority' => 'high', 'title' => 'WhatsApp {{name}}',
            ],
            [
                'name' => 'Built-in: call not answered - retry', 'trigger' => CallFollowupRule::NOT_ANSWERED, 'channel' => CallFollowupRule::CALL,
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
                    'is_active' => true,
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

        return $created;
    }
}
