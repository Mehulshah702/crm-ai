<?php

namespace App\SetuSms;

use App\Models\Lead;
use App\Services\AiReplyResolver;
use App\Services\LeadAi;
use Carbon\Carbon;

/**
 * The AI's automatic answer to a customer's text (run by SmsAutoReplyJob a short while after Setu-SMS announced the SMS).
 *
 * It sends at most one of the company's Setu-SMS templates (SetuSmsTemplate, made through MCP), picked by the AI (SmsAiChooser: it never writes text
 * of its own), and only when EVERY guard below passes. Each refusal is recorded on the event (setusms_inbound_events.ai_outcome = skipped:<why>), so
 * "why did it not answer?" always has an answer:
 *   auto_off · ai_not_configured · link_off · lead_gone · ai_off (the lead's own AI switch, written to its timeline) · opted_out (STOP)
 *   · newer_message (a later text is handled by its own event) · human_replied (a person wrote within the cooldown) · daily_cap (N per customer per 24 h)
 *   · no_templates · no_match (the AI found no fitting template) · empty_template · or Setu-SMS' own refusal (cap_zero, booked_up, …).
 * Sending itself goes through Setu-SMS as an AUTOMATIC SMS: the phone's daily limit, the gap between SMS and quiet hours apply on top.
 * A temporary trouble (Setu-SMS unreachable) throws, and the job tries again.
 */
class SmsAutoReply
{
    private static function skip(SmsInboundEvent $e, string $why, ?string $detail = null): void
    {
        $e->update(['ai_outcome' => 'skipped:'.$why, 'ai_detail' => $detail ? mb_substr($detail, 0, 250) : null]);
    }

    /** The templates the AI may send: the company's Setu-SMS templates (MSG91's are a different table and never in reach). */
    public static function library(int $adminId)
    {
        return SetuSmsTemplate::where('admin_id', $adminId)->whereNotNull('message')->where('message', '!=', '')->orderBy('name')->limit(60)->get();
    }

    /** @throws \RuntimeException for a temporary trouble, so the job is tried again */
    public static function handle(SmsInboundEvent $e): void
    {
        $settings = SmsAiSettings::forAdmin((int) $e->admin_id);
        if (! $settings->auto_reply) {
            self::skip($e, 'auto_off');

            return;
        }
        if (! AiReplyResolver::isConfigured()) {
            self::skip($e, 'ai_not_configured');

            return;
        }
        if (! SetuSms::enabled()) {
            self::skip($e, 'link_off');

            return;
        }
        $lead = Lead::with('contact')->where('admin_id', $e->admin_id)->find($e->lead_id);
        if (! $lead) {
            self::skip($e, 'lead_gone');

            return;
        }
        LeadAi::forget((int) $lead->id);   // a queue worker lives long: never trust a remembered switch
        if (! LeadAi::enabled((int) $lead->id)) {
            LeadAi::logBlocked((int) $lead->id, 'AI blocked: an automatic SMS reply was not sent because AI is off for this lead', ['channel' => 'sms'], 60);
            self::skip($e, 'ai_off');

            return;
        }

        [$ok, $conv] = SetuSms::conversation($lead, 12, $e->phone);
        if (! $ok) {
            throw new \RuntimeException('Setu-SMS could not give the conversation: '.($conv['message'] ?? 'no answer'));
        }
        if (! empty($conv['opted_out'])) {
            self::skip($e, 'opted_out');

            return;
        }
        if ((int) ($conv['newest_inbound_id'] ?? 0) > (int) $e->sms_message_id) {
            self::skip($e, 'newer_message');

            return;
        }
        if (! empty($conv['last_human_out_at']) && Carbon::parse($conv['last_human_out_at'])->gt(now()->subMinutes(max(0, (int) $settings->human_cooldown_minutes)))) {
            self::skip($e, 'human_replied', 'a person wrote at '.$conv['last_human_out_at']);

            return;
        }
        $sentToday = SmsInboundEvent::where('lead_id', $lead->id)->where('ai_outcome', 'sent')->where('updated_at', '>=', now()->subDay())->count();
        if ($sentToday >= max(0, (int) $settings->auto_max_per_day)) {
            self::skip($e, 'daily_cap', "{$sentToday} automatic answers in the last 24 hours");

            return;
        }

        $templates = self::library((int) $e->admin_id);
        if ($templates->isEmpty()) {
            self::skip($e, 'no_templates', 'the company has no Setu-SMS template (create one with the MCP tool create_setusms_template)');

            return;
        }
        $template = SmsAiChooser::choose($lead, $templates, (array) ($conv['messages'] ?? []), $settings->instructions, $e->phone);
        if (! $template) {
            self::skip($e, 'no_match');

            return;
        }
        $text = SetuSms::renderTemplate($lead, $template, $e->phone);
        if ($text === '') {
            self::skip($e, 'empty_template', 'template #'.$template->id.' is empty for this lead');

            return;
        }

        [$sent, $r] = SetuSms::sendAutomatic((int) $e->admin_id, (int) $lead->id, $text, 'ai:'.$e->sms_message_id, 'ai', (int) $e->sms_message_id, (int) $template->id);
        if ($sent) {
            $e->update(['ai_outcome' => 'sent', 'ai_template_id' => $template->id, 'ai_sms_id' => $r['message_id'] ?? null,
                'ai_detail' => ! empty($r['duplicate']) ? 'already queued in Setu-SMS' : (! empty($r['scheduled_at']) ? 'queued for '.$r['scheduled_at'] : 'queued')]);

            return;
        }
        $status = (int) ($r['status'] ?? 502);
        if ($status >= 500 || in_array($r['code'] ?? '', ['unreachable', 'disabled'], true)) {
            throw new \RuntimeException('Setu-SMS could not take the reply: '.($r['message'] ?? 'no answer'));
        }
        self::skip($e, (string) (($r['code'] ?? null) ?: 'refused'), $r['message'] ?? null);   // e.g. opted_out, cap_zero, booked_up, phone_signed_out, no_number
    }
}
