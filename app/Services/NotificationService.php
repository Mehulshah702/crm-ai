<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Single entry point for raising an in-app notification. Every channel
 * (WhatsApp reply, and later SMS/email/etc.) calls {@see self::raise()} — this
 * is the one hook new channels reuse; they never touch the model, controller,
 * or navbar directly.
 *
 * Like {@see \App\Models\WhatsappMessage::logOutbound()}, a failure here must
 * never break the caller (e.g. the inbound webhook), so everything is wrapped
 * and swallowed with a log line.
 */
class NotificationService
{
    /**
     * @param array{
     *   admin_id?: int|null,
     *   channel?: string,
     *   type?: string|null,
     *   lead_id?: int|null,
     *   contact_id?: int|null,
     *   title: string,
     *   body?: string|null,
     *   meta?: array|null
     * } $data
     */
    public static function raise(array $data): ?Notification
    {
        try {
            return Notification::create([
                'admin_id'   => $data['admin_id']   ?? null,
                'channel'    => $data['channel']    ?? 'whatsapp',
                'type'       => $data['type']       ?? null,
                'lead_id'    => $data['lead_id']    ?? null,
                'contact_id' => $data['contact_id'] ?? null,
                'title'      => $data['title'],
                'body'       => isset($data['body']) ? mb_substr((string) $data['body'], 0, 500) : null,
                'meta'       => $data['meta'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::warning('NotificationService::raise failed: ' . $e->getMessage());
            return null;
        }
    }
}
