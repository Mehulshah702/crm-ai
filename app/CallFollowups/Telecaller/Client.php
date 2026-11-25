<?php

namespace App\CallFollowups\Telecaller;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Signed calls to the Telecaller server's CRM API: bearer token plus an HMAC of "{timestamp}.{body}" with the
 * shared secret (X-Setu-Timestamp, X-Setu-Signature). Telecaller refuses a request without both.
 */
class Client
{
    public static function configured(): bool
    {
        return (string) config('telecaller.api_url') !== '' && (string) config('telecaller.api_token') !== '';
    }

    /**
     * @return array{ok: bool, status: ?int, json: ?array, error: string}
     */
    public function post(string $path, string $body, int $timeout = 20): array
    {
        $url = rtrim((string) config('telecaller.api_url'), '/').$path;
        $secret = (string) config('telecaller.webhook_secret');
        $ts = (string) time();

        try {
            $r = Http::timeout($timeout)->withToken((string) config('telecaller.api_token'))->acceptJson()
                ->withHeaders([
                    'X-Setu-Timestamp' => $ts,
                    'X-Setu-Signature' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret),
                ])->withBody($body, 'application/json')->post($url);
        } catch (\Throwable $e) {
            Log::warning('Telecaller call to '.$path.' failed: '.$e->getMessage());

            return ['ok' => false, 'status' => null, 'json' => null, 'error' => 'Telecaller is unreachable: '.$e->getMessage()];
        }
        if (! $r->successful()) {
            $message = $r->json('error') ?: mb_substr(strip_tags($r->body()), 0, 200);

            return ['ok' => false, 'status' => $r->status(), 'json' => $r->json(), 'error' => 'Telecaller answered HTTP '.$r->status().': '.$message];
        }

        return ['ok' => true, 'status' => $r->status(), 'json' => $r->json(), 'error' => ''];
    }
}
