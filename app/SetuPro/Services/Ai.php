<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Provider-agnostic AI: chat through any OpenAI-style /chat/completions endpoint,
 * speech-to-text through an OpenAI-style /audio/transcriptions endpoint.
 */
class Ai
{
    /** Presets for the AI connector screen (all speak the OpenAI chat format). */
    public const PROVIDERS = [
        'openrouter' => ['OpenRouter (many models, one key)', 'https://openrouter.ai/api/v1/chat/completions', 'openai/gpt-4o-mini'],
        'openai' => ['OpenAI', 'https://api.openai.com/v1/chat/completions', 'gpt-4o-mini'],
        'anthropic' => ['Anthropic Claude', 'https://api.anthropic.com/v1/chat/completions', 'claude-haiku-5-5'],
        'gemini' => ['Google Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions', 'gemini-2.0-flash'],
        'groq' => ['Groq (fast)', 'https://api.groq.com/openai/v1/chat/completions', 'llama-3.3-70b-versatile'],
        'deepseek' => ['DeepSeek', 'https://api.deepseek.com/chat/completions', 'deepseek-chat'],
        'ollama' => ['Ollama on this computer (no key)', 'http://localhost:11434/v1/chat/completions', 'llama3.1'],
        'custom' => ['Other (OpenAI-compatible)', '', ''],
    ];

    public const STT = [
        'openai' => ['OpenAI Whisper', 'https://api.openai.com/v1/audio/transcriptions', 'whisper-1'],
        'groq' => ['Groq Whisper (fast, low cost)', 'https://api.groq.com/openai/v1/audio/transcriptions', 'whisper-large-v3-turbo'],
        'custom' => ['Other (OpenAI-compatible)', '', ''],
    ];

    private static function company(?int $adminId): ?int
    {
        if ($adminId) {
            return $adminId;
        }
        $u = auth()->user();

        return $u ? (int) ($u->admin_id ?? $u->id) : null;
    }

    /** Chat settings: the company's AI connector screen first, then .env. */
    public static function cfg(?int $adminId = null): array
    {
        $c = config('setupro.ai');
        $id = self::company($adminId);
        if ($id) {
            foreach (['endpoint', 'key', 'model'] as $k) {
                $v = Settings::get($id, 'ai.'.$k);
                if ($v !== null) {
                    $c[$k] = $v;
                }
            }
            $c['enabled'] = Settings::get($id, 'ai.enabled', '1') === '1';
        } else {
            $c['enabled'] = true;
        }

        return $c;
    }

    public static function sttCfg(?int $adminId = null): array
    {
        $c = config('setupro.transcribe');
        if ($id = self::company($adminId)) {
            foreach (['endpoint', 'key', 'model', 'language'] as $k) {
                $v = Settings::get($id, 'stt.'.$k);
                if ($v !== null) {
                    $c[$k] = $v;
                }
            }
        }

        return $c;
    }

    /** A feature switch from the AI connector screen (assistant, nudges, call_summary). */
    public static function feature(string $name, ?int $adminId = null): bool
    {
        $id = self::company($adminId);

        return ! $id || Settings::get($id, 'ai.feature.'.$name, '1') === '1';
    }

    public static function ready(?int $adminId = null): bool
    {
        $c = self::cfg($adminId);
        if (! $c['enabled']) {
            return false;
        }

        return trim((string) $c['endpoint']) !== '' && trim((string) $c['model']) !== ''
            && (trim((string) $c['key']) !== '' || preg_match('#^https?://(localhost|127\.0\.0\.1)#', (string) $c['endpoint']));
    }

    public static function whyNotReady(?int $adminId = null): string
    {
        if (! self::cfg($adminId)['enabled']) {
            return 'AI is switched off for your company. An admin can switch it on in Integrations → Setu AI.';
        }

        return 'AI is not connected yet. An admin can connect it in Integrations → Setu AI (choose a provider such as OpenAI, Claude, Gemini, Groq or OpenRouter and paste its API key).';
    }

    public static function transcribeReady(?int $adminId = null): bool
    {
        $c = self::sttCfg($adminId);

        return trim((string) $c['endpoint']) !== '' && trim((string) $c['key']) !== '';
    }

    /** @param array $messages [['role' => 'system'|'user'|'assistant', 'content' => '...'], ...] */
    public static function chat(array $messages, bool $json = false, ?int $maxTokens = null, ?int $adminId = null): string
    {
        if (! self::ready($adminId)) {
            throw new RuntimeException(self::whyNotReady($adminId));
        }
        $c = self::cfg($adminId);
        $body = ['model' => $c['model'], 'messages' => $messages, 'temperature' => 0.3, 'max_tokens' => $maxTokens ?: $c['max_tokens']];
        $send = function (bool $withJson) use ($c, $body) {
            if ($withJson) {
                $body['response_format'] = ['type' => 'json_object'];
            }

            return Http::timeout($c['timeout'])->withToken((string) $c['key'])
                ->withHeaders(['HTTP-Referer' => url('/'), 'X-Title' => $c['site_name']])
                ->acceptJson()->post($c['endpoint'], $body);
        };
        $r = $send($json);
        if ($json && in_array($r->status(), [400, 422], true)) {
            $r = $send(false);   // some models refuse response_format; the prompt still asks for JSON
        }
        if ($r->failed()) {
            throw new RuntimeException('AI provider error (HTTP '.$r->status().'): '.mb_substr((string) ($r->json('error.message') ?? $r->body()), 0, 300));
        }
        $text = (string) $r->json('choices.0.message.content');
        if (trim($text) === '') {
            throw new RuntimeException('The AI returned an empty answer. Try again or choose another model.');
        }

        return trim($text);
    }

    /** Chat that must return a JSON object; tolerant of ```json fences and text around the object. */
    public static function json(array $messages, ?int $maxTokens = null, ?int $adminId = null): array
    {
        $text = self::chat($messages, true, $maxTokens, $adminId);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
        $a = strpos($text, '{');
        $b = strrpos($text, '}');
        $data = ($a !== false && $b !== false) ? json_decode(substr($text, $a, $b - $a + 1), true) : null;

        return is_array($data) ? $data : ['reply' => $text];
    }

    public static function transcribe(string $absolutePath, string $mime = 'audio/mpeg', ?int $adminId = null): string
    {
        if (! self::transcribeReady($adminId)) {
            throw new RuntimeException('Recording-to-text is not connected: set it up in Integrations → Setu AI (OpenAI or Groq Whisper).');
        }
        $c = self::sttCfg($adminId);
        $req = Http::timeout(300)->withToken((string) $c['key'])->attach('file', fopen($absolutePath, 'r'), basename($absolutePath), ['Content-Type' => $mime]);
        $fields = ['model' => $c['model'], 'response_format' => 'json'];
        if (! empty($c['language'])) {
            $fields['language'] = $c['language'];
        }
        $r = $req->post($c['endpoint'], $fields);
        if ($r->failed()) {
            throw new RuntimeException('Transcription error (HTTP '.$r->status().'): '.mb_substr((string) ($r->json('error.message') ?? $r->body()), 0, 300));
        }

        return trim((string) ($r->json('text') ?? ''));
    }
}
