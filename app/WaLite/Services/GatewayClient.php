<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Talks to the Node.js WhatsApp gateway. */
class GatewayClient
{
    protected function http(): PendingRequest
    {
        $key = config('walite.gateway.key');
        if (! $key) {
            throw new RuntimeException('WALITE_GATEWAY_KEY is not set in .env.');
        }

        return Http::baseUrl(rtrim(config('walite.gateway.url'), '/'))
            ->withHeaders(['X-API-Key' => $key])
            ->acceptJson()
            ->timeout((int) config('walite.gateway.timeout', 30));
    }

    protected function call(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->http()->{$method}($path, $data);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException('Cannot reach the WhatsApp gateway. Is it running? ('.$e->getMessage().')');
        }
        if ($response->failed()) {
            throw new RuntimeException($response->json('error') ?: 'Gateway error '.$response->status());
        }

        return $response->json() ?: [];
    }

    public function start(WaLiteAccount $account): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/start");
    }

    public function status(WaLiteAccount $account): array
    {
        return $this->call('get', "/sessions/{$account->session_key}");
    }

    public function logout(WaLiteAccount $account): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/logout");
    }

    /**
     * @param  array|null  $media  ['base64' => ..., 'mimetype' => ..., 'filename' => ...]
     * @return array{id: string, jid: string, phone: string, timestamp: int}
     */
    public function send(WaLiteAccount $account, string $to, ?string $text, ?array $media = null): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/send", array_filter([
            'to' => $to,
            'text' => $text,
            'media' => $media,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Download a media file the gateway saved. Returns raw bytes or null. */
    public function downloadMedia(string $path): ?string
    {
        if (! preg_match('#^/media/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}$#', $path)) {
            return null;
        }
        try {
            $response = $this->http()->timeout(60)->get($path);
        } catch (\Throwable $e) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }
}
