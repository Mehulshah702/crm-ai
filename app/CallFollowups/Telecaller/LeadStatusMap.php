<?php

namespace App\CallFollowups\Telecaller;

use App\Models\Pipeline;
use App\Models\PiplelineStages;

/**
 * A SetuCRM stage → the Telecaller lead status it is shown as (Telecaller has six fixed statuses, SetuCRM has any
 * stages a company likes). The company's own choices (telecaller_settings.lead_status_map, edited on Integrations →
 * Telecaller sync) win; then the defaults below; then keywords; a stage nothing matches gives null = "do not change
 * the status Telecaller already shows". Matching is on the lower-cased, trimmed stage NAME, so the same stage in
 * every pipeline of a company is treated alike.
 */
class LeadStatusMap
{
    /** Telecaller's statuses (App\Models\Lead::STATUSES there). */
    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'interested' => 'Interested',
        'follow_up' => 'Follow-up',
        'converted' => 'Converted',
        'lost' => 'Lost',
    ];

    /** The value of a choice that leaves Telecaller's status alone. */
    public const KEEP = 'keep';

    /** Unicrop's stages, agreed with the company on 2026-12-09. */
    private const DEFAULTS = [
        'database' => 'new',
        'cnr' => 'new',
        'initial contact' => 'contacted',
        'discussion' => 'interested',
        'sample request' => 'interested',
        'pi generated' => 'interested',
        'order started' => 'converted',
        'regular customer' => 'converted',
        'irregular customer' => 'converted',
        'purchase later' => 'follow_up',
        'not interested' => 'lost',
        'extra database' => 'new',
    ];

    /** Stage names of other companies: the first group with a keyword in the name wins ("not interested" before "interested"). */
    private const KEYWORDS = [
        'lost' => ['not interested', 'closed lost', 'lost', 'junk', 'invalid', 'wrong number', 'dead'],
        'converted' => ['closed won', 'won', 'converted', 'customer', 'order'],
        'follow_up' => ['follow-up', 'follow up', 'followup', 'call back', 'callback', 'purchase later'],
        'interested' => ['interested', 'qualified', 'discussion', 'negotiation', 'proposal', 'quotation', 'sample'],
        'contacted' => ['contacted', 'contact made', 'initial contact', 'connected'],
    ];

    public static function key(?string $stageName): string
    {
        return mb_strtolower(trim((string) $stageName));
    }

    /**
     * The Telecaller status for a stage name, or null when it should be left alone.
     *
     * @param  array<string, string>|null  $custom  telecaller_settings.lead_status_map
     */
    public static function forStage(?string $stageName, ?array $custom = null): ?string
    {
        $key = self::key($stageName);
        if ($key === '') {
            return null;
        }
        if ($custom && array_key_exists($key, $custom)) {
            $choice = $custom[$key];

            return array_key_exists($choice, self::STATUSES) ? $choice : null;   // "keep" and anything unknown
        }
        if (isset(self::DEFAULTS[$key])) {
            return self::DEFAULTS[$key];
        }
        foreach (self::KEYWORDS as $status => $needles) {
            foreach ($needles as $needle) {
                if (preg_match('/\b'.preg_quote($needle, '/').'/u', $key)) {   // starts at a word boundary: "order" is not in "border"
                    return $status;
                }
            }
        }

        return null;
    }

    /**
     * Every distinct stage name of a company (data source mirror pipelines left out) with the status it maps to now,
     * for the settings page.
     *
     * @param  array<string, string>|null  $custom
     * @return array<int, array{key: string, name: string, status: string, custom: bool}>
     */
    public static function table(int $adminId, ?array $custom = null): array
    {
        $pipelineIds = Pipeline::withoutGlobalScopes()->where('admin_id', $adminId)->whereNull('datasource_pipeline_id')->pluck('id');
        $rows = [];
        foreach (PiplelineStages::whereIn('pipeline_id', $pipelineIds)->orderBy('position')->orderBy('id')->get(['name']) as $stage) {
            $key = self::key($stage->name);
            if ($key === '' || isset($rows[$key])) {
                continue;
            }
            $rows[$key] = [
                'key' => $key,
                'name' => $stage->name,
                'status' => self::forStage($stage->name, $custom) ?? self::KEEP,
                'custom' => (bool) ($custom && array_key_exists($key, $custom)),
            ];
        }

        return array_values($rows);
    }
}
