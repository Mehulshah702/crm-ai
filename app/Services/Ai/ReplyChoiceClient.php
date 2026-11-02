<?php

namespace App\Services\Ai;

/**
 * One AI provider, reduced to the only thing reply automation needs from it:
 * hand it a system prompt and the customer's situation, get back a short answer.
 *
 * Swapping providers means writing one more class against this interface and
 * pointing AI_REPLY_DRIVER at it — nothing in the reply engine changes.
 */
interface ReplyChoiceClient
{
    /**
     * Ask the model a question and return its raw text answer.
     *
     * MUST return null rather than throwing on any failure — timeout, bad key,
     * rate limit, malformed response. Null means "no decision", and the reply
     * engine falls back to keyword matching instead of leaving the customer
     * unanswered.
     */
    public function ask(string $systemPrompt, string $userPrompt): ?string;

    /** Whether this driver has everything it needs to be called at all. */
    public function isReady(): bool;
}
