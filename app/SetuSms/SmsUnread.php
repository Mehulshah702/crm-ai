<?php

namespace App\SetuSms;

use App\Models\Notification;

/**
 * The leads with an unread SMS reply FOR THE PERSON LOOKING AT THE BOARD (unread = an SMS notification they have not read, as for the bell and WhatsApp).
 * The pipeline board lights these cards and list rows. Computed once per request. Opening the lead's Messenger tab reads them (LeadSmsController).
 */
class SmsUnread
{
    private static array $memo = [];

    /** @return array<int, true> lead id => true (empty when the link is off or the person may not see notifications) */
    public static function leadIds(): array
    {
        $user = auth()->user();
        if (! $user || ! SetuSms::enabled()) {
            return [];
        }
        if (isset(self::$memo[$user->id])) {
            return self::$memo[$user->id];
        }
        $adminId = $user->admin_id ?? $user->id;
        if ($user->id !== $adminId && ! $user->can('notification.view')) {
            return self::$memo[$user->id] = [];
        }

        return self::$memo[$user->id] = array_fill_keys(
            Notification::visibleTo($user)->where('channel', 'sms')->whereNotNull('lead_id')
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))->distinct()->pluck('lead_id')->all(),
            true
        );
    }

    public static function has(int $leadId): bool
    {
        return isset(self::leadIds()[$leadId]);
    }

    public static function forget(): void
    {
        self::$memo = [];
    }
}
