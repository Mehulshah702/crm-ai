<?php

namespace App\SetuUi\Board;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which fields a pipeline's board cards show (Kommo: "fields on the card").
 *
 * One row per pipeline (stage_id NULL) is the pipeline default; a row with a
 * stage_id overrides it for that column. No row at all = SetuCRM's original card.
 */
class CardLayout
{
    /** key => label, in the order offered in the settings modal. The lead title is always shown. */
    public const FIELDS = [
        'priority' => 'Priority',
        'tags' => 'Tags',
        'contact' => 'Contact & company',
        'phone' => 'Phone number',
        'email' => 'Email',
        'value' => 'Sale value',
        'responsible' => 'Responsible user',
        'source' => 'Source',
        'city' => 'City',
        'created' => 'Created date',
        'updated' => 'Last updated',
        'task' => 'Next task',
    ];

    public const DEFAULT = ['priority', 'tags', 'contact', 'phone', 'created', 'task'];

    private static array $cache = [];

    /** Ordered field keys for one board column. */
    public static function fieldsFor($stage): array
    {
        $pipelineId = (int) ($stage->pipeline_id ?? 0);
        $rows = self::rows($pipelineId);

        return $rows[(int) $stage->id] ?? $rows[0] ?? self::DEFAULT;
    }

    /** [0 => pipeline default, stage id => override] */
    public static function rows(int $pipelineId): array
    {
        if (! array_key_exists($pipelineId, self::$cache)) {
            self::$cache[$pipelineId] = [];
            if ($pipelineId && Schema::hasTable('setu_card_layouts')) {
                foreach (DB::table('setu_card_layouts')->where('pipeline_id', $pipelineId)->get() as $r) {
                    self::$cache[$pipelineId][(int) $r->stage_id] = self::clean(json_decode($r->fields, true) ?: []);
                }
            }
        }

        return self::$cache[$pipelineId];
    }

    public static function clean(array $fields): array
    {
        return array_values(array_unique(array_intersect($fields, array_keys(self::FIELDS))));
    }

    public static function forget(int $pipelineId): void
    {
        unset(self::$cache[$pipelineId]);
    }

    /**
     * The soonest open task (pending reminder or open follow-up) for a card,
     * from the relations PipelineController eager-loads, as [label, state]
     * where state is overdue|today|later. Null when the lead has none.
     */
    public static function nextTask($lead): ?array
    {
        $dates = [];
        if ($lead->relationLoaded('setuReminders')) {
            foreach ($lead->setuReminders as $r) {
                $dates[] = [$r->remind_at, $r->details];
            }
        }
        if ($lead->relationLoaded('setuOpenFollowups')) {
            foreach ($lead->setuOpenFollowups as $f) {
                $dates[] = [$f->followup_date, $f->title];
            }
        }
        $dates = array_filter($dates, fn ($d) => $d[0]);
        if (! $dates) {
            return null;
        }
        usort($dates, fn ($a, $b) => strtotime($a[0]) <=> strtotime($b[0]));
        $at = \Illuminate\Support\Carbon::parse($dates[0][0]);

        if ($at->isPast() && ! $at->isToday()) {
            return ['Overdue · '.$at->format('d M'), 'overdue'];
        }
        if ($at->isToday()) {
            return [$at->isPast() ? 'Overdue · '.$at->format('h:i A') : 'Today '.$at->format('h:i A'), $at->isPast() ? 'overdue' : 'today'];
        }

        return [$at->isTomorrow() ? 'Tomorrow '.$at->format('h:i A') : $at->format('d M, h:i A'), 'later'];
    }
}
