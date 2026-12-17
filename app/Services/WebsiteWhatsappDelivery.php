<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\User;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Services\Mcp\McpToolRegistry;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\CrmBridge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Sends one WhatsApp message for a connected website, through WhatsApp Lite.
 *
 * The website (Shri Hari Tiffin) decides WHAT to say and to WHOM and posts it to
 * the webhook; this class is the SetuCRM half: it picks the company's connected
 * WhatsApp Lite number and sends by running the very same `walite_send_message`
 * MCP tool an AI connector would, as the company's admin. So the message is
 * stored in the number's chat, shows on the lead's timeline and follows every
 * rule a message sent from the Inbox follows — nothing is re-implemented here.
 *
 * Why it is kept apart from WebsiteEventProcessor: that class moves leads inside
 * a database transaction. A WhatsApp send must not run in one — if a later write
 * rolled the transaction back, the message would already be out and the retry
 * would send it a second time.
 *
 * Outcomes, for the caller to map onto HTTP:
 *   processed — sent (or already sent earlier: a retry is harmless)
 *   ignored   — will never work as asked (no phone, no text, switched off, too old)
 *   queued    — could not be sent right now (number offline, gateway down); try again
 */
class WebsiteWhatsappDelivery
{
    /** The reserved log event under which these requests are stored. */
    public const EVENT = 'whatsapp.send';

    /**
     * Older than this and the message is no longer worth sending: "your tiffin was
     * delivered today" must not arrive tomorrow because a phone was offline.
     */
    public const EXPIRES_AFTER_MINUTES = 120;

    public function __construct(private McpToolRegistry $tools) {}

    public function deliver(WebsiteIntegration $integration, WebsiteEventLog $log): void
    {
        $payload = (array) $log->payload;
        $request = (array) ($payload['whatsapp'] ?? []);
        $phone = preg_replace('/\D/', '', (string) (($payload['data']['phone'] ?? '')));
        $text = trim((string) ($request['text'] ?? ''));

        // A retry after the answer was lost: the message is out already.
        if (! empty($payload['_sent']['message_id'])) {
            // The process that sent it may have died before it wrote the timeline line too.
            $this->recordTimeline($log, null);
            $this->settle($log, 'processed', 'Already sent (message #'.$payload['_sent']['message_id'].').');

            return;
        }

        $requestedAt = Carbon::parse($payload['_requested_at'] ?? $log->created_at);

        if ($requestedAt->lt(now()->subMinutes(self::EXPIRES_AFTER_MINUTES))) {
            $this->settle($log, 'ignored', 'Not sent: it waited more than '.self::EXPIRES_AFTER_MINUTES.' minutes and is out of date.');

            return;
        }

        if (! $integration->is_active) {
            $this->settle($log, 'ignored', 'Not sent: this website is switched off in SetuCRM.');

            return;
        }

        if (strlen($phone) < 8) {
            $this->settle($log, 'ignored', 'Not sent: there is no usable phone number.');

            return;
        }

        if ($text === '') {
            $this->settle($log, 'ignored', 'Not sent: there is no message text.');

            return;
        }

        $admin = User::find($integration->admin_id);

        if (! $admin) {
            $this->settle($log, 'ignored', 'Not sent: the SetuCRM account for this website no longer exists.');

            return;
        }

        [$account, $problem, $transient] = $this->pickNumber($admin, $request['account_id'] ?? null);

        if (! $account) {
            $transient ? $this->retryLater($log, $problem) : $this->settle($log, 'ignored', 'Not sent: '.$problem);

            return;
        }

        try {
            // human_confirmed: the text is the business's own wording, written in the
            // website's settings (or an approved campaign), not something an AI made up,
            // so a customer whose lead has AI switched off still gets their delivery notice.
            $result = $this->tools->call('walite_send_message', [
                'phone' => $phone,
                'text' => $text,
                'account_id' => $account->id,
                LeadAi::CONFIRM_ARG => true,
            ], $admin);
        } catch (\Throwable $e) {
            // The gateway being down, a number that is not on WhatsApp, a refusal:
            // none of these are bugs worth a stack trace, and all of them may pass.
            Log::warning('WhatsApp Lite send for website '.$integration->id.' failed: '.$e->getMessage());

            $this->retryLater($log, $e->getMessage());

            return;
        }

        $this->recordSent($log, $account, $result);
    }

    /**
     * The company's WhatsApp Lite number to send from.
     *
     * Done here rather than left to the tool so that a problem that will pass (a
     * phone that is offline) can be told apart from one that will not (two numbers
     * and no choice made): the first is retried, the second is reported.
     *
     * @return array{0: ?WaLiteAccount, 1: ?string, 2: bool} number, problem, whether the problem may pass
     */
    private function pickNumber(User $admin, mixed $wanted): array
    {
        $own = WaLiteAccount::where('admin_id', (int) ($admin->admin_id ?? $admin->id));

        if ($wanted) {
            $account = (clone $own)->find((int) $wanted);

            if (! $account) {
                return [null, 'account_id '.(int) $wanted.' is not a WhatsApp Lite number of this SetuCRM account.', false];
            }
        } else {
            $ready = (clone $own)->where('is_active', true)->where('status', 'connected')->get();

            if ($ready->isEmpty()) {
                return [null, 'No WhatsApp Lite number is connected in SetuCRM.', true];
            }

            if ($ready->count() > 1) {
                return [null, 'Several WhatsApp Lite numbers are connected; choose one (account_id).', false];
            }

            $account = $ready->first();
        }

        if (! ($account->is_active && $account->isConnected())) {
            return [null, 'The WhatsApp Lite number "'.$account->name.'" is not connected (status: '.$account->status.').', true];
        }

        return [$account, null, false];
    }

    private function recordSent(WebsiteEventLog $log, WaLiteAccount $account, array $result): void
    {
        $messageId = $result['message_id'] ?? null;
        $leadId = $result['lead_id'] ?? null;

        // Written before anything else can go wrong: if this process dies now, the
        // retry finds the id and does not send a second time.
        $payload = (array) $log->payload;
        $payload['_sent'] = array_filter([
            'message_id' => $messageId,
            'chat_id' => $result['chat_id'] ?? null,
            'account_id' => $account->id,
            'at' => now()->toIso8601String(),
        ], fn ($v) => $v !== null);

        $log->payload = $payload;

        if ($leadId) {
            $log->lead_id = (int) $leadId;
            $log->contact_id = Lead::whereKey($leadId)->value('contact_id');
        }

        $log->save();

        $log->integration?->forceFill(['last_event_at' => now()])->save();

        $this->recordTimeline($log, $account);

        $this->settle($log, 'processed', 'Sent from WhatsApp Lite number "'.$account->name.'"'.($messageId ? ' (message #'.$messageId.')' : '').'.');
    }

    /**
     * Put the website's own account of what this message was about on the lead's Timeline.
     *
     * The chat already shows the words the customer read. What it cannot show is the order behind
     * them: which delivery, which plans, how much, who dropped it off. The website writes that as one
     * plain line ("timeline") and it is filed next to the message as a "Website" entry, like everything
     * else a connected site reports about a lead.
     *
     * It never disturbs the send. The message is already out and its id already saved, so a problem
     * here is logged and dropped; it can never turn into a resend. It is written at most once per
     * request (the entry's id is saved on the log row), so the retry paths may call it again.
     */
    private function recordTimeline(WebsiteEventLog $log, ?WaLiteAccount $account): void
    {
        $payload = (array) $log->payload;
        $line = trim((string) ($payload['timeline'] ?? ''));

        if ($line === '' || ! empty($payload['_timeline'])) {
            return;
        }

        try {
            $account ??= WaLiteAccount::withTrashed()->find($payload['_sent']['account_id'] ?? null);

            // The lead the chat is linked to; failing that, the customer's lead found by phone, so a
            // chat opened before the lead existed does not lose its line.
            $leadId = $log->lead_id ?: $this->leadForPhone($payload, $account);

            if (! $leadId) {
                return;   // not a lead in SetuCRM (yet): the chat has the message, there is no timeline to write to
            }

            $entry = LeadHistory::create([
                'lead_id' => $leadId,
                'user_id' => null,
                'action' => 'website_activity',
                'description' => mb_substr($line.($account ? ' — WhatsApp sent from "'.$account->name.'"' : ' — WhatsApp sent'), 0, 2000),
                'meta' => array_filter([
                    'source' => 'website_whatsapp',
                    'website' => $log->integration?->name,
                    'event' => $payload['about'] ?? null,
                    'data' => array_diff_key((array) ($payload['data'] ?? []), ['phone' => 1, 'name' => 1]) ?: null,
                    'walite_message_id' => $payload['_sent']['message_id'] ?? null,
                    'account_id' => $account?->id,
                ], fn ($v) => $v !== null),
            ]);

            $payload['_timeline'] = $entry->id;
            $log->payload = $payload;
            $log->lead_id ??= (int) $leadId;
            $log->save();
        } catch (\Throwable $e) {
            Log::warning('Website WhatsApp timeline line for log '.$log->id.' failed: '.$e->getMessage());
        }
    }

    private function leadForPhone(array $payload, ?WaLiteAccount $account): ?int
    {
        $key = CrmBridge::phoneKey((string) ($payload['data']['phone'] ?? ''));

        if (! $key || ! $account) {
            return null;
        }

        $lead = CrmBridge::findLeadForPhone($key, $account);

        return $lead ? (int) $lead->id : null;
    }

    private function settle(WebsiteEventLog $log, string $status, string $outcome): void
    {
        $log->forceFill(['status' => $status, 'outcome' => $outcome, 'claimed_at' => null])->save();
    }

    /** Back to the queue, with the reason, for the next attempt. */
    private function retryLater(WebsiteEventLog $log, string $why): void
    {
        $log->forceFill(['status' => 'queued', 'claimed_at' => null, 'outcome' => 'Not sent yet: '.$why])->save();
    }
}
