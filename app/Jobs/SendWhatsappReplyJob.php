<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReplyAutomationLog;
use App\Models\WhatsappReplyMessage;
use App\Models\WhatsappReplyRule;
use App\Models\WhatsappReplyRuleStep;
use App\Services\AiReplyResolver;
use App\Services\WhatsappApiService;
use App\Services\WhatsappReplyAutomationService;
use App\Services\WhatsappSession;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends the answer that WhatsappReplyAutomationService decided on.
 *
 * The decision is already recorded — this job is handed a log row and does the
 * sending, so a delayed reply survives a restart and every outcome lands back on
 * the same row. It re-reads the automation and rule at run time rather than
 * capturing them, so editing an automation while a delayed reply is in flight
 * sends the current version, not a stale copy.
 */
class SendWhatsappReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 20;

    // The AI decision happens in here now, and a reasoning model can take well
    // over a minute. The default 60s would kill the job mid-call.
    public int $timeout = 180;

    public function __construct(public int $logId)
    {
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $log = WhatsappReplyAutomationLog::with([
            'automation.fallbackMessage', 'rule.replyTemplate', 'rule.replyMessage',
            'step.replyTemplate', 'step.replyMessage',
            'replyMessage', 'replyTemplate',
        ])->find($this->logId);

        if (!$log) {
            Log::warning("SendWhatsappReplyJob: log #{$this->logId} not found.");
            return;
        }

        // A retry of an already-sent reply would double-message the customer.
        if ($log->status !== 'queued') {
            return;
        }

        $automation = $log->automation;
        if (!$automation) {
            $this->skip($log, 'no_automation');
            return;
        }

        // Deactivating an automation must also stop the replies it already
        // queued — otherwise a long delay outlives the switch being turned off.
        if (!$automation->isActive()) {
            $this->skip($log, 'inactive');
            return;
        }

        // An AI reply queued before someone switched AI off for the lead is dropped.
        if ($log->matched_by === 'ai' && !\App\Services\LeadAi::enabled($log->lead_id ? (int) $log->lead_id : null)) {
            \App\Services\LeadAi::logBlocked((int) $log->lead_id, 'AI blocked: queued AI auto-reply dropped because AI is off for this lead', ['source' => 'reply_job'], 30);
            $this->skip($log, 'ai_off_for_lead');
            return;
        }

        $account = WhatsAppAccount::where('admin_id', $log->admin_id)
            ->where('is_active', true)
            ->first();

        if (!$account) {
            $this->fail_($log, 'No active WhatsApp account for this admin.');
            return;
        }

        $rule    = $log->rule;
        // What actually supplies the content to send: the branch's own answer,
        // or — when this log row is a scheduled follow-up — that step's answer
        // instead. $rule stays the parent branch throughout, for context (the
        // LeadHistory label below), separate from what gets sent.
        $answer  = $log->step ?: $rule;
        $service = new WhatsappApiService($account->auth_key, $account->integrated_number);
        $phone   = $service->normalizePhone((string) $log->phone);

        if (strlen($phone) < 10) {
            $this->skip($log, 'no_phone');
            return;
        }

        // An AI decision arrives here undecided: the webhook queued it rather than
        // holding the MSG91 request open while a model thinks. Resolve it now.
        if ($log->matched_by === 'ai' && !$log->reply_message_id && !$log->reply_template_id) {
            if (!$this->resolveAiChoice($log, $automation)) {
                return;   // nothing to send; the log has been closed out
            }
            $log->refresh();
        }

        $lead    = $log->lead_id ? Lead::with(['contact', 'stage', 'pipeline', 'assignee'])->find($log->lead_id) : null;
        $crmData = $this->buildCrmData($lead, $log);

        // $log->action_type takes precedence over $rule?->action_type: it is
        // set correctly for BOTH a primary answer and a follow-up step at
        // creation time (WhatsappReplyAutomationService::log()), whereas
        // $rule->action_type is always the parent branch's own — reading that
        // first would send a text-configured follow-up step through the
        // template sender just because its branch happens to answer with one.
        $actionType = $log->action_type ?? $rule?->action_type ?? $automation->fallback_action;

        $result = $actionType === 'template'
            ? $this->sendTemplate($service, $phone, $answer, $automation, $crmData, $log)
            : $this->sendText($service, $phone, $answer, $automation, $crmData, $log);

        // A guard inside the senders already closed the log out.
        if ($result === null) {
            return;
        }

        [$ok, $body, $raw, $templateId, $templateName] = $result;

        WhatsappMessage::logOutbound([
            'admin_id'                 => $log->admin_id,
            'lead_id'                  => $log->lead_id,
            'contact_id'               => $log->contact_id,
            'phone'                    => $phone,
            'source'                   => 'reply_automation',
            'whatsapp_api_template_id' => $templateId,
            'template_name'            => $templateName,
            'body'                     => $body,
            'status'                   => $ok ? 'sent' : 'failed',
            'error'                    => $ok ? null : substr($service->errorFromResponse($raw), 0, 200),
            'provider_message_id'      => $service->messageIdFromResponse($raw),
        ]);

        $log->update([
            'status'  => $ok ? 'sent' : 'failed',
            'error'   => $ok ? null : substr($service->errorFromResponse($raw), 0, 500),
            'sent_at' => $ok ? now() : null,
        ]);

        $ok
            ? Log::info("ReplyAutomation: SENT to {$phone} — \"" . mb_substr($body, 0, 60) . '"')
            : Log::warning("ReplyAutomation: FAILED to {$phone} — " . $service->errorFromResponse($raw));

        if ($ok && $lead) {
            $branch   = $rule?->label ?: 'fallback';
            $followUp = $log->whatsapp_reply_rule_step_id ? ', follow-up' : '';
            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $lead->assigned_to,
                'action'      => 'WhatsApp Auto-Reply Sent',
                'description' => "Replied to the customer automatically via \"{$automation->name}\" ({$branch}{$followUp}).",
            ]);
        }
    }

    /**
     * Ask the model which library answer fits, and record it on the log.
     *
     * Returns false when there is nothing to send — the log is closed out here in
     * that case, so the caller just stops.
     */
    private function resolveAiChoice(WhatsappReplyAutomationLog $log, $automation): bool
    {
        $inbound = $log->inboundMessage;

        if (!$inbound) {
            $this->skip($log, 'no_match');
            return false;
        }

        $body   = WhatsappReplyAutomationService::normalizeBody((string) $log->inbound_body);
        $choice = AiReplyResolver::chooseFromLibrary($automation, $body, $inbound);

        if ($choice) {
            [$kind, $answerId] = $choice;

            $log->update([
                'action_type'       => $kind === 'template' ? 'template' : 'text',
                'reply_message_id'  => $kind === 'message'  ? $answerId : null,
                'reply_template_id' => $kind === 'template' ? $answerId : null,
            ]);

            Log::info("ReplyAutomation: AI chose {$kind} #{$answerId} for log #{$log->id}.");
            return true;
        }

        // The model could not decide, or was unreachable. Fall back on the
        // tenant's default reply before giving up — an unanswered customer is
        // the worst outcome, and this is what the default is for.
        if ($default = WhatsappReplyMessage::defaultFor((int) $log->admin_id, WhatsappReplyMessage::CHANNEL_WHATSAPP)) {
            $log->update([
                'matched_by'       => 'fallback',
                'action_type'      => 'text',
                'reply_message_id' => $default->id,
            ]);

            Log::info("ReplyAutomation: AI made no choice for log #{$log->id}, sending the default \"{$default->name}\".");
            return true;
        }

        if ($automation->fallback_action !== 'none') {
            $log->update(['matched_by' => 'fallback', 'action_type' => $automation->fallback_action]);
            Log::info("ReplyAutomation: AI made no choice for log #{$log->id}, using the rule's own fallback.");
            return true;
        }

        Log::info("ReplyAutomation: AI made no choice for log #{$log->id} and there is no default reply — nothing sent.");
        $this->skip($log, 'no_match');
        return false;
    }

    /**
     * Send an approved template. Always allowed — a template is exactly what
     * WhatsApp permits outside the 24-hour window.
     *
     * @param WhatsappReplyRule|WhatsappReplyRuleStep|null $rule The answer to
     *        send — a branch's own answer, or one of its follow-up steps.
     *        Both duck-type identically (HasWhatsappReplyContent).
     * @return array{0:bool,1:string,2:array,3:?int,4:?string}|null
     */
    private function sendTemplate(
        WhatsappApiService $service,
        string $phone,
        $rule,
        $automation,
        array $crmData,
        WhatsappReplyAutomationLog $log
    ): ?array {
        // An AI decision names the template on the log itself; a keyword decision
        // gets it from the branch that matched.
        $templateId = $rule?->reply_template_id ?? $log->reply_template_id ?? $automation->fallback_template_id;
        $template   = $templateId ? WhatsappApiTemplate::find($templateId) : null;

        if (!$template) {
            $this->fail_($log, "Reply template #{$templateId} not found.");
            return null;
        }

        // A template the AI chose straight from the library carries no per-rule
        // variable mapping or media, so those stay empty and the template sends
        // with whatever defaults it has.
        $mappings = $rule?->variable_mappings ?? ($log->reply_template_id ? [] : ($automation->fallback_variable_mappings ?? []));
        $media    = $rule ? $rule->headerMedia() : ($log->reply_template_id ? [] : $automation->fallbackHeaderMedia());
        $body     = $service->renderBody($template->template_components ?? [], $mappings ?: [], $crmData);

        $raw = $service->sendTemplate(
            $phone,
            $template->template_name,
            $template->namespace,
            $mappings ?: [],
            $crmData,
            $media
        );

        return [(bool) ($raw['ok'] ?? false), $body, $raw, $template->id, $template->template_name];
    }

    /**
     * Send a free-form message.
     *
     * Only legal inside the 24-hour window the customer's own reply opened. That
     * is normally wide open here — they just messaged us — but a rule with a long
     * delay can land outside it, and WhatsApp rejects free-form text there. The
     * check is what turns that into an honest "skipped, window closed" rather
     * than a failed send.
     *
     * @param WhatsappReplyRule|WhatsappReplyRuleStep|null $rule The answer to
     *        send — a branch's own answer, or one of its follow-up steps.
     *        Both duck-type identically (HasWhatsappReplyContent).
     * @return array{0:bool,1:string,2:array,3:?int,4:?string}|null
     */
    private function sendText(
        WhatsappApiService $service,
        string $phone,
        $rule,
        $automation,
        array $crmData,
        WhatsappReplyAutomationLog $log
    ): ?array {
        // Whichever library message is actually answering — a branch's own
        // answer, the one the AI named on the log, or the automation's
        // no-match fallback, in that priority order.
        $replyMessage = $rule?->replyMessage ?: $log->replyMessage ?: $automation->fallbackMessage;

        // The library is the source of truth; each model falls back to the
        // pre-library inline copy so an unmigrated rule still answers.
        $text = $rule
            ? $rule->resolvedText()
            : trim((string) ($log->replyMessage?->body ?? $automation->resolvedFallbackText()));

        $hasMedia = $replyMessage && $replyMessage->hasMedia();

        if ($text === '' && !$hasMedia) {
            $this->fail_($log, 'The reply message is empty.');
            return null;
        }

        if (!WhatsappSession::isOpen($log->admin_id, $phone)) {
            $this->skip($log, 'session_closed');
            return null;
        }

        $rendered = $text !== '' ? $this->renderPlaceholders($text, $crmData) : '';

        $raw = $hasMedia
            ? $service->sendMedia(
                $phone,
                $replyMessage->media_type,
                $replyMessage->media_url,
                $rendered,
                $replyMessage->media_type === 'document' ? $replyMessage->media_name : null
            )
            : $service->sendText($phone, $rendered);

        $logged = $rendered !== '' ? $rendered : '[' . ucfirst((string) $replyMessage?->media_type) . ']';

        return [(bool) ($raw['ok'] ?? false), $logged, $raw, null, null];
    }

    /**
     * Substitute {{contact.name}}-style tokens in a custom message, using the
     * same field names the template variable mapper offers. An unknown token is
     * emptied rather than left visible — the customer should never receive raw
     * braces.
     */
    private function renderPlaceholders(string $text, array $crmData): string
    {
        return preg_replace_callback('/\{\{\s*([a-z]+\.[a-z_]+)\s*\}\}/i', function ($m) use ($crmData) {
            return (string) ($crmData[strtolower($m[1])] ?? '');
        }, $text) ?? $text;
    }

    /**
     * CRM fields available to templates and custom messages. Falls back to the
     * log's own contact when the reply never attached to a lead.
     */
    private function buildCrmData(?Lead $lead, WhatsappReplyAutomationLog $log): array
    {
        $contact = $lead?->contact;

        if (!$contact && $log->contact_id) {
            $contact = \App\Models\Contact::find($log->contact_id);
        }

        $email = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $contact?->phones()->whereNull('company_id')->value('phone') ?? $log->phone ?? '';

        return [
            // A contact with no known name is stored as literally "Unknown"
            // (see SyncGoogleSheets, WebhookController) rather than left
            // blank — never something a customer should read back at
            // themselves in a greeting.
            'contact.name'  => self::nameOrDefault($contact?->name),
            'contact.email' => $email,
            'contact.phone' => $phone,
            'contact.city'  => $contact?->city ?? '',
            'lead.title'    => $lead?->title ?? '',
            'lead.value'    => $lead && $lead->value ? '₹' . number_format((float) $lead->value, 2) : '',
            'pipeline.name' => $lead?->pipeline?->name ?? '',
            'stage.name'    => $lead?->stage?->name ?? '',
            'user.name'     => $lead?->assignee?->name ?? '',
            'date.today'    => now()->format('d M Y'),
        ];
    }

    /** "Unknown" is a stored placeholder, not a real name — a customer should never read it back. */
    private static function nameOrDefault(?string $name): string
    {
        $name = trim((string) $name);

        return ($name === '' || strtolower($name) === 'unknown') ? 'Customer' : $name;
    }

    private function skip(WhatsappReplyAutomationLog $log, string $reason): void
    {
        $log->update(['status' => 'skipped', 'reason' => $reason]);
        Log::info("SendWhatsappReplyJob: log #{$log->id} skipped ({$reason}).");
    }

    /** Trailing underscore: fail() is Laravel's own job-failure hook. */
    private function fail_(WhatsappReplyAutomationLog $log, string $error): void
    {
        $log->update(['status' => 'failed', 'error' => substr($error, 0, 500)]);
        Log::warning("SendWhatsappReplyJob: log #{$log->id} failed — {$error}");
    }
}
