<?php

namespace App\Services;

use App\Jobs\CreateFirstCallCard;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;

/**
 * Owner rule (19 Dec 2026, every company): when a lead comes into the CRM - created in any pipeline stage, or moved
 * from the Data Source into a pipeline - a manual call follow-up card "First call" is created on the Followup ›
 * Manual page, so somebody calls the new lead.
 *
 * The card is assigned to the pipeline's responsible user (Followup assigned_to); the Manual page already shows a
 * lead's cards only to the people who can see that lead (its user, the pipeline's responsibles, admins / managers).
 *
 * The card is made by a queued job ~2 minutes later (FIRST_CALL_CARD_DELAY seconds), and only when the lead still
 * has no call made and no open call follow-up (a night call, a Telecaller call or an agent may have booked one).
 * Only once per lead (timeline action first_call_card). Not for won / lost leads, not while the lead still sits in
 * the Data Source. Called from Lead::created and from
 * Lead::updated when stage_id changes. Off: FIRST_CALL_CARD=false (config/features.php → first_call_card).
 */
class FirstCallCard
{
    public const ACTION = 'first_call_card';

    /** @var array<int, bool> pipeline id => is a sales pipeline (not a Data Source mirror) */
    private static array $sales = [];

    /** Lead::created. */
    public static function onCreated(Lead $lead): void
    {
        self::schedule($lead, false);
    }

    /** Lead::updated with a new stage_id: only a move from the Data Source (or no stage) into a pipeline counts. */
    public static function onStageChanged(Lead $lead, ?int $fromStageId): void
    {
        $from = $fromStageId ? PiplelineStages::find($fromStageId) : null;
        if ($from && self::isSalesStage($from)) {
            return;                                           // moved inside the pipelines: it arrived earlier
        }
        self::schedule($lead, (bool) $from);
    }

    /** Cheap checks now; the card itself is made by a queued job a couple of minutes later. */
    private static function schedule(Lead $lead, bool $fromDataSource): void
    {
        if (! config('features.first_call_card', true) || in_array($lead->status, ['won', 'lost'], true)) {
            return;
        }
        $to = $lead->stage_id ? PiplelineStages::find($lead->stage_id) : null;
        if (! $to || ! self::isSalesStage($to)) {
            return;                                           // still in the Data Source
        }
        if (config('queue.default') === 'sync') {
            return;                                           // no queue worker (tests, local): nothing waits two minutes
        }
        CreateFirstCallCard::dispatch((int) $lead->id, $fromDataSource)
            ->delay(now()->addSeconds((int) config('features.first_call_card_delay', 120)))
            ->afterCommit();
    }

    /** The queued job: make the card unless the lead already has a call or an open call follow-up. */
    public static function create(int $leadId, bool $fromDataSource = false): ?Followup
    {
        $lead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->find($leadId);
        if (! $lead || ! config('features.first_call_card', true) || in_array($lead->status, ['won', 'lost'], true)) {
            return null;
        }
        $to = $lead->stage_id ? PiplelineStages::find($lead->stage_id) : null;
        if (! $to || ! self::isSalesStage($to)) {
            return null;
        }
        if (LeadHistory::where('lead_id', $lead->id)->where('action', self::ACTION)->exists()) {
            return null;                                      // first time only
        }
        $pipeline = Pipeline::find($to->pipeline_id);
        $where = ($pipeline->name ?? 'the pipeline').' › '.$to->name;

        $open = Followup::where('lead_id', $lead->id)->where('type', 'call')->whereIn('status', Followup::OPEN)->exists();
        $called = LeadHistory::where('lead_id', $lead->id)
            ->where(fn ($q) => $q->where('action', 'like', 'call\_%')->orWhere('action', 'like', 'incoming\_%'))->exists();
        if ($open || $called) {
            LeadHistory::create([
                'lead_id' => $lead->id, 'user_id' => null, 'action' => self::ACTION,
                'description' => 'New lead in '.$where.': no "First call" card, '.($called ? 'a call was already made' : 'a call follow-up is already open'),
                'meta' => ['followup_id' => null, 'to_stage_id' => $to->id],
            ]);

            return null;
        }

        $owner = self::responsible($pipeline, $lead);
        $card = Followup::create([
            'lead_id' => $lead->id,
            'stage_id' => $lead->stage_id,
            'type' => 'call',
            'followup_date' => now(),
            'title' => 'First call',
            'description' => 'New lead in '.$where.($fromDataSource ? ' (from the Data Source)' : '').'. Call the customer for the first time.',
            'priority' => in_array($lead->priority, Lead::PRIORITIES, true) ? $lead->priority : 'medium',
            'status' => 'in_progress',
            'is_manual' => true,
            'assigned_to' => $owner,
            'assigned_by' => 'auto',
            'assign_reason' => 'First call: responsible user of '.($pipeline->name ?? 'the pipeline'),
            'created_by' => $owner,
        ]);
        LeadHistory::create([
            'lead_id' => $lead->id, 'user_id' => null, 'action' => self::ACTION,
            'description' => 'New lead in '.$where.': manual call card "First call" created',
            'meta' => ['followup_id' => $card->id, 'to_stage_id' => $to->id],
        ]);

        return $card;
    }

    /**
     * The pipeline's responsible user gets the card: the lead's own user when they are a responsible of this
     * pipeline, else the pipeline's first responsible, else (no responsibles) the lead's user.
     */
    private static function responsible(?Pipeline $pipeline, Lead $lead): ?int
    {
        $ids = $pipeline ? $pipeline->responsibles()->orderBy('id')->pluck('responsible_id')->map(fn ($i) => (int) $i)->all() : [];
        if ($lead->assigned_to && in_array((int) $lead->assigned_to, $ids, true)) {
            return (int) $lead->assigned_to;
        }

        return $ids[0] ?? ($lead->assigned_to ? (int) $lead->assigned_to : null);
    }

    /** A stage of a normal pipeline (not a Data Source mirror pipeline). */
    private static function isSalesStage(PiplelineStages $stage): bool
    {
        $id = (int) $stage->pipeline_id;
        if (! array_key_exists($id, self::$sales)) {
            $p = Pipeline::find($id);
            self::$sales[$id] = $p && ! $p->datasource_pipeline_id;
        }

        return self::$sales[$id];
    }

    /** Tests and long-running workers: forget the cached pipelines. */
    public static function flush(): void
    {
        self::$sales = [];
    }
}
