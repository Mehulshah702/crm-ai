<?php

namespace App\BulkGate\Changes;

use App\BulkGate\Flags;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * sync_changes: "what changed in my company since cursor X?"
 *
 *   ChangeFeed::read($companyId, $since, $limit, $types)
 *   → ['changes' => [v2 envelopes…], 'deleted' => ['leads' => [ids], 'contacts' => [ids]],
 *      'next_cursor' => '…', 'has_more' => bool]
 *
 * $since is an opaque cursor from an earlier call, an ISO-8601 time, or empty for
 * "the last 24 hours". Every call is scoped to one company. A reader never gets past
 * a change that is still being committed (OpenWrites, and the settle seconds), so
 * following next_cursor never skips anything.
 */
class ChangeFeed
{
    public const MAX_LIMIT = 500;

    public const DEFAULT_LIMIT = 100;

    private const CURSOR_PREFIX = 'c1:';

    /**
     * @param  string[]  $types
     *
     * @throws ChangeFeedException
     */
    public static function read(int $companyId, ?string $since, ?int $limit = null, array $types = []): array
    {
        if (! Flags::changeLog($companyId)) {
            throw new ChangeFeedException('change_log_disabled',
                'The change log is not switched on for this account, so there are no changes to sync. Ask SetuCRM support to switch on "change log" for it.');
        }

        $limit = $limit === null ? self::DEFAULT_LIMIT : $limit;
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new ChangeFeedException('invalid_limit', 'limit must be between 1 and '.self::MAX_LIMIT.'.');
        }
        $types = array_values(array_unique(array_filter(array_map('strval', $types))));
        if ($unknown = array_values(array_diff($types, Catalogue::keys()))) {
            throw new ChangeFeedException('invalid_types', 'Unknown event type(s): '.implode(', ', $unknown).'. Known: '.implode(', ', Catalogue::keys()).'.');
        }

        $after = self::start($since);
        $upTo = self::readableUpTo($after);

        $rows = ChangeEvent::query()
            ->where('company_id', $companyId)
            ->where('id', '>', $after)
            ->when($upTo !== null, fn ($q) => $q->where('id', '<=', $upTo))
            ->when($types !== [], fn ($q) => $q->whereIn('event_type', $types))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);

        // Nothing for this company yet: still move the cursor up to what is safely readable,
        // so the next call does not rescan other companies' rows.
        $last = $rows->isNotEmpty()
            ? (int) $rows->last()->id
            : max($after, (int) ($upTo ?? DB::table('change_events')->max('id')));

        $deleted = ['leads' => [], 'contacts' => []];
        foreach ($rows as $row) {
            if ($row->event_type === 'lead.deleted') {
                $deleted['leads'][] = (int) $row->subject_id;
            } elseif ($row->event_type === 'contact.deleted') {
                $deleted['contacts'][] = (int) $row->subject_id;
            }
        }

        return [
            'changes' => $rows->map(fn (ChangeEvent $e) => $e->envelope())->values()->all(),
            'deleted' => ['leads' => array_values(array_unique($deleted['leads'])), 'contacts' => array_values(array_unique($deleted['contacts']))],
            'next_cursor' => self::encode($last),
            'has_more' => $hasMore,
        ];
    }

    public static function encode(int $id): string
    {
        return rtrim(strtr(base64_encode(self::CURSOR_PREFIX.$id), '+/', '-_'), '=');
    }

    /** The id to read after, from a cursor, a time, or nothing (= last 24 hours). */
    private static function start(?string $since): int
    {
        $since = trim((string) $since);
        if ($since === '') {
            return self::idAtTime(now()->subDay());
        }

        $decoded = base64_decode(strtr($since, '-_', '+/'), true);
        if ($decoded !== false && str_starts_with($decoded, self::CURSOR_PREFIX) && ctype_digit(substr($decoded, strlen(self::CURSOR_PREFIX)))) {
            $id = (int) substr($decoded, strlen(self::CURSOR_PREFIX));
            $oldest = (int) DB::table('change_events')->min('id');
            // Every cursor we hand out is at least (an existing id - 1); below that, the purge took rows.
            if ($oldest > 0 && $id < $oldest - 1) {
                throw new ChangeFeedException('cursor_expired',
                    'This cursor is older than the change log keeps ('.self::retention().' days). Re-read your data, then sync again with since = an ISO time or empty.');
            }

            return $id;
        }

        try {
            $time = Carbon::parse($since);
        } catch (\Throwable $e) {
            throw new ChangeFeedException('invalid_cursor', 'since must be a cursor from an earlier call, an ISO-8601 time, or empty.');
        }
        if ($time->lt(now()->subDays(self::retention()))) {
            throw new ChangeFeedException('cursor_expired', 'The change log keeps '.self::retention().' days. Use a later time.');
        }

        return self::idAtTime($time);
    }

    /** The last id before the first change at or after $time (ids follow time). */
    private static function idAtTime(Carbon $time): int
    {
        $first = DB::table('change_events')->where('occurred_at', '>=', $time->format('Y-m-d H:i:s.v'))
            ->orderBy('occurred_at')->value('id');

        return $first !== null ? (int) $first - 1 : (int) DB::table('change_events')->max('id');
    }

    /**
     * The highest id that is safe to read: below any transaction still holding change
     * events, and below the first change younger than the settle seconds (a change made
     * just now may still be committing, and so may an older id next to it).
     */
    private static function readableUpTo(int $after): ?int
    {
        $limits = [];
        if (($h = OpenWrites::horizon()) !== null) {
            $limits[] = $h;
        }
        $settle = (int) config('bulkgate.change_log_settle_seconds', 2);
        if ($settle > 0) {
            $fresh = DB::table('change_events')->where('id', '>', $after)
                ->where('occurred_at', '>', now()->subSeconds($settle)->format('Y-m-d H:i:s.v'))
                ->min('id');
            if ($fresh !== null) {
                $limits[] = (int) $fresh - 1;
            }
        }

        return $limits === [] ? null : max($after, min($limits));
    }

    private static function retention(): int
    {
        return max(1, (int) config('bulkgate.change_log_retention_days', 30));
    }
}
