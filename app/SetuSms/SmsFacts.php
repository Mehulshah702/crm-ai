<?php

namespace App\SetuSms;

use App\Models\Lead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What a lead's SMS conversation adds to the places that describe a lead: the Summary tab, the AI Lead Card, Setu AI and the MCP tools.
 *
 * The conversation lives in Setu-SMS's own database now, so it is ASKED for (SetuSms::conversation, the signed call), never read from tables here:
 * the latest 50 messages, cached 60 seconds per lead. Messages that never left (failed) are left out, and so is the history the phone imported (Setu-SMS leaves it out too).
 * When Setu-SMS cannot be asked (link off, down, slow) every method answers "nothing", and for 30 seconds nobody asks again, so an outage never slows a page down.
 * Counts are of the latest 50 messages: a conversation longer than that is counted as 50.
 */
class SmsFacts
{
    private const KEEP = 50;

    /** @var array<int, ?array> lead id => messages (oldest first), null = could not be asked; one answer per request */
    private static array $memo = [];

    /**
     * Is the SMS conversation available? Without a lead: is the link on. With a lead: could Setu-SMS be asked about it (callers that hide the one-line
     * timeline rows because the full conversation is shown must not hide them when it could not be fetched).
     */
    public static function available(?int $leadId = null): bool
    {
        if (! SetuSms::enabled()) {
            return false;
        }

        return $leadId === null ? true : self::messages($leadId) !== null;
    }

    /** Forget what was asked in this request (tests, and long processes that want fresh answers). */
    public static function forget(): void
    {
        self::$memo = [];
    }

    /** @return list<array{id: int, direction: string, body: string, time: string, source: string, status: string, sent_by_user_id?: ?int}>|null oldest first */
    private static function messages(int $leadId): ?array
    {
        if (array_key_exists($leadId, self::$memo)) {
            return self::$memo[$leadId];
        }
        if (! SetuSms::enabled()) {
            return self::$memo[$leadId] = null;
        }
        $key = 'setusms:facts:'.$leadId;
        try {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return self::$memo[$leadId] = $cached;
            }
            if (Cache::has('setusms:facts:down')) {
                return self::$memo[$leadId] = null;
            }
        } catch (\Throwable $e) {
            // no cache: ask every time
        }

        $lead = Lead::withoutGlobalScopes()->find($leadId);
        if (! $lead) {
            return self::$memo[$leadId] = null;
        }
        [$ok, $r] = SetuSms::conversation($lead, self::KEEP);
        if (! $ok) {
            try {
                Cache::put('setusms:facts:down', 1, 30);
            } catch (\Throwable $e) {
            }

            return self::$memo[$leadId] = null;
        }
        $messages = array_values(array_filter((array) ($r['messages'] ?? []), fn ($m) => is_array($m) && ($m['status'] ?? '') !== 'failed'));
        try {
            Cache::put($key, $messages, 60);
        } catch (\Throwable $e) {
        }

        return self::$memo[$leadId] = $messages;
    }

    /** @return array{received: int, sent: int, last: ?array{direction: string, text: string, at: string, by: string}}|null null when there is no SMS conversation */
    public static function stats(int $leadId): ?array
    {
        $all = self::messages($leadId);
        if (! $all) {
            return null;
        }
        $received = count(array_filter($all, fn ($m) => $m['direction'] === 'in'));
        $sent = count(array_filter($all, fn ($m) => $m['direction'] === 'out' && in_array($m['status'], ['sent', 'delivered'], true)));
        if (! $received && ! $sent) {
            return null;
        }
        $last = end($all);

        return ['received' => $received, 'sent' => $sent, 'last' => [
            'direction' => $last['direction'] === 'in' ? 'received' : 'sent',
            'text' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $last['body'])), 0, 200, '…'),
            'at' => Carbon::parse($last['time'])->toIso8601String(),
            'by' => $last['direction'] === 'in' ? 'customer' : self::who($last['source'] ?? null, $last['sent_by_user_id'] ?? null),
        ]];
    }

    /**
     * The conversation as dated lines for an AI's reading: [time, text], the newest $limit. The caller sorts and trims them into its own timeline.
     * The time is written like the database's own ('Y-m-d H:i:s', the app's time zone), so lines sort next to timeline rows.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function lines(int $leadId, int $limit = 40): array
    {
        $out = [];
        foreach (array_slice(self::messages($leadId) ?? [], -$limit) as $m) {
            $who = $m['direction'] === 'in' ? 'SMS from customer' : 'SMS from us ('.self::who($m['source'] ?? null, $m['sent_by_user_id'] ?? null).')'.(in_array($m['status'], ['queued', 'sending'], true) ? ' [not delivered to the phone yet]' : '');
            $out[] = [Carbon::parse($m['time'])->setTimezone(config('app.timezone'))->toDateTimeString(), $who.': '.trim((string) $m['body'])];
        }

        return array_reverse($out);
    }

    /**
     * Who wrote an outgoing SMS, in words. Setu-SMS names the person (sent_by_user_id) when its conversation answer carries it; without it a person is "a person".
     */
    public static function who(?string $source, $userId): string
    {
        return match ($source) {
            'ai' => 'AI auto-reply',
            'stage_rule' => 'stage rule',
            'bulk' => 'campaign',
            'phone' => $userId ? (string) (DB::table('users')->where('id', $userId)->value('name') ?? 'a person') : 'typed on the employee\'s phone',
            default => $userId ? (string) (DB::table('users')->where('id', $userId)->value('name') ?? 'a person') : 'a person',
        };
    }
}
