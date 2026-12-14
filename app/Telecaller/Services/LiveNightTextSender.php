<?php

namespace App\Telecaller\Services;

use App\Models\Lead;
use App\SetuSms\SetuSms;
use App\WaLite\Automation\Outbox;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\CrmBridge;
use Throwable;

/** The real senders: WhatsApp Lite's automation outbox and Setu-SMS' automatic send (the same ones stage rules and the AI use). */
class LiveNightTextSender implements NightTextSender
{
    public function whatsapp(Lead $lead, string $number, string $text): ?string
    {
        $account = $this->account($lead);
        if (! $account) {
            return 'No connected WhatsApp Lite number.';
        }
        $to = CrmBridge::international($number);
        if (! $to) {
            return 'The caller\'s number is not usable for WhatsApp.';
        }
        try {
            Outbox::send($account, $to, $text, null, 'night_ai', (int) $lead->id, 0);
        } catch (Throwable $e) {
            return mb_substr($e->getMessage(), 0, 200);
        }

        return null;
    }

    public function sms(Lead $lead, string $text, string $ref): ?string
    {
        if (! SetuSms::enabled()) {
            return 'Setu-SMS is not linked.';
        }
        // "stage_rule": an automatic SMS, so Setu-SMS applies the phone's daily limit, gap and quiet hours and refuses a customer who texted STOP.
        [$ok, $r] = SetuSms::sendAutomatic((int) $lead->admin_id, (int) $lead->id, $text, $ref, 'stage_rule');

        return $ok ? null : (string) (($r['message'] ?? null) ?: 'Setu-SMS refused the SMS.');
    }

    /** The number that already talks to this lead, else the lead owner's number, else any connected one. */
    private function account(Lead $lead): ?WaLiteAccount
    {
        $usable = WaLiteAccount::where('admin_id', $lead->admin_id)->where('is_active', true)->where('status', 'connected')->orderBy('id')->get();
        if ($usable->isEmpty()) {
            return null;
        }
        $chat = WaLiteChat::where('lead_id', $lead->id)->whereIn('account_id', $usable->pluck('id'))->orderByDesc('last_message_at')->first();

        return ($chat ? $usable->firstWhere('id', $chat->account_id) : null)
            ?? ($lead->assigned_to ? $usable->firstWhere('user_id', $lead->assigned_to) : null)
            ?? $usable->first();
    }
}
