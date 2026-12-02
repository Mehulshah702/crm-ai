<?php

namespace App\SetuSms;

use App\Models\Lead;
use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;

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

    /**
     * This lead's SMS bell items are read for one person: they opened the Messenger tab, or read the chat in the Setu-SMS app or on its Chats page
     * (Setu-SMS then sends the event sms.read). The card stops glowing for them; other people's unread state is untouched.
     */
    public static function markRead(Lead $lead, int $userId): int
    {
        $user = User::find($userId);
        if (! $user) {
            return 0;
        }
        $ids = Notification::visibleTo($user)->where('channel', 'sms')->where('lead_id', $lead->id)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId))->pluck('id');
        foreach ($ids as $id) {
            NotificationRead::updateOrCreate(['notification_id' => $id, 'user_id' => $userId], ['read_at' => now()]);
        }
        self::forget();

        return $ids->count();
    }

    public static function forget(): void
    {
        self::$memo = [];
    }
}
