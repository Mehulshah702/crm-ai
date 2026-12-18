<?php

namespace App\Services;

use App\Events\LeadStageChanged;
use App\Models\Category;
use App\Models\Contact;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Product;
use App\Models\WebsiteEvent;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Support\WebsiteEventCatalogue;
use Illuminate\Support\Facades\DB;

/**
 * Turns one inbound website event into a lead movement.
 *
 * Recognise the shopper, find the lead they already have, work out which stage
 * of *their own* pipeline the event maps to, then fire LeadStageChanged so
 * every stage-change rule the admin already configured runs by itself. That
 * last line is the point of the whole module: the website does not need to
 * know anything about WhatsApp, email or assignment.
 */
class WebsiteEventProcessor
{
    /** How many of the shopper's products the lead panel keeps. */
    private const MAX_PRODUCTS = 20;

    public function __construct(private WebsiteIntegration $integration) {}

    /**
     * Throws on an unexpected failure rather than swallowing it, so the pump
     * can decide between retrying and giving up. Anything the CRM declined to
     * do on purpose is not a failure and ends as "ignored" with a reason.
     */
    public function process(WebsiteEventLog $log): void
    {
        // A "send this WhatsApp message" request is not a lead movement. It talks to
        // WhatsApp, so it must NOT run inside the transaction below: if a later write
        // rolled back, the message would already be out and the retry would send it twice.
        if ($log->event === WebsiteWhatsappDelivery::EVENT) {
            app(WebsiteWhatsappDelivery::class)->deliver($this->integration, $log);

            return;
        }

        DB::transaction(fn () => $this->run($log));
    }

    private function run(WebsiteEventLog $log): void
    {
        $data = is_array($log->payload['data'] ?? null) ? $log->payload['data'] : [];

        $mapping = $this->integration->events()->where('event', $log->event)->first();

        if (!$mapping) {
            $this->finish($log, 'ignored', 'This website has no "' . $log->event . '" event. Check the spelling against the Events list.');

            return;
        }

        $mapping->forceFill([
            'last_received_at' => now(),
            'received_count'   => $mapping->received_count + 1,
        ])->save();

        $this->integration->forceFill(['last_event_at' => now()])->save();

        // --- who is this? ---------------------------------------------------
        $contact = $this->resolveContact($data);

        if (!$contact) {
            $this->finish($log, 'ignored', 'No phone or email in the payload, so there is nobody to create or recognise.');

            return;
        }

        $log->contact_id = $contact->id;

        // --- which lead? ----------------------------------------------------
        //
        // Only an OPEN lead is reused. A won or lost lead is a finished
        // journey: dragging it back would pull it out of the won column and
        // leave status and stage contradicting each other. A returning
        // customer gets a fresh lead instead.
        $lead = $contact->leads()->where('status', 'open')->latest('id')->first();

        $created = false;

        if (!$lead) {
            $lead = $this->createLead($contact, $mapping->stage_id);

            if (!$lead) {
                $this->finish($log, 'ignored', 'This website has no pipeline set, so no lead could be created. Set one in Settings.');

                return;
            }

            $created = true;
        }

        $log->lead_id = $lead->id;

        $this->applyData($lead, $contact, $data);

        // --- which stage? ---------------------------------------------------
        if (!$mapping->stage_id) {
            $this->recordActivity($lead, $mapping, $data);
            $this->finish($log, 'processed', 'Recorded against lead #' . $lead->id . '. This event is not pointed at a stage, so the lead did not move.');

            return;
        }

        $targetStageId = $this->resolveStageForPipeline($mapping->stage_id, $lead->pipeline_id);

        if (!$targetStageId) {
            $this->finish($log, 'ignored', 'No matching stage exists in pipeline "' . ($lead->pipeline->name ?? $lead->pipeline_id) . '".');

            return;
        }

        // A person moved this lead by hand a few days ago: stage events wait, so a deliberate placement is not
        // undone within a minute. Only the stage.* events are held; every other event is untouched.
        if (($hold = $mapping->holdDays()) > 0 && ($heldBy = $this->movedByHandWithin($lead, $hold))) {
            $this->recordActivity($lead, $mapping, $data, 'held: moved by hand ' . $heldBy . ', stage events wait ' . $hold . ' days');
            $this->finish($log, 'ignored', 'Skipped: somebody moved lead #' . $lead->id . ' to "' . ($lead->stage->name ?? '?') . '" by hand ' . $heldBy . ', and stage events wait ' . $hold . ' days after a manual move.');

            return;
        }

        // "Do it again" events (a daily delivery, a low wallet, a menu update)
        // are triggers, not steps of a journey, so none of the protections
        // below apply to them. Handled on their own so those rules stay exactly
        // as they were for every other event.
        if ($mapping->isRepeatable()) {
            $this->runRepeatable($log, $lead, $mapping, $targetStageId, $data);

            return;
        }

        if ($targetStageId === $lead->stage_id) {
            if (!$created) {
                $this->recordActivity($lead, $mapping, $data);
            }

            $this->finish($log, 'processed', $created
                ? 'Lead #' . $lead->id . ' created in "' . ($lead->stage->name ?? '?') . '".'
                : 'Lead #' . $lead->id . ' is already in this stage. Details updated.');

            return;
        }

        // A person dragging a lead outranks the website. Failure events are the
        // only ones that can pull a lead out of where it got to, and they stop
        // at a stage somebody chose by hand — the salesperson knows something
        // the shop's payment gateway does not.
        if ($mapping->isSetback() && $this->stageSetByHand($lead)) {
            $this->recordActivity($lead, $mapping, $data);
            $this->finish($log, 'ignored', 'Skipped: somebody moved lead #' . $lead->id . ' to "' . ($lead->stage->name ?? '?') . '" by hand, and a manual move outranks a website event.');

            return;
        }

        // Webhooks arrive late and out of order, and a shopper who has already
        // filled a cart keeps browsing. Neither may pull the lead back down the
        // funnel: the furthest thing they have done is what the stage means.
        // The activity is still written to the lead so the extra products the
        // shopper looked at show up in its details.
        if (!$mapping->isSetback() && $this->isBackwards($lead->stage_id, $targetStageId)) {
            // Unless the journey is over. A delivered order is a finished run,
            // so browsing again is the start of the next one and gets its own
            // lead rather than being thrown away.
            if ($this->journeyComplete($lead)) {
                $this->startNextJourney($log, $lead, $contact, $mapping, $data);

                return;
            }

            // A lead parked in a failure stage is not "further along" — those
            // stages sit at the end of the board but mean the opposite. Anything
            // on the selling path is progress from there, so it moves.
            if (!$this->onDetour($lead)) {
                $this->recordActivity($lead, $mapping, $data);
                $this->finish($log, 'ignored', 'Skipped: lead #' . $lead->id . ' is already further along, and this event only moves leads forward.');

                return;
            }
        }

        // --- move it --------------------------------------------------------
        $fromStage = $lead->stage;
        $toStage   = PiplelineStages::find($targetStageId);

        $lead->stage_id = $targetStageId;
        $lead->save();

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => null,
            'action'      => 'stage_changed',
            'description' => 'Moved to "' . ($toStage->name ?? $targetStageId) . '" by ' . $this->integration->name . ' (' . $mapping->label() . ')',
            'meta'        => [
                'from'      => $fromStage?->id,
                'from_name' => $fromStage?->name,
                'to'        => $targetStageId,
                'source'    => 'website_event',
                'website'   => $this->integration->name,
                'event'     => $mapping->event,
                'data'      => $data,
            ],
        ]);

        // Every WhatsApp / email / SMS / label / reminder rule the admin has
        // already set up hangs off this one line.
        event(new LeadStageChanged($lead));

        $this->finish($log, 'processed', 'Lead #' . $lead->id . ' moved from "' . ($fromStage->name ?? '—') . '" to "' . ($toStage->name ?? '—') . '".');
    }

    /**
     * Put the lead in the event's stage, from wherever it is, and run that
     * stage's rules. Always — including when the lead is already in the stage
     * and when it has only just been created, both of which the ordinary path
     * treats as "nothing happened". That is the whole point: a customer
     * delivered on Monday must be told about Tuesday's delivery too.
     *
     * The lead ends up in the stage of the latest message sent, so one lead per
     * customer doubles as a record of what they were last told.
     */
    private function runRepeatable(WebsiteEventLog $log, Lead $lead, WebsiteEvent $mapping, int $targetStageId, array $data): void
    {
        $fromStage = $lead->stage;
        $toStage   = PiplelineStages::find($targetStageId);
        $moved     = (int) $lead->stage_id !== $targetStageId;

        if ($moved) {
            $lead->stage_id = $targetStageId;
            $lead->save();

            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => null,
                'action'      => 'stage_changed',
                'description' => 'Moved to "' . ($toStage->name ?? $targetStageId) . '" by ' . $this->integration->name . ' (' . $mapping->label() . ')',
                'meta'        => [
                    'from'      => $fromStage?->id,
                    'from_name' => $fromStage?->name,
                    'to'        => $targetStageId,
                    'source'    => 'website_event',
                    'website'   => $this->integration->name,
                    'event'     => $mapping->event,
                    'data'      => $data,
                ],
            ]);
        } else {
            $this->recordActivity($lead, $mapping, $data, 'rules for "' . ($toStage->name ?? '—') . '" ran again');
        }

        $lead->unsetRelation('stage');

        event(new LeadStageChanged($lead));

        $this->finish($log, 'processed', $moved
            ? 'Lead #' . $lead->id . ' moved from "' . ($fromStage->name ?? '—') . '" to "' . ($toStage->name ?? '—') . '" and its rules ran.'
            : 'Lead #' . $lead->id . ' was already in "' . ($toStage->name ?? '—') . '"; its rules ran again.');
    }

    // ----------------------------------------------------------------- journey

    /**
     * The shopper is back after a delivered order. Their finished lead stays
     * where it is — it is the record of that order — and this event opens the
     * next one, so the funnel starts again at browse / cart / checkout.
     */
    private function startNextJourney(WebsiteEventLog $log, Lead $finished, Contact $contact, WebsiteEvent $mapping, array $data): void
    {
        $lead = $this->createLead($contact, $mapping->stage_id);

        if (!$lead) {
            $this->finish($log, 'ignored', 'This website has no pipeline set, so no lead could be created. Set one in Settings.');

            return;
        }

        $log->lead_id = $lead->id;

        // The value and the product belong to the new run, not the delivered one.
        $this->applyData($lead, $contact, $data);

        $this->recordActivity($finished, $mapping, $data, 'this order was delivered, so the activity opened lead #' . $lead->id);

        $this->finish($log, 'processed', 'Lead #' . $finished->id . ' was already delivered, so this started a new journey — lead #' . $lead->id . ' in "' . ($lead->stage->name ?? '?') . '".');
    }

    /**
     * Has this lead reached the finish line? That is the stage the website's
     * "delivered" event points at, so each site defines its own end without a
     * stage name being hardcoded anywhere.
     *
     * Asked of where the lead has actually been, not of board position. Failure
     * stages are usually parked at the far end of a pipeline, and a lead sitting
     * in "Payment Failed" has plainly not had anything delivered.
     */
    private function journeyComplete(Lead $lead): bool
    {
        $endStageId = $this->cycleEndStageId($lead->pipeline_id);

        if (!$endStageId) {
            return false;
        }

        if ((int) $lead->stage_id === $endStageId) {
            return true;
        }

        // Delivered, then moved on to feedback or a reorder stage: still done.
        return LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'stage_changed')
            ->pluck('meta')
            ->contains(fn ($meta) => is_array($meta) && (int) ($meta['to'] ?? 0) === $endStageId);
    }

    private function cycleEndStageId(?int $pipelineId): ?int
    {
        $endKey = WebsiteEventCatalogue::cycleEndKey();

        if (!$endKey) {
            return null;
        }

        $stageId = $this->integration->events()->where('event', $endKey)->value('stage_id');

        return $this->resolveStageForPipeline($stageId, $pipelineId);
    }

    /**
     * Is the lead sitting in one of the stages a failure event owns — payment
     * failed, cart abandoned, unsubscribed? Those are detours off the selling
     * path, so nothing about them counts as being "further along".
     */
    private function onDetour(Lead $lead): bool
    {
        $setbackStageIds = $this->integration->events
            ->filter(fn ($event) => $event->stage_id && $event->isSetback())
            ->map(fn ($event) => $this->resolveStageForPipeline($event->stage_id, $lead->pipeline_id))
            ->filter()
            ->all();

        return in_array((int) $lead->stage_id, array_map('intval', $setbackStageIds), true);
    }

    /**
     * "today", "2 days ago" ... when a person last moved this lead to another stage, if that was within $days days
     * and nothing but a person has moved it since (a website's own move does not count and does not reset it).
     */
    private function movedByHandWithin(Lead $lead, int $days): ?string
    {
        $last = LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'stage_changed')
            ->latest('id')
            ->first();

        if (!$last || $last->user_id === null || !$last->created_at || $last->created_at->lt(now()->subDays($days))) {
            return null;
        }

        $ago = (int) floor($last->created_at->diffInDays(now(), true));

        return $ago === 0 ? 'today' : $ago . ' day' . ($ago === 1 ? '' : 's') . ' ago';
    }

    /**
     * Whether the lead's current stage was chosen by a person rather than by a
     * website event. Manual moves carry the user who made them; everything this
     * module writes carries none, so the newest stage change answers it.
     */
    private function stageSetByHand(Lead $lead): bool
    {
        return LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'stage_changed')
            ->latest('id')
            ->value('user_id') !== null;
    }

    /**
     * Write the event onto the lead's own timeline when it did not move it.
     *
     * A shopper adding a fourth item to a full cart, or looking at two more
     * products after checking out, is worth knowing on the call even though the
     * stage stays put — which is the whole reason a held-back event is recorded
     * rather than dropped.
     */
    private function recordActivity(Lead $lead, WebsiteEvent $mapping, array $data, ?string $outcome = null): void
    {
        $description = $mapping->label() . ' on ' . $this->integration->name;

        if ($product = $this->str($data['product_name'] ?? null)) {
            $description .= ' — ' . $product;
        }

        $description .= ' — ' . ($outcome ?? 'lead stayed in "' . ($lead->stage->name ?? '—') . '"');

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => null,
            'action'      => 'website_activity',
            'description' => $description,
            'meta'        => [
                'source'  => 'website_event',
                'website' => $this->integration->name,
                'event'   => $mapping->event,
                'stage'   => $lead->stage_id,
                'data'    => $data,
            ],
        ]);
    }

    // ---------------------------------------------------------------- identity

    /**
     * Match an existing contact by phone, then email — that step is what stops
     * the website creating a duplicate of someone the team already called.
     * Failing both, create the contact.
     */
    private function resolveContact(array $data): ?Contact
    {
        $adminId = $this->integration->admin_id;
        $phone   = $this->str($data['phone'] ?? null);
        $email   = $this->str($data['email'] ?? null);

        if ($phone === null && $email === null) {
            return null;
        }

        $contact = $phone !== null ? $this->findByPhone($adminId, $phone) : null;

        if (!$contact && $email !== null) {
            $contact = ContactCompanyEmail::whereNull('company_id')
                ->whereNotNull('contact_id')
                ->where('email', $email)
                ->whereHas('contact', fn ($q) => $q->where('admin_id', $adminId))
                ->orderBy('id')
                ->first()?->contact;
        }

        if (!$contact) {
            return $this->createContact($data, $phone, $email);
        }

        $this->addMissingDetails($contact, $phone, $email);

        return $contact;
    }

    /**
     * Phone numbers are stored however whoever typed them felt that day:
     * "+91 98765 43210", "098765-43210", "9876543210". Compare the last ten
     * digits, which is the part that actually identifies an Indian mobile,
     * with the separators stripped on both sides.
     */
    private function findByPhone(int $adminId, string $phone): ?Contact
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) < 10) {
            return null;
        }

        $last10 = substr($digits, -10);

        return ContactCompanyPhone::whereNull('company_id')
            ->whereNotNull('contact_id')
            ->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE ?",
                ['%' . $last10]
            )
            ->whereHas('contact', fn ($q) => $q->where('admin_id', $adminId))
            ->orderBy('id')
            ->first()?->contact;
    }

    private function createContact(array $data, ?string $phone, ?string $email): Contact
    {
        $contact = Contact::create(array_filter([
            'name'       => $this->str($data['name'] ?? null) ?? ($email ? explode('@', $email)[0] : 'Website visitor'),
            'admin_id'   => $this->integration->admin_id,
            'created_by' => $this->integration->admin_id,
            'source_id'  => $this->integration->source_id,
            'city'       => $this->str($data['city'] ?? null),
            'state'      => $this->str($data['state'] ?? null),
            'zip_code'   => $this->str($data['zip_code'] ?? null),
            'address'    => $this->str($data['address'] ?? null),
        ], fn ($v) => $v !== null));

        if ($phone !== null) {
            $contact->phones()->create(['phone' => $phone, 'type' => 'Personal']);
        }
        if ($email !== null) {
            $contact->emails()->create(['email' => $email, 'type' => 'Personal']);
        }

        return $contact;
    }

    /**
     * Add a phone or email the website knows but the CRM does not. Never
     * overwrites what is there — a salesperson's correction outranks the site.
     */
    private function addMissingDetails(Contact $contact, ?string $phone, ?string $email): void
    {
        if ($phone !== null && !$this->contactHasPhone($contact, $phone)) {
            $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
        }

        if ($email !== null && !$contact->emails()->where('email', $email)->exists()) {
            $contact->emails()->create(['email' => $email, 'type' => 'Other']);
        }
    }

    /** Compared on digits, so "+91 98765 43210" is not added next to "9876543210". */
    private function contactHasPhone(Contact $contact, string $phone): bool
    {
        $incoming = substr(preg_replace('/\D/', '', $phone), -10);

        return $contact->phones
            ->contains(fn ($row) => substr(preg_replace('/\D/', '', (string) $row->phone), -10) === $incoming);
    }

    // -------------------------------------------------------------------- lead

    private function createLead(Contact $contact, ?int $stageId): ?Lead
    {
        // A returning customer stays with the person who handled them last —
        // the rep who won the first order should get the repeat business,
        // rather than the customer being reassigned to a stranger.
        $previous   = $contact->leads()->latest('id')->first();
        $pipelineId = $previous?->pipeline_id ?? $this->integration->pipeline_id;

        if (!$pipelineId) {
            return null;
        }

        $resolvedStage = $this->resolveStageForPipeline($stageId, $pipelineId)
            ?? PiplelineStages::where('pipeline_id', $pipelineId)->orderBy('position')->value('id');

        if (!$resolvedStage) {
            return null;
        }

        $sequence = $previous ? ' #' . ($contact->leads()->count() + 1) : '';

        $attributes = [
            'contact_id'  => $contact->id,
            'source_id'   => $this->integration->source_id,
            'title'       => $contact->name . ' — ' . $this->integration->name . $sequence,
            'assigned_to' => $previous?->assigned_to ?? $this->pickAssignee($pipelineId),
            'pipeline_id' => $pipelineId,
            'stage_id'    => $resolvedStage,
            'status'      => 'open',
            'priority'    => 'medium',
            'admin_id'    => $this->integration->admin_id,
        ];

        if ($previous) {
            // Deliberate repeat-business journey after a closed lead (see startNextJourney).
            $lead = \App\Services\LeadDuplicateGuard::without(fn () => Lead::create($attributes));
        } else {
            // The number / email may already be a lead under another contact record: use it.
            [$lead, $created] = \App\Services\LeadDuplicateGuard::createOrExisting($attributes);
            if (!$created) {
                return $lead;
            }
        }

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => null,
            'action'      => 'created',
            'description' => $previous
                ? 'Repeat business from ' . $this->integration->name . ' — previous lead #' . $previous->id . ' was ' . $previous->status
                : 'Lead created from ' . $this->integration->name,
            'meta' => array_filter([
                'source'           => 'website_event',
                'website'          => $this->integration->name,
                'previous_lead_id' => $previous?->id,
            ]),
        ]);

        return $lead;
    }

    /** The website's chosen person, else whoever is responsible for the pipeline. */
    private function pickAssignee(int $pipelineId): ?int
    {
        if ($this->integration->default_assignee_id) {
            return $this->integration->default_assignee_id;
        }

        $pipeline = Pipeline::with('responsibleUsers')->find($pipelineId);

        return $pipeline?->responsibleUsers->first()?->id ?? $pipeline?->admin_id;
    }

    // ------------------------------------------------------------------- stage

    /**
     * Map the stage an admin picked onto the equivalent stage inside the
     * lead's own pipeline, via master_stage_id. This is what puts the lead on
     * the right employee's board instead of dragging it to another pipeline.
     */
    private function resolveStageForPipeline(?int $stageId, ?int $pipelineId): ?int
    {
        if (!$stageId || !$pipelineId) {
            return null;
        }

        $stage = PiplelineStages::find($stageId);

        if (!$stage) {
            return null;
        }

        if ((int) $stage->pipeline_id === (int) $pipelineId) {
            return $stage->id;
        }

        $masterId = $stage->master_stage_id ?? $stage->id;

        return PiplelineStages::where('pipeline_id', $pipelineId)
            ->where(fn ($q) => $q->where('master_stage_id', $masterId)->orWhere('id', $masterId))
            ->value('id');
    }

    private function isBackwards(?int $currentStageId, int $targetStageId): bool
    {
        if (!$currentStageId) {
            return false;
        }

        $current = $this->stagePosition($currentStageId);
        $target  = $this->stagePosition($targetStageId);

        return $current !== null && $target !== null && $target < $current;
    }

    /** Where a stage sits in its pipeline; the whole notion of forward. */
    private function stagePosition(?int $stageId): ?int
    {
        if (!$stageId) {
            return null;
        }

        $position = PiplelineStages::where('id', $stageId)->value('position');

        return $position === null ? null : (int) $position;
    }

    // -------------------------------------------------------------------- data

    /** Order value on the lead, and the catch-all bag so nothing is lost. */
    private function applyData(Lead $lead, Contact $contact, array $data): void
    {
        $value = $data['value'] ?? null;

        if (is_numeric($value) && (float) $value !== (float) $lead->value) {
            $lead->value = (float) $value;
            $lead->save();
        }

        if ($data === []) {
            return;
        }

        $meta     = $contact->meta_detail ?? [];
        $previous = is_array($meta['website'][$this->integration->name] ?? null)
            ? $meta['website'][$this->integration->name]
            : [];

        $entry = $data + ['last_seen_at' => now()->toIso8601String()];

        // Everything the shopper has shown interest in, oldest first, because a
        // second item added to the cart says as much as the first. The single
        // "product" key stays alongside it as the most recent one, which is what
        // a follow-up message names.
        $entry['products'] = is_array($previous['products'] ?? null) ? $previous['products'] : [];

        if ($product = $this->resolveProduct($data)) {
            $entry['product'] = [
                'crm_id'       => $product->id,
                'name'         => $product->name,
                'sku'          => $product->sku,
                'sale_price'   => $product->sale_price,
                'in_catalogue' => !$product->wasRecentlyCreated,
                'seen_at'      => now()->toIso8601String(),
            ];

            $entry['products'] = $this->rememberProduct($entry['products'], $entry['product']);
        } elseif (isset($previous['product'])) {
            // Most events carry no product — a checkout or a delivery update
            // says nothing about what the shopper was looking at. Carrying the
            // last known one forward is what lets a follow-up message still
            // name the item they came for, hours and several events later.
            $entry['product'] = $previous['product'];
        }

        if ($entry['products'] === []) {
            unset($entry['products']);
        }

        $meta['website'][$this->integration->name] = $entry;
        $contact->meta_detail = $meta;
        $contact->save();
    }

    /**
     * Add a product to the shopper's list, or move it to the end if they have
     * come back to it. Capped, because the list is a sales aid on one screen,
     * not a browsing archive.
     *
     * @param  array<int, array<string, mixed>>  $products
     * @return array<int, array<string, mixed>>
     */
    private function rememberProduct(array $products, array $product): array
    {
        $products = array_values(array_filter(
            $products,
            fn ($seen) => is_array($seen) && ($seen['crm_id'] ?? null) !== ($product['crm_id'] ?? null)
        ));

        $products[] = $product;

        return array_slice($products, -self::MAX_PRODUCTS);
    }

    // ----------------------------------------------------------------- product

    /**
     * Turn the website's own product id into a CRM product.
     *
     * The catalogue is already keyed by external_id for shops that sync their
     * products in, so a viewed item usually resolves to a row the sales team
     * knows. When it does not — a product added on the site since the last
     * sync, or a shop that never synced at all — the product is created rather
     * than dropped, because "which item were they looking at" is the whole
     * value of a browse event to whoever picks up the call.
     *
     * Created rows deliberately carry no product_api_source_id: they are not
     * owned by a sync, so the sync's prune leaves them alone.
     */
    private function resolveProduct(array $data): ?Product
    {
        $externalId = $this->str($data['product_id'] ?? null);
        $name       = $this->str($data['product_name'] ?? null);

        if ($externalId === null && $name === null) {
            return null;
        }

        $adminId = $this->integration->admin_id;

        // Try every way the same product could already be here before adding
        // one. A shop that syncs its catalogue by API numbers products in its
        // own id space, and there is no guarantee the id on a browse event
        // lines up with it — so falling back to the SKU and then the name is
        // what stops a second "Glutathione gummies (black current)" appearing
        // beside the one the sync already imported.
        if ($externalId !== null) {
            $product = Product::where('admin_id', $adminId)
                ->where(fn ($q) => $q->where('external_id', $externalId)->orWhere('sku', $externalId))
                ->first();

            if ($product) {
                return $product;
            }
        }

        if ($name !== null) {
            $product = Product::where('admin_id', $adminId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
                ->first();

            if ($product) {
                $this->rememberExternalId($product, $externalId);

                return $product;
            }
        }

        return Product::create([
            'name'        => $name ?? ('Website product ' . $externalId),
            'category_id' => $this->websiteCategoryId($adminId),
            'sale_price'  => is_numeric($data['value'] ?? null) ? (float) $data['value'] : null,
            'admin_id'    => $adminId,
            'created_by'  => $adminId,
            'description' => 'Added automatically from ' . $this->integration->name . '.',
        ] + $this->identityColumns($externalId));
    }

    /**
     * Where the website's product id belongs.
     *
     * external_id is a numeric column, because the product sync fills it with a
     * remote row id. Shops send SKUs there just as often ("SKU-551"), and those
     * have to land in sku instead — writing one into external_id is a database
     * error that fails the whole event. Both columns are searched on the way in,
     * so either way the next event finds the same product.
     *
     * @return array<string, string>
     */
    private function identityColumns(?string $externalId): array
    {
        if ($externalId === null) {
            return [];
        }

        return ctype_digit($externalId)
            ? ['external_id' => $externalId]
            : ['sku' => $externalId];
    }

    /**
     * Matched by name, so record the website's id to make the next lookup a
     * direct hit instead of a string comparison.
     *
     * Only ever fills a blank on a product no sync owns. Writing an id onto a
     * synced row would collide with the (source, external_id) key the sync
     * relies on, and silently break the next import.
     */
    private function rememberExternalId(Product $product, ?string $externalId): void
    {
        if ($externalId === null || $product->product_api_source_id !== null) {
            return;
        }

        $columns = $this->identityColumns($externalId);
        $column  = array_key_first($columns);

        if ($column === null || $product->{$column} !== null) {
            return;
        }

        $product->forceFill($columns)->save();
    }

    /** Matches the name the product sync uses, so both land in one place. */
    private function websiteCategoryId(int $adminId): int
    {
        return Category::firstOrCreate(
            ['admin_id' => $adminId, 'name' => 'Uncategorized'],
            ['created_by' => $adminId]
        )->id;
    }

    // ------------------------------------------------------------------- utils

    private function finish(WebsiteEventLog $log, string $status, string $outcome): void
    {
        $log->forceFill([
            'status'     => $status,
            'outcome'    => $outcome,
            'claimed_at' => null,
        ])->save();
    }

    private function str(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
