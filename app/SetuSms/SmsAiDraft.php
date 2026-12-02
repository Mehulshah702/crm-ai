<?php

namespace App\SetuSms;

use App\Models\Lead;
use App\Services\AiReplyResolver;
use App\Services\LeadAi;
use App\SetuPro\Services\LeadContext;

/**
 * The Messenger tab's "AI draft" button: the AI writes ONE short SMS into the composer and a person reads, edits and sends it (nothing is sent here).
 * Unlike the auto-reply, which may only pick an approved template, a draft is text a person reviews, so the AI may compose it, from the lead's facts,
 * the SMS conversation and the company's approved messages.
 * Refused, with the reason, when drafts are switched off for the company (SMS Templates → AI replies by SMS), AI is not set up on this server, or AI is
 * switched OFF for this lead (the per-lead AI toggle makes AI read-only: it drafts no replies).
 */
class SmsAiDraft
{
    /** @return array{ok: bool, text?: string, error?: string, code?: string} */
    public static function compose(Lead $lead, ?string $phone = null): array
    {
        $fail = fn (string $error, string $code) => ['ok' => false, 'error' => $error, 'code' => $code];

        if (! SmsAiSettings::forAdmin((int) $lead->admin_id)->draft_enabled) {
            return $fail('The AI draft is switched off for your company (SMS Templates → AI replies by SMS).', 'draft_off');
        }
        if (! AiReplyResolver::isConfigured() || ! ($client = AiReplyResolver::client()) || ! $client->isReady()) {
            return $fail('AI is not set up on this server (AI_REPLY_ENABLED / AI_REPLY_* in .env).', 'ai_not_configured');
        }
        LeadAi::forget((int) $lead->id);
        if (! LeadAi::enabled((int) $lead->id)) {
            return $fail('AI is switched off for this lead, so it writes no replies for it. Switch AI on (the AI toggle above) or type the SMS yourself.', 'ai_off');
        }

        [$ok, $conv] = SetuSms::conversation($lead, 14, $phone);
        $messages = $ok ? (array) ($conv['messages'] ?? []) : [];
        $facts = LeadContext::facts((int) $lead->id) ?? [];
        $approved = SmsAutoReply::library((int) $lead->admin_id)->take(8);
        $rendered = SetuSms::renderMany($lead, $approved, $phone);

        $system = implode("\n", [
            'You write ONE short SMS for a sales employee to review and send to a customer. The employee reads it first and may change it.',
            'Rules: plain text only, no markdown, no emoji unless the customer used them; at most two short sentences, under 300 characters.',
            'Write in the language and script the customer used in their last message (Hinglish stays Hinglish); if there is none, use simple English.',
            'Sound like a polite, human salesperson and answer what the customer asked.',
            'Use only facts from the lead details, the conversation and the approved messages below. Never invent a price, discount, date, stock or promise; if you do not know, say you will check and get back.',
            'Never say you are an AI. Never leave placeholders such as [name] or ##name##.',
            'Reply with JSON only, shaped like {"sms": "the message"}.',
        ]);
        $last = $messages ? end($messages) : null;
        $lines = [
            'Lead: '.($facts['title'] ?? '-').' | Customer: '.($facts['contact'] ?? '-').' | Stage: '.($facts['stage'] ?? '-').' | Pipeline: '.($facts['pipeline'] ?? '-')
                .' | Value: '.(($facts['value'] ?? null) ?: '-').' | Source: '.(($facts['source'] ?? null) ?: '-'),
        ];
        if ($rendered) {
            $lines[] = '';
            $lines[] = 'Approved messages (wording and facts you may rely on):';
            foreach ($approved as $t) {
                $lines[] = '- '.$t->name.($t->ai_hint ? ' (use when: '.$t->ai_hint.')' : '').': '.mb_substr($rendered[$t->id] ?? '', 0, 240);
            }
        }
        $lines[] = '';
        $lines[] = $messages ? 'SMS conversation (oldest first):' : 'There is no SMS conversation yet: write a short friendly opening message.';
        foreach (array_slice($messages, -10) as $m) {
            $lines[] = ($m['direction'] === 'in' ? 'Customer: ' : 'Us: ').mb_substr(preg_replace('/\s+/', ' ', (string) $m['body']), 0, 400);
        }
        $lines[] = '';
        $lines[] = ($last && $last['direction'] === 'in') ? "Write the reply to the customer's last message." : ($messages ? 'The customer has not answered our last SMS: write a short, polite follow-up.' : 'Write the opening SMS.');

        $answer = $client->ask($system, implode("\n", $lines));
        if ($answer === null) {
            return $fail('The AI did not answer. Try again in a moment.', 'ai_failed');
        }
        $text = self::clean($answer);
        if ($text === '') {
            return $fail('The AI gave nothing usable. Try again.', 'ai_empty');
        }

        return ['ok' => true, 'text' => $text];
    }

    /** The SMS out of the model's answer: {"sms": "…"} (or plain text), tidied. */
    public static function clean(string $answer): string
    {
        $answer = trim(preg_replace('#<think>.*?</think>#is', '', $answer) ?? $answer);
        $answer = trim(preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $answer) ?? $answer);
        $text = $answer;
        $json = json_decode($answer, true);
        if (is_array($json)) {
            $text = (string) ($json['sms'] ?? $json['message'] ?? $json['text'] ?? '');
        } elseif (preg_match('/\{[^{}]*"sms"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $answer, $m)) {
            $text = json_decode('"'.$m[1].'"') ?? $m[1];
        }
        $text = trim(preg_replace('/[ \t]{2,}/', ' ', str_replace(["\r\n", "\r"], "\n", $text)), " \n\"'");

        return mb_substr($text, 0, 600);
    }
}
