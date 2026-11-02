<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Talks to any provider that speaks the OpenAI /chat/completions format.
 *
 * That covers most of the field — OpenRouter, OpenAI, Groq, Together, DeepSeek,
 * Mistral, Fireworks, LM Studio and Ollama all accept the same request body and
 * return the same response shape. Switching between them is three env vars:
 *
 *   OpenRouter   AI_REPLY_ENDPOINT=https://openrouter.ai/api/v1/chat/completions
 *   OpenAI       AI_REPLY_ENDPOINT=https://api.openai.com/v1/chat/completions
 *   Groq         AI_REPLY_ENDPOINT=https://api.groq.com/openai/v1/chat/completions
 *   Ollama       AI_REPLY_ENDPOINT=http://localhost:11434/v1/chat/completions
 *
 * plus AI_REPLY_MODEL and AI_REPLY_KEY. A provider with a genuinely different
 * shape (Anthropic's /v1/messages, Gemini's generateContent) gets its own class
 * against ReplyChoiceClient rather than special cases in here.
 */
class OpenAiCompatibleClient implements ReplyChoiceClient
{
    public function __construct(
        private string $endpoint,
        private ?string $key,
        private string $model,
        private int $timeout = 15,
        private array $extraHeaders = [],
        private int $maxTokens = 512,
        private bool $jsonMode = true,
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            (string) config('services.ai_reply.endpoint'),
            config('services.ai_reply.key'),
            (string) config('services.ai_reply.model'),
            (int) config('services.ai_reply.timeout', 15),
            (array) config('services.ai_reply.headers', []),
            (int) config('services.ai_reply.max_tokens', 512),
            (bool) config('services.ai_reply.json_mode', true),
        );
    }

    public function isReady(): bool
    {
        // A local model needs no key, so only the endpoint and model are required.
        return trim($this->endpoint) !== '' && trim($this->model) !== '';
    }

    public function ask(string $systemPrompt, string $userPrompt): ?string
    {
        if (!$this->isReady()) {
            Log::warning('AiReply: no endpoint or model configured.');
            return null;
        }

        try {
            $response = $this->post($systemPrompt, $userPrompt, $this->jsonMode);

            // Not every provider or model accepts response_format. One retry
            // without it keeps those working rather than failing every reply.
            if ($this->jsonMode && $response->status() === 400) {
                Log::info('AiReply: provider rejected JSON mode, retrying without it.');
                $response = $this->post($systemPrompt, $userPrompt, false);
            }

            if ($response->failed()) {
                Log::warning('AiReply: provider returned HTTP ' . $response->status() . ' — ' . mb_substr($response->body(), 0, 300));
                return null;
            }

            $content = $response->json('choices.0.message.content');

            // A model cut off mid-thought has not decided anything. Its partial
            // output is its reasoning, which quotes the prompt back at us — so
            // parsing it reads an id out of our own instructions. Deferring is
            // the honest outcome, and the reply falls to the keyword rules.
            if ($response->json('choices.0.finish_reason') === 'length') {
                Log::warning('AiReply: the model hit the token limit before answering'
                    . ' (AI_REPLY_MAX_TOKENS=' . $this->maxTokens . '). Raise it, or use a model'
                    . ' that does not reason at length.');
                return null;
            }

            if (!is_string($content) || trim($content) === '') {
                Log::warning('AiReply: provider returned no usable content — ' . mb_substr($response->body(), 0, 300));
                return null;
            }

            return trim($content);
        } catch (Throwable $e) {
            // Never let a provider problem surface as a failed reply.
            Log::warning('AiReply: call to ' . $this->endpoint . ' failed — ' . $e->getMessage());
            return null;
        }
    }

    /**
     * One /chat/completions call.
     *
     * JSON mode is what keeps a reasoning model's chain of thought out of the
     * answer: with it the provider returns the object we asked for and puts the
     * working in its own field, so nothing has to be salvaged from prose.
     */
    private function post(string $systemPrompt, string $userPrompt, bool $jsonMode)
    {
        $request = Http::timeout($this->timeout)
            ->acceptJson()
            ->asJson()
            ->withHeaders($this->extraHeaders);

        if (!empty($this->key)) {
            $request = $request->withToken($this->key);   // Authorization: Bearer …
        }

        $body = [
            'model'    => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user',   'content' => $userPrompt],
            ],
            'temperature' => 0,
            // Room to think. The answer itself is a few tokens, but reasoning
            // models emit their working first and get cut off mid-thought on a
            // tight budget — returning nothing usable instead of an id.
            'max_tokens'  => $this->maxTokens,
        ];

        if ($jsonMode) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        return $request->post($this->endpoint, $body);
    }
}
