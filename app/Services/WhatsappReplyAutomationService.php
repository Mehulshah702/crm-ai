<?php

namespace App\Services;

use App\Jobs\SendWhatsappReplyJob;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReplyAutomation;
use App\Models\WhatsappReplyAutomationLog;
use App\Models\WhatsappReplyMessage;
use App\Models\WhatsappReplyRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decides how to answer an inbound WhatsApp reply.
 *
 * The flow, once the webhook has stored a customer's reply:
 *
 *   1. Work out which of OUR templates they are replying to. MSG91 echoes the
 *      original send's requestId on a quote-reply, which is exact; otherwise the
 *      most recent template we sent that number is the best available anchor.
 *   2. Collect EVERY active automation configured for that template (a catch-all
 *      automation with no trigger template covers "customer messaged us first").
 *   3. For each of them, pick the branch: the AI resolver first when the
 *      automation asks for it, then the keyword rules in order, then that
 *      automation's fallback.
 *   4. Queue an answer per matching automation, one log row each.
 *
 * Automations are independent responders, not a decision tree. A keyword rule
 * and a "reply to anything" rule both legitimately cover the same message, and
 * the customer receives both answers. Branches WITHIN one automation are still
 * first-match-wins, because a branch list IS a decision tree.
 *
 * Every path writes a log row — including "nothing was sent" — because the
 * unique (whatsapp_message_id, whatsapp_reply_automation_id) pair on that table
 * is what stops a webhook retry from making one automation answer twice.
 *
 * Chaining is the point, not an accident: when the answer is template Y and
 * another automation is triggered by Y, the customer's next reply moves them one
 * step further down the sequence. The cooldown and per-contact cap on each
 * automation are what keep that bounded.
 */
class WhatsappReplyAutomationService
{
    /** How far back a send can be and still count as "what they are replying to". */
    private const ATTRIBUTION_WINDOW_DAYS = 7;

    /**
     * Entry point, called from the MSG91 webhook once a reply has been stored.
     *
     * Never throws: an automation problem must not fail the webhook, or MSG91
     * retries the delivery and the reply is stored twice.
     */
    public static function handleInbound(WhatsappMessage $inbound): void
    {
        try {
            (new self())->process($inbound);
        } catch (Throwable $e) {
            Log::error('WhatsappReplyAutomation: failed for inbound message #' . $inbound->id . ': ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    private function process(WhatsappMessage $inbound): void
    {
        if ($inbound->direction !== 'inbound' || !$inbound->admin_id) {
            return;
        }

        // Cheap pre-check; the unique index below is the real guarantee.
        if (WhatsappReplyAutomationLog::where('whatsapp_message_id', $inbound->id)->exists()) {
            return;
        }

        $phone = (string) $inbound->phone;
        if (trim($phone) === '') {
            $this->log($inbound, null, null, 'none', 'skipped', 'no_phone');
            return;
        }

        $body        = $this->normalize((string) $inbound->body);
        $templateId  = $this->resolveSourceTemplateId($inbound);
        $automations = $this->candidateAutomations((int) $inbound->admin_id, $templateId, $inbound->lead, $inbound->contact);

        if ($automations->isEmpty()) {
            Log::info("ReplyAutomation: no active rule covers message #{$inbound->id}"
                . ($templateId ? " (replying to template #{$templateId})" : ' (no template attribution)') . '.');

            $this->log($inbound, null, null, 'none', 'skipped', 'no_automation');
            return;
        }

        Log::info("ReplyAutomation: message #{$inbound->id} \"" . mb_substr($body, 0, 60) . '" — '
            . $automations->count() . ' rule(s) to try, in order: '
            . $automations->map(fn ($a) => "#{$a->id} {$a->name}")->implode(', '));

        $lastReason = null;
        $answered   = 0;

        // Every automation that matches gets to answer. They are independent
        // responders, not a decision tree: a keyword rule and a catch-all "reply
        // to anything" rule both legitimately cover the same message, and the
        // customer is meant to receive both. Branches WITHIN one automation are
        // still first-match-wins — that part is a decision tree.
        foreach ($automations as $automation) {
            if ($reason = $this->guardReason($automation, $phone)) {
                Log::info("ReplyAutomation: rule #{$automation->id} held back ({$reason}).");
                $lastReason = $reason;
                continue;
            }

            // AI mode does not use branches at all: the model is shown the whole
            // library and names the answer directly.
            //
            // The decision is DEFERRED to the queue rather than made here. This
            // runs inside the MSG91 webhook, and a model can take 10-20 seconds
            // to answer — long enough for the webhook to time out and be retried.
            // Queueing it lets the webhook return immediately and gives the model
            // as long as it needs.
            if ($automation->match_mode === 'ai') {
                // AI switched off for this lead in the lead panel: no AI answer.
                if (! \App\Services\LeadAi::enabled($inbound->lead_id ? (int) $inbound->lead_id : null)) {
                    Log::info("ReplyAutomation: rule #{$automation->id} skipped — AI is off for lead #{$inbound->lead_id}.");
                    \App\Services\LeadAi::logBlocked((int) $inbound->lead_id, 'AI blocked: AI auto-reply not sent because AI is off for this lead', ['source' => 'reply_automation'], 30);
                    $lastReason = 'ai_off_for_lead';
                    continue;
                }
                $log = $this->log($inbound, $automation, null, 'ai', 'queued', null, null);

                if (!$log) {
                    continue;
                }

                $answered++;
                SendWhatsappReplyJob::dispatch($log->id);

                Log::info("ReplyAutomation: rule #{$automation->id} — AI decision queued for message #{$inbound->id}.");
                continue;
            }

            $match = $this->resolveMatch($automation, $body, $inbound);
            if (!$match) {
                Log::info("ReplyAutomation: rule #{$automation->id} has no branch for this reply.");
                $lastReason = 'no_match';
                continue;
            }

            [$rule, $matchedBy] = $match;

            $actionType = $rule
                ? $rule->action_type
                : ($automation->fallback_action === 'none' ? null : $automation->fallback_action);

            if (!$actionType) {
                $lastReason = 'no_match';
                continue;
            }

            $log = $this->log($inbound, $automation, $rule, $matchedBy, 'queued', null, $actionType);
            if (!$log) {
                // Another worker already logged this reply for THIS automation.
                // The others may still be unclaimed, so keep going.
                continue;
            }

            $answered++;

            $delay = $rule?->delayMinutes() ?? 0;

            $delay > 0
                ? SendWhatsappReplyJob::dispatch($log->id)->delay(now()->addMinutes($delay))
                : SendWhatsappReplyJob::dispatch($log->id);

            // A branch can carry a scheduled sequence of further messages after
            // its own answer — queued now, off the same inbound reply, so the
            // customer never has to reply again to advance it.
            if ($rule && $rule->steps->isNotEmpty()) {
                $this->queueFollowUpSteps($inbound, $automation, $rule, $delay);
            }

            $sends = $rule
                ? ($rule->action_type === 'template' ? "template #{$rule->reply_template_id}" : '"' . mb_substr((string) $rule->reply_text, 0, 60) . '"')
                : "the fallback ({$automation->fallback_action})";

            // An unnamed branch is common, so fall back to its matcher rather
            // than logging an empty pair of quotes.
            $branch = $rule ? ($rule->label ?: $rule->matchSummary()) : null;

            Log::info("ReplyAutomation: MATCHED rule #{$automation->id}"
                . ($rule ? " branch \"{$branch}\" ({$matchedBy})" : " fallback ({$matchedBy})")
                . " — queued {$sends}"
                . ($delay > 0 ? " to send in {$delay} min." : ' to send now.')
                . ' Delivery waits for the queue worker.');
        }

        if ($answered > 0) {
            Log::info("ReplyAutomation: message #{$inbound->id} answered by {$answered} rule(s).");
            return;
        }

        Log::info("ReplyAutomation: nothing answered message #{$inbound->id} (" . ($lastReason ?? 'no_match') . ').');

        $this->log($inbound, $automations->first(), null, 'none', 'skipped', $lastReason ?? 'no_match');
    }

    /**
     * Queue a branch's scheduled follow-ups, one log + one delayed job each.
     *
     * Delay is CUMULATIVE, starting from the branch's own delay: a step's
     * "10 minutes" means 10 minutes after the previous send in the sequence,
     * not 10 minutes after the inbound reply — same convention as
     * EvaluateStageChangeRules' stage-change-rule steps. Each step is
     * dispatched independently at match time; nothing waits for the primary
     * answer (or an earlier step) to actually finish sending, so a transient
     * failure on one message never silently swallows the ones after it.
     */
    private function queueFollowUpSteps(
        WhatsappMessage $inbound,
        WhatsappReplyAutomation $automation,
        WhatsappReplyRule $rule,
        int $baseDelayMinutes
    ): void {
        $cumulative = $baseDelayMinutes;

        foreach ($rule->steps as $step) {
            $cumulative += $step->delayMinutes();

            $log = $this->log($inbound, $automation, $rule, 'keyword', 'queued', null, $step->action_type, null, null, $step->id);
            if (!$log) {
                continue;
            }

            $cumulative > 0
                ? SendWhatsappReplyJob::dispatch($log->id)->delay(now()->addMinutes($cumulative))
                : SendWhatsappReplyJob::dispatch($log->id);

            Log::info("ReplyAutomation: rule #{$automation->id} branch \"" . ($rule->label ?: $rule->matchSummary())
                . "\" — queued follow-up step #{$step->id} to send " . ($cumulative > 0 ? "in {$cumulative} min." : 'now.'));
        }
    }

    /**
     * Which branch answers this reply, or null when none does.
     *
     * @return array{0: ?WhatsappReplyRule, 1: string}|null  [rule (null = fallback), matched_by]
     */
    private function resolveMatch(WhatsappReplyAutomation $automation, string $body, WhatsappMessage $inbound): ?array
    {
        $rules = $automation->activeRules;

        // AI mode is handled before this point, straight off the library. Reaching
        // here in AI mode means the model could not answer, and its rules carry no
        // keywords, so only the fallback is left.
        if ($automation->match_mode === 'ai') {
            return $automation->fallback_action !== 'none' ? [null, 'fallback'] : null;
        }

        foreach ($rules as $rule) {
            if ($rule->matches($body)) {
                return [$rule, 'keyword'];
            }
        }

        if ($automation->fallback_action !== 'none') {
            return [null, 'fallback'];
        }

        return null;
    }

    /**
     * The template this reply is answering.
     *
     * The request_id path is exact — MSG91 echoes the original send's id when the
     * customer quote-replies — so it is tried first. Failing that, the most
     * recent template we sent that number inside the attribution window is the
     * message they are almost certainly responding to.
     */
    private function resolveSourceTemplateId(WhatsappMessage $inbound): ?int
    {
        $meta      = is_array($inbound->meta) ? $inbound->meta : [];
        $requestId = $meta['request_id'] ?? null;
        $last10    = substr(preg_replace('/\D/', '', (string) $inbound->phone) ?? '', -10);

        if ($requestId) {
            $exact = WhatsappMessage::where('direction', 'outbound')
                ->where('admin_id', $inbound->admin_id)
                ->where('provider_message_id', $requestId)
                ->whereNotNull('whatsapp_api_template_id')
                ->latest('id')
                ->first();

            if ($exact) {
                return (int) $exact->whatsapp_api_template_id;
            }
        }

        if (strlen($last10) < 10) {
            return null;
        }

        $replyAt = $inbound->sent_at ?? $inbound->created_at ?? now();

        $recent = WhatsappMessage::where('direction', 'outbound')
            ->where('admin_id', $inbound->admin_id)
            ->where('phone', 'like', '%' . $last10)
            ->whereNotNull('whatsapp_api_template_id')
            ->where('created_at', '>=', $replyAt->copy()->subDays(self::ATTRIBUTION_WINDOW_DAYS))
            ->where('created_at', '<=', $replyAt)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        return $recent ? (int) $recent->whatsapp_api_template_id : null;
    }

    /**
     * Active automations that could answer this reply, MOST SPECIFIC FIRST.
     *
     * All of them get to answer now, so the order no longer decides who wins —
     * it decides the order the messages go out in. Specific first is still the
     * right sequence: the customer should read "here is the price list" before a
     * generic "thanks for getting in touch". Two levels:
     *
     *   1. Trigger — one bound to the template that was actually sent comes
     *      before a catch-all bound to no template at all.
     *   2. Rules — an automation that reads what the customer wrote comes before
     *      one whose rules answer anything.
     *
     * Sorted in PHP rather than SQL because level 2 depends on the loaded rules.
     *
     * A third filter runs after the query: an automation scoped to a pipeline
     * or a subset of its stages (see WhatsappReplyAutomation::appliesTo()) is
     * dropped unless the lead or data-source contact this reply was
     * attributed to sits inside that scope.
     */
    private function candidateAutomations(int $adminId, ?int $templateId, ?Lead $lead, ?Contact $contact)
    {
        [$eligible, $excluded] = WhatsappReplyAutomation::with(['activeRules.steps'])
            ->where('admin_id', $adminId)
            ->where('channel', 'whatsapp')
            ->where('status', 'active')
            ->where(function ($q) use ($templateId) {
                $q->whereNull('trigger_template_id');
                if ($templateId) {
                    $q->orWhere('trigger_template_id', $templateId);
                }
            })
            ->get()
            ->partition(fn (WhatsappReplyAutomation $a) => $a->appliesTo($lead, $contact));

        if ($excluded->isNotEmpty()) {
            Log::info('ReplyAutomation: pipeline/stage scope excluded ' . $excluded->count() . ' rule(s): '
                . $excluded->map(fn ($a) => "#{$a->id} {$a->name}")->implode(', ') . '.');
        }

        return $eligible
            ->sortBy(fn (WhatsappReplyAutomation $a) => [
                $a->trigger_template_id === null ? 1 : 0,
                self::isCatchAll($a) ? 1 : 0,
                $a->id,
            ])
            ->values();
    }

    /**
     * True when the automation answers every reply without reading it — every
     * active rule matches anything, or it has none and leans on its fallback.
     *
     * Used both for ordering above and by the index page to warn that a rule
     * behind one of these can never run.
     */
    public static function isCatchAll(WhatsappReplyAutomation $automation): bool
    {
        $rules = $automation->relationLoaded('activeRules')
            ? $automation->activeRules
            : $automation->activeRules()->get();

        return !$rules->contains(fn (WhatsappReplyRule $rule) => $rule->match_type !== 'any');
    }

    /**
     * Why this automation must stay quiet for this number right now, or null when
     * it is free to answer.
     *
     * Both limits are per automation per phone, so a customer working through a
     * sequence still gets each step — it is one automation firing repeatedly at
     * the same person that gets throttled.
     */
    private function guardReason(WhatsappReplyAutomation $automation, string $phone): ?string
    {
        $last10 = substr(preg_replace('/\D/', '', $phone) ?? '', -10);
        if (strlen($last10) < 10) {
            return 'no_phone';
        }

        $base = fn () => WhatsappReplyAutomationLog::where('whatsapp_reply_automation_id', $automation->id)
            ->where('phone', 'like', '%' . $last10)
            ->whereIn('status', ['queued', 'sent']);

        if ($automation->cooldown_minutes > 0) {
            // Follow-up steps excluded: cooldown throttles how often the
            // automation re-TRIGGERS on a new customer message, and a
            // scheduled follow-up isn't a new trigger — it was already
            // decided the moment the branch matched.
            $recent = (clone $base())
                ->whereNull('whatsapp_reply_rule_step_id')
                ->where('created_at', '>=', now()->subMinutes($automation->cooldown_minutes))
                ->exists();

            if ($recent) {
                return 'cooldown';
            }
        }

        if ($automation->max_replies_per_contact > 0) {
            // Follow-up steps DO count here, deliberately, unlike cooldown
            // above: this is "max replies", i.e. a cap on how many real
            // WhatsApp messages a contact receives from this automation, not
            // on how many times it was triggered.
            $count = (clone $base())
                ->where('created_at', '>=', now()->subDay())
                ->count();

            if ($count >= $automation->max_replies_per_contact) {
                return 'cap_reached';
            }
        }

        return null;
    }

    /**
     * Record the decision. Returns null when another worker logged this same
     * inbound message first — the unique index is the authority, so losing that
     * race means the reply is already handled.
     */
    private function log(
        WhatsappMessage $inbound,
        ?WhatsappReplyAutomation $automation,
        ?WhatsappReplyRule $rule,
        string $matchedBy,
        string $status,
        ?string $reason = null,
        ?string $actionType = null,
        ?int $replyMessageId = null,
        ?int $replyTemplateId = null,
        ?int $stepId = null
    ): ?WhatsappReplyAutomationLog {
        try {
            return WhatsappReplyAutomationLog::create([
                'admin_id'                     => $inbound->admin_id,
                'whatsapp_reply_automation_id' => $automation?->id,
                'whatsapp_reply_rule_id'       => $rule?->id,
                'whatsapp_reply_rule_step_id'  => $stepId,
                'whatsapp_message_id'          => $inbound->id,
                'lead_id'                      => $inbound->lead_id,
                'contact_id'                   => $inbound->contact_id,
                'phone'                        => $inbound->phone,
                'inbound_body'                 => $inbound->body,
                'matched_by'                   => $matchedBy,
                'action_type'                  => $actionType,
                // Set only for an AI decision, which names a library answer
                // directly instead of pointing at a rule branch.
                'reply_message_id'             => $replyMessageId,
                'reply_template_id'            => $replyTemplateId,
                'status'                       => $status,
                'reason'                       => $reason,
            ]);
        } catch (QueryException $e) {
            Log::info("WhatsappReplyAutomation: inbound #{$inbound->id} already logged, skipping.");
            return null;
        }
    }

    /** Lower-case, collapse whitespace — the reply was typed on a phone. */
    private function normalize(string $body): string
    {
        return self::normalizeBody($body);
    }

    /** Same normalisation, reachable from the queue where the AI decision happens. */
    public static function normalizeBody(string $body): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($body)) ?? '');
    }
}
