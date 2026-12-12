<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

    /**
     * A fresh WhatsApp connection for this number, keeping its login (no QR). Repairs a number that shows
     * "Connected" but receives nothing; WhatsApp then re-sends what it could not deliver in the meantime.
     */
    public function restart(WaLiteAccount $account): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/restart");
    }

    public function logout(WaLiteAccount $account): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/logout");
    }

    /**
     * Link by phone number instead of QR: starts the session and returns its info with
     * pairing_code, which the employee types in WhatsApp → Linked devices → Link with phone number.
     */
    public function pair(WaLiteAccount $account, string $phone): array
    {
        return $this->newerGateway(fn () => $this->call('post', "/sessions/{$account->session_key}/pair", ['phone' => $phone]));
    }

    /** ['phone' => digits, 'exists' => bool, 'jid' => ?string] — whether the number has WhatsApp. */
    public function checkNumber(WaLiteAccount $account, string $phone): array
    {
        return $this->newerGateway(fn () => $this->call('get', "/sessions/{$account->session_key}/check", ['phone' => $phone]));
    }

    /** A gateway from before pairing codes / number checks answers 404 with no error text. */
    protected function newerGateway(\Closure $call): array
    {
        try {
            return $call();
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'Gateway error 404') {
                throw new RuntimeException('The WhatsApp gateway on the server is an older version without this feature. Update wa-gateway and restart it (pm2 restart), or use the QR code.');
            }
            throw $e;
        }
    }

    /**
     * @param  array|null  $media  ['base64' => ..., 'mimetype' => ..., 'filename' => ...], or ['file' => absolute
     *                             path on this server, 'mimetype' => ..., 'filename' => ...]: sent from disk when
     *                             walite.gateway.send_from_disk is on, else read here and sent as base64.
     * @return array{id: string, jid: string, phone: string, timestamp: int}
     */
    /** $quoted: reply to an earlier message — ['id' => wa id, 'from_me' => bool, 'participant' => ?jid, 'type' => ?, 'text' => ?] */
    public function send(WaLiteAccount $account, string $to, ?string $text, ?array $media = null, ?array $quoted = null): array
    {
        if ($media !== null && isset($media['file'])) {
            $file = (string) $media['file'];
            unset($media['file']);
            if (config('walite.gateway.send_from_disk')) {
                try {
                    return $this->sendNow($account, $to, $text, $media + ['path' => $file], $quoted);
                } catch (RuntimeException $e) {
                    if (! self::pathRefused($e->getMessage())) {
                        throw $e;
                    }
                    // Refused before anything was sent: send the same message the old way.
                    Log::warning('[WaLite] gateway could not send the file from disk, sending it as before: '.$e->getMessage());
                }
            }
            $bytes = is_readable($file) ? file_get_contents($file) : false;
            if ($bytes === false) {
                throw new RuntimeException('The attachment "'.($media['filename'] ?? basename($file)).'" could not be read.');
            }
            $media['base64'] = base64_encode($bytes);
        }

        return $this->sendNow($account, $to, $text, $media, $quoted);
    }

    /**
     * The gateway refused media.path before sending anything: a gateway without send-from-disk ("media.base64 or
     * media.url is required"), or one that cannot read that file ("media.path: ...").
     */
    public static function pathRefused(string $error): bool
    {
        return str_starts_with($error, 'media.path:') || $error === 'media.base64 or media.url is required';
    }

    protected function sendNow(WaLiteAccount $account, string $to, ?string $text, ?array $media, ?array $quoted): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/send", array_filter([
            'to' => $to,
            'text' => $text,
            'media' => $media,
            'quoted' => $quoted,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Change the text of a message this number sent. $jid is the chat or group jid. */
    public function editMessage(WaLiteAccount $account, string $jid, string $messageId, string $text): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/edit", ['jid' => $jid, 'id' => $messageId, 'text' => $text]);
    }

    /** Delete for everyone a message this number sent. */
    public function deleteMessage(WaLiteAccount $account, string $jid, string $messageId): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/delete", ['jid' => $jid, 'id' => $messageId]);
    }

    /** Profile picture of a contact or group (jpeg bytes), or null. */
    public function avatar(WaLiteAccount $account, string $jid): ?string
    {
        try {
            $response = $this->http()->timeout(20)->get("/sessions/{$account->session_key}/avatar", ['jid' => $jid]);
        } catch (\Throwable $e) {
            return null;
        }

        return $response->successful() && strlen($response->body()) > 100 ? $response->body() : null;
    }

    /** Send to a WhatsApp group this number is a member of. */
    public function sendGroup(WaLiteAccount $account, string $groupJid, ?string $text, ?array $media = null, ?array $quoted = null): array
    {
        return $this->call('post', "/sessions/{$account->session_key}/send", array_filter([
            'group_jid' => $groupJid,
            'text' => $text,
            'media' => $media,
            'quoted' => $quoted,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Groups this number is in: [{jid, subject, size, announce}] */
    public function groups(WaLiteAccount $account): array
    {
        return $this->call('get', "/sessions/{$account->session_key}/groups")['groups'] ?? [];
    }

    /** Name, description and members of one group. */
    public function groupInfo(WaLiteAccount $account, string $jid): array
    {
        return $this->call('get', "/sessions/{$account->session_key}/groups/".rawurlencode($jid))['group'] ?? [];
    }

    /** Media of a recent group message (fetched only for shared groups). Raw bytes or null. */
    public function groupMedia(WaLiteAccount $account, string $messageId): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]{6,80}$/', $messageId)) {
            return null;
        }
        try {
            $response = $this->http()->timeout(60)->get("/sessions/{$account->session_key}/group-media/{$messageId}");
        } catch (\Throwable $e) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }

    /**
     * Delete every received file the gateway holds for this number. Only for a purged number: the files are
     * the only copy, and a number that is merely removed keeps its chat history (and so its files).
     */
    public function deleteMedia(WaLiteAccount $account): void
    {
        $this->call('delete', "/sessions/{$account->session_key}/media");
    }

    /** Download a media file the gateway saved. Returns raw bytes or null. */
    public function downloadMedia(string $path): ?string
    {
        if (! GatewayMedia::validPath($path)) {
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
