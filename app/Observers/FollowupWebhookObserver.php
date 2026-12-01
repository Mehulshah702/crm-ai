<?php

namespace App\Observers;

use App\CallFollowups\Models\CallFollowupRule;
use App\Models\Followup;
use App\Models\Lead;
use Illuminate\Support\Facades\Schema;

/** Follow-ups have no admin_id of their own: the company comes from the lead. */
class FollowupWebhookObserver extends WebhookObserver
{
    /**
     * Set by the nightly job (ProcessFollowupStatuses) while it marks follow-ups missed: a follow-up booked
     * by a built-in auto rule then gets no followup.missed webhook of its own. Thousands of them can go
     * missed in one night, and nobody acts on each one.
     */
    public static bool $quietBuiltInMissed = false;

    /** @var array<int, true>|null ids of the built-in rules, read once per run */
    private static ?array $builtInRuleIds = null;

    public static function quietBuiltInMissed(bool $on): void
    {
        self::$quietBuiltInMissed = $on;
        self::$builtInRuleIds = null;
    }

    public function created(Followup $followup): void
    {
        // A follow-up rescheduled into a new row is still the same task.
        if ($followup->parent_followup_id) {
            return;
        }

        $this->send($followup, 'followup.created');
    }

    public function updated(Followup $followup): void
    {
        if (! $followup->wasChanged('status')) {
            return;
        }

        $event = match ($followup->status) {
            'completed' => 'followup.completed',
            'missed' => 'followup.missed',
            default => null,
        };

        if ($event === 'followup.missed' && self::$quietBuiltInMissed && self::isFromBuiltInRule($followup)) {
            return;
        }

        if ($event) {
            $this->send($followup, $event, [
                'previous' => ['status' => $followup->getOriginal('status')],
            ]);
        }
    }

    /**
     * Booked by one of the built-in auto rules ("Built-in: new lead - call" …): the rule's name is in the
     * description of a call follow-up and of a retry; a WhatsApp one carries the message, so its rule is checked.
     */
    public static function isFromBuiltInRule(Followup $followup): bool
    {
        if (str_contains((string) $followup->description, 'Built-in:')) {
            return true;
        }
        if (! $followup->rule_id || ! in_array($followup->source, [Followup::SOURCE_RULE, Followup::SOURCE_RETRY], true)) {
            return false;
        }
        if (self::$builtInRuleIds === null) {
            self::$builtInRuleIds = Schema::hasTable('call_followup_rules') && Schema::hasColumn('call_followup_rules', 'is_system')
                ? CallFollowupRule::where('is_system', true)->pluck('id')->flip()->map(fn () => true)->all()
                : [];
        }

        return isset(self::$builtInRuleIds[(int) $followup->rule_id]);
    }

    private function send(Followup $followup, string $event, array $extra = []): void
    {
        $adminId = (int) Lead::withTrashed()->whereKey($followup->lead_id)->value('admin_id');

        $this->webhooks->dispatch($adminId, $event, $followup, $extra);
    }
}
