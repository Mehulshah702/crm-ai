<?php

namespace App\Services;

use App\Models\WhatsappMessage;
use App\Models\WhatsappReplyAutomation;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappReplyMessage;
use App\Models\WhatsappReplyRule;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\Ai\ReplyChoiceClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Picks which of the pre-written answers fits a customer's message.
 *
 * The model SELECTS, it never COMPOSES: it is handed the answers the user
 * approved and must return one of their ids, so nothing reaches a customer that
 * was not written by a person. A hallucinated id fails ruleFromDecision() and
 * resolves to null rather than being sent.
 *
 * Three ways this defers instead of guessing, all landing on the keyword rules:
 *   - AI_REPLY_ENABLED is off,
 *   - the provider errors, times out or rate-limits,
 *   - the answer cannot be parsed into an offered id.
 *
 * Provider-agnostic by construction: the HTTP call lives behind
 * App\Services\Ai\ReplyChoiceClient, so swapping OpenRouter for OpenAI, Groq or
 * a local model is configuration, and a provider with a different request shape
 * is one more class against that interface.
 */
class AiReplyResolver
{
    /**
     * Which branch the AI thinks answers this reply, or null to defer to the
     * keyword rules.
     *
     * @param Collection<int, WhatsappReplyRule> $rules
     */
    public static function resolve(
        WhatsappReplyAutomation $automation,
        Collection $rules,
        string $normalizedBody,
        WhatsappMessage $inbound
    ): ?WhatsappReplyRule {
        if (!self::isConfigured() || $rules->isEmpty()) {
            return null;
        }

        $decision = self::callModel(self::decisionPayload($automation, $rules, $normalizedBody, $inbound));

        return $decision ? self::ruleFromDecision($decision, $rules) : null;
    }

    /**
     * Pick the reply from the tenant's whole library — every saved message and
     * every approved template — rather than from a shortlist attached to a rule.
     *
     * This is what AI mode means: the library IS the set of things that may be
     * sent, so a new message becomes available to every AI rule the moment it is
     * saved, with nothing to wire up.
     *
     * @return array{0:string,1:int}|null  ['message'|'template', id], or null to defer
     */
    public static function chooseFromLibrary(
        WhatsappReplyAutomation $automation,
        string $normalizedBody,
        WhatsappMessage $inbound
    ): ?array {
        if (!self::isConfigured()) {
            return null;
        }

        $adminId = (int) $automation->admin_id;

        // The automation's own channel, so an email answer is never offered to a
        // WhatsApp reply once that library exists.
        $messages = WhatsappReplyMessage::where('admin_id', $adminId)
            ->forChannel($automation->channel ?: WhatsappReplyMessage::CHANNEL_WHATSAPP)
            ->orderBy('name')
            ->get();
        $templates = WhatsappApiTemplate::where('admin_id', $adminId)->orderBy('name')->get();

        if ($messages->isEmpty() && $templates->isEmpty()) {
            Log::info('AiReply: library is empty for admin ' . $adminId . ' — nothing to choose from.');
            return null;
        }

        $payload = self::libraryPayload($automation, $messages, $templates, $normalizedBody, $inbound);
        $decision = self::callModel($payload);

        return $decision ? self::answerFromDecision($decision, $messages, $templates) : null;
    }

    /**
     * The library as the model sees it.
     *
     * Ids are prefixed — m12 for a saved message, t5 for a template — because the
     * two live in separate tables and a bare "12" would be ambiguous.
     */
    private static function libraryPayload(
        WhatsappReplyAutomation $automation,
        $messages,
        $templates,
        string $normalizedBody,
        WhatsappMessage $inbound
    ): array {
        $parser = new WhatsappApiService('', '');
        $options = [];

        foreach ($messages as $message) {
            $sends = 'message: ' . mb_substr((string) $message->body, 0, 240);
            if ($message->hasMedia()) {
                $sends .= ($message->body !== '' ? ' ' : '') . '[attached ' . $message->media_type . ']';
            }

            $options[] = [
                'id'    => 'm' . $message->id,
                'label' => $message->name,
                'when'  => $message->ai_hint,
                'sends' => $sends,
            ];
        }

        foreach ($templates as $template) {
            $components = is_array($template->template_components) ? $template->template_components : [];

            $options[] = [
                'id'    => 't' . $template->id,
                'label' => $template->name,
                'when'  => $template->ai_hint,
                // The template's own wording is usually description enough.
                'sends' => 'template: ' . mb_substr($components ? $parser->renderBody($components) : $template->name, 0, 240),
            ];
        }

        return [
            'customer_reply' => $normalizedBody,
            'replied_to'     => $inbound->template_name,
            'instructions'   => $automation->ai_instructions,
            'has_fallback'   => $automation->fallback_action !== 'none',
            'options'        => $options,
        ];
    }

    /**
     * Turn the model's answer into a real library entry, accepting only ids that
     * were actually offered — a hallucinated one resolves to null and the reply
     * falls through to the automation's fallback.
     *
     * @return array{0:string,1:int}|null
     */
    public static function answerFromDecision(string $decision, $messages, $templates): ?array
    {
        if (!preg_match('/^([mt])(\d+)$/i', trim($decision), $m)) {
            return null;
        }

        $kind = strtolower($m[1]);
        $id   = (int) $m[2];

        if ($kind === 'm') {
            return $messages->firstWhere('id', $id) ? ['message', $id] : null;
        }

        return $templates->firstWhere('id', $id) ? ['template', $id] : null;
    }

    /** True once an AI provider has been configured for reply selection. */
    public static function isConfigured(): bool
    {
        return (bool) config('services.ai_reply.enabled', false);
    }

    /**
     * Everything a model needs to pick a branch, with no CRM internals leaking
     * in beyond the reply itself.
     *
     * @param Collection<int, WhatsappReplyRule> $rules
     */
    public static function decisionPayload(
        WhatsappReplyAutomation $automation,
        Collection $rules,
        string $normalizedBody,
        WhatsappMessage $inbound
    ): array {
        return [
            'customer_reply'  => $normalizedBody,
            'replied_to'      => $inbound->template_name,
            'instructions'    => $automation->ai_instructions,
            'has_fallback'    => $automation->fallback_action !== 'none',
            'options'         => $rules->map(fn (WhatsappReplyRule $rule) => [
                'id'    => $rule->id,
                'label' => $rule->label,
                // What this answer is for, in the user's own words. This is the
                // field the model should actually reason over — keywords are a
                // keyword-mode artifact and are often absent in AI mode.
                'when'  => $rule->ai_hint,
                'keywords' => is_array($rule->keywords) ? $rule->keywords : [],
                'sends'    => $rule->action_type === 'template'
                    ? ('template: ' . ($rule->replyTemplate?->name ?? 'unknown'))
                    : ('message: ' . mb_substr($rule->resolvedText(), 0, 200)),
            ])->values()->all(),
        ];
    }

    /**
     * Turn a model's answer into a branch, accepting only ids that were actually
     * offered. Anything else — a hallucinated id, "fallback", empty — is null,
     * which sends the caller back to the keyword rules.
     *
     * @param Collection<int, WhatsappReplyRule> $rules
     */
    public static function ruleFromDecision(string $decision, Collection $rules): ?WhatsappReplyRule
    {
        $decision = trim($decision);

        if ($decision === '' || strtolower($decision) === 'fallback') {
            return null;
        }

        return $rules->firstWhere('id', (int) $decision);
    }

    /**
     * Ask the model to pick an answer. Returns the chosen option's id as a
     * string, "fallback", or null when the call fails.
     *
     * THIS IS THE ONLY METHOD LEFT TO WRITE. Everything either side of it is
     * done: decisionPayload() assembles the input, ruleFromDecision() validates
     * the output.
     *
     * $payload arrives as:
     *
     *   [
     *     'customer_reply' => 'do you deliver to pune',   // lower-cased, trimmed
     *     'replied_to'     => 'order_confirmation',       // our template, or null
     *     'instructions'   => 'Pick the answer that ...', // the rule's own prompt
     *     'has_fallback'   => true,
     *     'options' => [
     *       ['id' => 12, 'label' => 'Pricing', 'when' => 'Customer asks about
     *        price or discounts', 'keywords' => [...], 'sends' => 'message: ...'],
     *       ...
     *     ],
     *   ]
     *
     * Ask the model to return exactly one `id` from `options`, or the literal
     * string "fallback" when none of them fit. Return that string from here.
     *
     * Two rules this method must honour:
     *   - Return null on ANY failure — timeout, bad key, malformed response.
     *     Null means "defer", and the caller falls back to the keyword rules
     *     rather than leaving the customer unanswered.
     *   - Do not trust the response. Hand it straight to ruleFromDecision(),
     *     which only accepts ids that were actually offered, so a hallucinated
     *     id degrades instead of sending the wrong thing.
     *
     * Flip services.ai_reply.enabled (AI_REPLY_ENABLED) on once this is wired.
     */
    private static function callModel(array $payload): ?string
    {
        $client = self::client();

        if (!$client || !$client->isReady()) {
            return null;
        }

        $answer = $client->ask(self::systemPrompt($payload), self::userPrompt($payload));

        if ($answer === null) {
            return null;   // provider failed; the keyword rules take over
        }

        // The offered ids are the only decisions worth honouring — everything else
        // in the text is the model restating our own prompt back at us.
        $decision = self::parseDecision($answer, array_map(
            fn ($option) => (string) ($option['id'] ?? ''),
            $payload['options'] ?? []
        ));

        Log::info('AiReply: model chose ' . ($decision ?? 'nothing usable')
            . ' for "' . mb_substr($payload['customer_reply'] ?? '', 0, 60) . '"'
            . ($decision === null ? ' (raw: ' . mb_substr($answer, 0, 120) . ')' : ''));

        return $decision;
    }

    /** The configured provider, or null when the driver name is unknown. Also used by the SMS AI (App\SetuSms\SmsAiChooser, SmsAiDraft). */
    public static function client(): ?ReplyChoiceClient
    {
        return match ((string) config('services.ai_reply.driver', 'openai')) {
            // Every OpenAI-compatible provider shares this one driver.
            'openai', 'openrouter', 'groq', 'together', 'ollama' => OpenAiCompatibleClient::fromConfig(),
            default => null,
        };
    }

    /**
     * The model has exactly one job and one output format. Saying so twice —
     * here and in the user prompt — is what keeps a small free model from
     * replying with a sentence instead of an id.
     */
    private static function systemPrompt(array $payload): string
    {
        // The example id is deliberately one that can never exist: library rows
        // are auto-incremented from 1, so nothing is ever m0. A small model that
        // copies the example verbatim then resolves to nothing and the reply
        // defers — instead of confidently sending whichever real answer we had
        // borrowed to illustrate the format, which is always the first option.
        $exampleId = 'm0';

        $lines = [
            'You route customer WhatsApp replies to a pre-written answer.',
            'You are given the customer\'s message and a numbered list of answers the business has approved.',
            'Choose the ONE answer that best fits what the customer wants.',
            '',
            'Reply with JSON only, shaped exactly like this: {"id": "' . $exampleId . '"}',
            $exampleId . ' is only a format example and is never a valid choice - replace it with the'
                . ' id of the option you picked.',
            'Copy that id exactly as it appears in the list, including its letter prefix.',
        ];

        $lines[] = !empty($payload['has_fallback'])
            ? 'If none of the options fit, reply {"id": "fallback"}.'
            : 'If none of the options fit, still choose the closest one.';

        $lines[] = 'Do not explain. Do not add any text outside the JSON.';

        return implode("\n", $lines);
    }

    /** The customer's situation and the options, as plain readable text. */
    private static function userPrompt(array $payload): string
    {
        $lines = [];

        if (!empty($payload['instructions'])) {
            $lines[] = 'Business instructions: ' . $payload['instructions'];
            $lines[] = '';
        }

        if (!empty($payload['replied_to'])) {
            $lines[] = 'The customer is replying to our template: ' . $payload['replied_to'];
        }

        $lines[] = 'Customer message: ' . ($payload['customer_reply'] ?? '');
        $lines[] = '';
        $lines[] = 'Options:';

        foreach ($payload['options'] ?? [] as $option) {
            $parts = ['id ' . $option['id']];

            if (!empty($option['label']))    $parts[] = $option['label'];
            if (!empty($option['when']))     $parts[] = 'use when: ' . $option['when'];
            if (!empty($option['keywords'])) $parts[] = 'keywords: ' . implode(', ', $option['keywords']);
            if (!empty($option['sends']))    $parts[] = 'sends ' . $option['sends'];

            $lines[] = '- ' . implode(' | ', $parts);
        }

        $lines[] = '';
        $lines[] = 'Which id?';

        return implode("\n", $lines);
    }

    /**
     * Pull an id out of whatever the model actually said.
     *
     * Small models wrap JSON in prose or markdown fences even when told not to,
     * and a reasoning model that runs out of tokens spills its whole chain of
     * thought into the answer — a chain that quotes our own instructions back,
     * format example and all. Reading the FIRST id in that text picks the
     * example every time; the model states its conclusion last, so the last id
     * it names is the decision.
     *
     * $offeredIds narrows it further: anything the model did not actually have
     * on its list is noise, whoever wrote it. Pass them whenever they are known
     * — without them this falls back to trusting position alone.
     *
     * Nothing returned here is trusted downstream either: ruleFromDecision()
     * and answerFromDecision() re-check the id against the real options.
     */
    public static function parseDecision(string $answer, array $offeredIds = []): ?string
    {
        $answer = trim($answer);

        // A reasoning model whose provider inlines the chain of thought rather
        // than returning it in its own field.
        $answer = trim(preg_replace('#<think>.*?</think>#is', '', $answer) ?? $answer);

        // Strip anything that looks like a copied placeholder, so an echoed
        // example resolves to nothing rather than to a bogus id.
        if (str_contains($answer, '<') && str_contains($answer, '>')) {
            $answer = trim(preg_replace('/<[^>]*>/', '', $answer) ?? $answer);
        }

        // ```json { "id": 12 } ``` → { "id": 12 }
        $answer = trim(preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $answer) ?? $answer);

        $offered = array_filter(array_map(
            fn ($id) => strtolower(trim((string) $id)),
            $offeredIds
        ), fn ($id) => $id !== '');

        // Tiers, most trustworthy first. Within a tier the LAST id wins.
        foreach ([
            self::jsonIds($answer),
            self::proseIds($answer),
            self::bareId($answer),
        ] as $tier) {
            $tier = array_values(array_filter(
                $tier,
                fn ($id) => $id === 'fallback' || $offered === [] || in_array($id, $offered, true)
            ));

            if ($tier !== []) {
                return end($tier);
            }
        }

        return stripos($answer, 'fallback') !== false ? 'fallback' : null;
    }

    /** Every {"id": ...} in the text, in the order the model wrote them. */
    private static function jsonIds(string $answer): array
    {
        if (!preg_match_all('/\{[^{}]*\}/s', $answer, $braces)) {
            return [];
        }

        $ids = [];

        foreach ($braces[0] as $json) {
            $decoded = json_decode($json, true);

            if (is_array($decoded) && isset($decoded['id']) && is_scalar($decoded['id'])) {
                $ids[] = strtolower(trim((string) $decoded['id']));
            }
        }

        return array_filter($ids, fn ($id) => $id !== '');
    }

    /**
     * Ids named in prose: `id: m19`, `id = 12`, `the id is "m19"`. The separator
     * is required — without it this would also match the option list itself,
     * which is printed as "id m19 | ..." and would hand back whichever option
     * happened to be listed last.
     */
    private static function proseIds(string $answer): array
    {
        // The quote characters are written as \x22 / \x27 escapes so the
        // pattern needs no quoting gymnastics of its own.
        $pattern = '/[\x22\x27]?\bid\b[\x22\x27]?\s*(?:is\s+|[:=])\s*[\x22\x27]?([mt]?\d+|fallback)\b/i';

        if (!preg_match_all($pattern, $answer, $found)) {
            return [];
        }

        return array_map('strtolower', $found[1]);
    }

    /** The whole answer is just an id — the shape we actually asked for. */
    private static function bareId(string $answer): array
    {
        return preg_match('/^\W*([mt]?\d+)\W*$/i', $answer, $m) ? [strtolower($m[1])] : [];
    }

    /** An id that stripped down to nothing is not a decision. */
    private static function nonEmpty(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }

}
