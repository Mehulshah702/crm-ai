<?php

namespace App\WaLite\Services;

use Illuminate\Support\Carbon;

/**
 * Why the WhatsApp gateway could not connect a number, in words an admin can act on.
 *
 * The gateway reports the last failed connect as last_error {code, message, at} (code is
 * WhatsApp's / Baileys' close code). This turns it into {code, message, fix, detail, at}
 * for the Connect page and walite_account_status. fix says who can solve it:
 *   server = update / restart the WhatsApp gateway on the server (waiting will not help)
 *   phone  = link the number again from the phone
 *   wait   = a passing problem; the gateway retries by itself
 */
class ConnectionError
{
    private const KNOWN = [
        405 => ['server', 'WhatsApp refused the connection (405): the gateway announces an out-of-date WhatsApp Web version. Update the WhatsApp gateway (wa-gateway) on the server to the latest code and restart it. Linked numbers reconnect by themselves afterwards, no new QR scan needed.'],
        401 => ['phone', 'This device was logged out from the phone (WhatsApp → Linked devices). Link the number again.'],
        403 => ['phone', 'WhatsApp blocked this linked device. Check the number in the WhatsApp app, then link it again.'],
        411 => ['phone', 'This number\'s WhatsApp does not support linked devices in this way. Update WhatsApp on the phone, then link it again.'],
        440 => ['phone', 'The number was opened as a linked device somewhere else, which closed this one. Remove the other linked device, then link again.'],
        500 => ['phone', 'The saved login for this number is damaged. Disconnect and link the number again.'],
        408 => ['wait', 'The connection to WhatsApp timed out. The gateway is retrying; check the server\'s internet connection if this stays.'],
        428 => ['wait', 'WhatsApp closed the connection. The gateway is retrying.'],
        503 => ['wait', 'WhatsApp is not available right now. The gateway is retrying.'],
    ];

    /** @return array{code: ?int, message: string, fix: string, detail: ?string, at: ?string}|null */
    public static function describe(mixed $raw): ?array
    {
        if (! is_array($raw) || ($raw === [])) {
            return null;
        }
        $code = isset($raw['code']) && is_numeric($raw['code']) ? (int) $raw['code'] : null;
        if ($code === 515) {
            return null;   // "restart required": a normal step while linking, not a problem
        }
        [$fix, $message] = self::KNOWN[$code] ?? ['wait', 'WhatsApp closed the connection'.($code ? " ({$code})" : '').'. The gateway is retrying; if this stays, restart the WhatsApp gateway on the server.'];

        $at = null;
        if (! empty($raw['at'])) {
            try {
                $at = Carbon::parse((string) $raw['at'])->setTimezone(config('app.timezone'))->toIso8601String();
            } catch (\Throwable) {
            }
        }

        return [
            'code' => $code,
            'message' => $message,
            'fix' => $fix,
            'detail' => isset($raw['message']) ? mb_substr((string) $raw['message'], 0, 300) : null,
            'at' => $at,
        ];
    }
}
