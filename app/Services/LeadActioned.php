<?php

namespace App\Services;

use App\Models\Lead;
use App\SetuPro\Services\Activity;
use Illuminate\Support\Facades\DB;

/**
 * Has a team member worked this lead yet?
 *
 * leads.actioned_at is set the first time a signed-in person does something on
 * the lead: a timeline entry, note, reminder, follow-up, call / follow-up
 * report, order, outgoing WhatsApp or email, or a stage / status change. The
 * board paints a lead nobody has worked yet yellow, and a worked one orange
 * (the same activity already moves it to the top of its stage, see
 * SetuPro\Services\Activity).
 *
 * Not counted: what happens with nobody signed in (webhooks, imports, queued
 * jobs, incoming messages), what the follow-up engine books by itself, and
 * the rows written by the very request that created the lead.
 */
class LeadActioned
{
    /** Leads created during this request: their own setup rows are not "action". */
    private static array $createdNow = [];

    public static function register(): void
    {
        Lead::created(function (Lead $lead) {
            self::$createdNow[$lead->id] = true;
        });

        Lead::updated(function (Lead $lead) {
            if ($lead->wasChanged('stage_id') || $lead->wasChanged('status')) {
                self::mark($lead->id);
            }
        });

        $models = [
            \App\Models\LeadHistory::class, \App\Models\Notes::class, \App\Models\LeadReminder::class,
            \App\Models\Followup::class, \App\Models\FollowupReport::class, \App\Models\CallReport::class,
            \App\Models\LeadOrder::class, \App\Models\WhatsappMessage::class, \App\LeadMail\Models\LeadEmail::class,
        ];
        foreach ($models as $cls) {
            if (class_exists($cls)) {
                $cls::created(function ($record) {
                    if (class_exists(Activity::class) && Activity::isAutomatic($record)) {
                        return;
                    }
                    if ($record instanceof \App\Models\LeadHistory && $record->action === 'created') {
                        return;
                    }
                    self::mark($record->lead_id ?? null);
                });
            }
        }

        if (class_exists(\App\WaLite\Models\WaLiteMessage::class)) {
            \App\WaLite\Models\WaLiteMessage::created(function ($m) {
                if ($m->is_history || ! $m->from_me) {
                    return;
                }
                self::mark(DB::table('walite_chats')->where('id', $m->chat_id)->value('lead_id'));
            });
        }
    }

    /** Minutes a worked lead stays orange on the board after its latest action. */
    public const ORANGE_MINUTES = 15;

    /**
     * Board colour of a lead: 'actioned' (orange) while a person did something
     * on it in the last 15 minutes, otherwise 'fresh' (yellow): never worked, or
     * its latest action is more than 15 minutes old.
     */
    public static function colour($lead): string
    {
        if (empty($lead->actioned_at)) {
            return 'fresh';
        }
        $last = $lead->last_actioned_at ?? $lead->actioned_at;

        return $last && \Illuminate\Support\Carbon::parse($last)->gt(now()->subMinutes(self::ORANGE_MINUTES)) ? 'actioned' : 'fresh';
    }

    /** Until when (unix seconds) the lead stays orange; null when it is not orange. */
    public static function orangeUntil($lead): ?int
    {
        if (self::colour($lead) !== 'actioned') {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($lead->last_actioned_at ?? $lead->actioned_at)->addMinutes(self::ORANGE_MINUTES)->getTimestamp();
    }

    /** Record an action on a lead (the first one, and the latest), if a person is doing it. */
    public static function mark($leadId): void
    {
        $leadId = (int) $leadId;
        if (! $leadId || ! auth()->check() || isset(self::$createdNow[$leadId])) {
            return;
        }

        try {
            DB::table('leads')->where('id', $leadId)->whereNull('actioned_at')
                ->update(['actioned_at' => now(), 'last_activity_at' => now()]);
        } catch (\Throwable $e) {
            // column added by migration 2026_12_08_100000; nothing to do before it runs
        }

        try {
            // Every action: the board keeps the lead orange for 15 minutes after the latest one.
            DB::table('leads')->where('id', $leadId)->update(['last_actioned_at' => now()]);
        } catch (\Throwable $e) {
            // column added by migration 2026_12_09_100000
        }
    }
}
