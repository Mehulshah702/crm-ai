<?php

namespace App\Services;

use App\Models\WhatsappMessage;

/**
 * The WhatsApp 24-hour "customer service window".
 *
 * WhatsApp only lets a business send free-form messages for 24 hours after the
 * customer's own last inbound message. Outside that window nothing but an
 * approved template may be sent — the template is what re-opens the window once
 * the customer replies to it.
 *
 * The window belongs to the PHONE NUMBER, not to a lead: a customer who replies
 * on one lead's thread has opened the session for every lead sharing that
 * number. So the lookup is by (tenant, last 10 digits of phone), tenant-scoped
 * so one admin's replies can never open another admin's session.
 */
class WhatsappSession
{
    public const WINDOW_HOURS = 24;

    /**
     * Session state for a customer number inside one tenant.
     *
     * @return array{
     *   open:bool, last_inbound_at:?string, expires_at:?string,
     *   seconds_left:int, window_hours:int
     * }
     */
    public static function forPhone(?int $adminId, ?string $phone): array
    {
        $last10 = substr(preg_replace('/\D/', '', (string) $phone) ?? '', -10);

        if (!$adminId || strlen($last10) < 10) {
            return self::closed();
        }

        $lastInbound = WhatsappMessage::where('admin_id', $adminId)
            ->where('direction', 'inbound')
            ->where('phone', 'like', '%' . $last10)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        if (!$lastInbound) {
            return self::closed();
        }

        $at        = $lastInbound->sent_at ?? $lastInbound->created_at;
        $expiresAt = (clone $at)->addHours(self::WINDOW_HOURS);
        // Raw timestamp arithmetic, so the sign never depends on the Carbon major version.
        $left      = $expiresAt->getTimestamp() - now()->getTimestamp();

        return [
            'open'            => $left > 0,
            'last_inbound_at' => $at->toIso8601String(),
            'expires_at'      => $expiresAt->toIso8601String(),
            'seconds_left'    => max(0, (int) $left),
            'window_hours'    => self::WINDOW_HOURS,
        ];
    }

    /**
     * True when a free-form message may be sent to this number right now.
     */
    public static function isOpen(?int $adminId, ?string $phone): bool
    {
        return self::forPhone($adminId, $phone)['open'];
    }

    /**
     * @return array{open:bool, last_inbound_at:null, expires_at:null, seconds_left:int, window_hours:int}
     */
    private static function closed(): array
    {
        return [
            'open'            => false,
            'last_inbound_at' => null,
            'expires_at'      => null,
            'seconds_left'    => 0,
            'window_hours'    => self::WINDOW_HOURS,
        ];
    }
}
