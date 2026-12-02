<?php

namespace App\SetuSms;

use App\Models\Lead;
use App\Models\SmsTemplate;
use App\Services\AiReplyResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Which of the approved SMS templates answers a customer's text? The AI SELECTS, it never COMPOSES: it is handed the templates
 * (provider "Setu-SMS (employee phones)") and may only return the id of one of them; an unknown id, "fallback" or a failed call is "none",
 * and then nothing is sent. Same rule, same provider settings (AI_REPLY_*) and the same answer parser as the WhatsApp auto-reply.
 */
class SmsAiChooser
{
    /**
     * @param  Collection<int, SmsTemplate>  $templates  the AI-sendable templates
     * @param  array<int, array{direction: string, body: string}>  $conversation  oldest first, the customer's newest text last
     * @return SmsTemplate|null null = no template fits (or the AI is off / failed): send nothing
     */
    public static function choose(Lead $lead, Collection $templates, array $conversation, ?string $instructions, ?string $phone = null): ?SmsTemplate
    {
        if ($templates->isEmpty() || ! AiReplyResolver::isConfigured() || ! ($client = AiReplyResolver::client()) || ! $client->isReady()) {
            return null;
        }
        $rendered = SetuSms::renderMany($lead, $templates, $phone);
        $offered = [];
        $lines = [];
        foreach ($templates as $t) {
            $id = 't'.$t->id;
            $offered[] = $id;
            $lines[] = '- id '.$id.' | '.$t->name.($t->ai_hint ? ' | use when: '.$t->ai_hint : '').' | sends: '.mb_substr($rendered[$t->id] ?? '', 0, 240);
        }

        $system = implode("\n", [
            'You pick which pre-written SMS reply to send to a customer who has just texted a business.',
            'You are given the conversation and a list of replies the business has approved. Choose the ONE reply that answers what the customer wants.',
            'Reply with JSON only, shaped exactly like this: {"id": "t0"}',
            't0 is only a format example and is never a valid choice: replace it with the id of the option you picked, copied exactly as listed.',
            'If none of the options clearly fits (the customer asks something else, is upset, says STOP, or only says thanks), reply {"id": "fallback"}: it is better to send nothing than the wrong reply.',
            'Do not explain. Do not add any text outside the JSON.',
        ]);
        $user = implode("\n", array_filter([
            $instructions ? 'Business instructions: '.$instructions."\n" : null,
            'Conversation (oldest first):',
            ...array_map(fn ($m) => ($m['direction'] === 'in' ? 'Customer: ' : 'Us: ').mb_substr(preg_replace('/\s+/', ' ', (string) $m['body']), 0, 400), array_slice($conversation, -8)),
            '',
            'Options:',
            ...$lines,
            '',
            'Which id?',
        ], fn ($l) => $l !== null));

        $answer = $client->ask($system, $user);
        if ($answer === null) {
            return null;   // the provider failed: no automatic answer; a person sees the customer's text on the lead
        }
        $decision = AiReplyResolver::parseDecision($answer, $offered);
        Log::info('SmsAi: model chose '.($decision ?? 'nothing usable').' for lead #'.$lead->id.($decision === null ? ' (raw: '.mb_substr($answer, 0, 120).')' : ''));
        if (! $decision || ! preg_match('/^t(\d+)$/i', $decision, $m)) {
            return null;
        }

        return $templates->firstWhere('id', (int) $m[1]);   // an id that was not offered resolves to null
    }
}
