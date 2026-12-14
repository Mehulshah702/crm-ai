<?php

namespace App\Telecaller\Services;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\User;
use App\Services\LeadAi;
use App\Telecaller\Models\TelecallerLink;
use App\Telecaller\Models\TelecallerSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The short "thank you for calling, we will call you first thing tomorrow" text to a night caller. OFF unless the workspace
 * switched "Text the caller after a night call" on (Night AI settings). Rules:
 *
 *  - one text per Telecaller call, ever (ledger: telecaller_links kind night_text, written once the text has gone);
 *  - and one per lead per 12 hours, so a caller who rings ten times at night is texted once;
 *  - WhatsApp Lite first, from the workspace's connected number; Setu-SMS when there is none or it fails (never MSG91);
 *  - never to a lead whose AI switch is OFF, to a number that belongs to one of the workspace's own people, or when a
 *    person already took the call over. A customer who texted STOP is refused by Setu-SMS itself;
 *  - the wording does not depend on what the caller said, so the text can go at the first event of the call (the recording is
 *    read a minute later) and still be true for a caller who left no message.
 */
class NightText
{
    public const KIND = 'night_text';

    public function __construct(private readonly User $admin, private readonly ?NightTextSender $sender = null) {}

    /** @return string|null what was done (or why not), for the event log; null = nothing to say */
    public function send(array $c, Lead $lead, array $night, ?array $message, ?string $company = null): ?string
    {
        $settings = NightSettings::for(TelecallerSetting::forAdmin($this->admin->id));
        if (! $settings['text_caller'] || empty($c['id'])) {
            return null;
        }
        $callId = (int) $c['id'];
        if (TelecallerLink::lookup(self::KIND, $callId)) {
            return null;   // this call has been texted
        }
        if (($night['outcome'] ?? null) === 'handed_over') {
            return null;   // a person spoke to the caller
        }
        $number = (string) ($c['customer']['number'] ?? '');
        if (! Workspace::phoneKey($number)) {
            return null;
        }
        if (Workspace::user($this->admin->id, ['phone' => $number])) {
            return 'Night text skipped: the number belongs to one of your own people.';
        }
        if (! LeadAi::enabled((int) $lead->id)) {
            LeadAi::logBlocked((int) $lead->id, 'The Night AI did not text this caller: the AI switch is off on this lead.', ['telecaller_call_id' => $callId], 720);

            return 'Night text skipped: the AI switch is off on lead #'.$lead->id.'.';
        }
        if (LeadHistory::where('lead_id', $lead->id)->where('action', 'night_text_sent')->where('created_at', '>=', now()->subHours(12))->exists()) {
            $this->done($callId, $lead);   // a call tonight was already texted: this one needs nothing more

            return 'Night text skipped: this lead was already texted in the last 12 hours.';
        }

        $lock = Cache::lock('night_text:'.$callId, 30);
        if (! $lock->get()) {
            return null;
        }
        try {
            if (TelecallerLink::lookup(self::KIND, $callId)) {
                return null;
            }
            $text = NightSettings::textFor($settings, $company ?: ($this->admin->name ?: 'us'), $message['caller_name'] ?? null);
            $sender = $this->sender ?? app(NightTextSender::class);

            $channel = 'WhatsApp';
            $whatsappError = $sender->whatsapp($lead, $number, $text);
            $error = $whatsappError;
            if ($error !== null) {
                $channel = 'SMS';
                // An SMS costs airtime and Hindi makes it several parts: only the first paragraph (the English one) goes by SMS.
                $error = $sender->sms($lead, trim(explode("\n\n", $text)[0]), 'night:'.$callId);
            }

            if ($error === null) {
                $this->done($callId, $lead);
                LeadHistory::create(['lead_id' => $lead->id, 'user_id' => null, 'action' => 'night_text_sent',
                    'description' => "Night AI texted the caller by {$channel}: ".mb_strimwidth($text, 0, 160, '…'),
                    'meta' => ['source' => 'telecaller_night_ai', 'channel' => strtolower($channel), 'telecaller_call_id' => $callId]]);

                return "Night AI text sent by {$channel}.";
            }

            $reason = "WhatsApp: {$whatsappError}; SMS: {$error}";
            if (! LeadHistory::where('lead_id', $lead->id)->where('action', 'night_text_failed')->where('meta->telecaller_call_id', $callId)->exists()) {
                LeadHistory::create(['lead_id' => $lead->id, 'user_id' => null, 'action' => 'night_text_failed',
                    'description' => 'The Night AI could not text the caller ('.mb_strimwidth($reason, 0, 200, '…').').',
                    'meta' => ['source' => 'telecaller_night_ai', 'telecaller_call_id' => $callId]]);
            }

            return 'Night text not sent ('.mb_strimwidth($reason, 0, 200, '…').').';
        } finally {
            $lock->release();
        }
    }

    private function done(int $callId, Lead $lead): void
    {
        TelecallerLink::updateOrCreate(['kind' => self::KIND, 'external_id' => $callId], ['admin_id' => $this->admin->id, 'lead_id' => $lead->id]);
    }
}
