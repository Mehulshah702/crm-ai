<?php

namespace App\BulkGate\Changes;

use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\BulkGate\Webhooks\V2FanOut;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * THE one place that writes the change log (change_events).
 *
 * - The row is inserted on the same connection, inside the same transaction as the
 *   change itself: a rolled-back change leaves no event, a committed one always has one.
 * - Origin and bulk batch come from App\BulkGate\Origin.
 * - Only companies with the change log switched on (Flags::changeLog) get rows; for
 *   everyone else this is a no-op that costs nothing (the global switch is checked first).
 * - Never throws: a change-log problem must never break saving a lead.
 *
 * *.created events are written straight away (so they keep their place in the order),
 * and their data is rebuilt once the work that created them has finished — after the
 * transaction commits, at the end of the request, job or command — so details saved
 * just after the record (a contact's phones, a lead's tags) are in it.
 */
class ChangeLog
{
    /** @var array<int, Closure():array|null> change event id => rebuilds the data */
    private static array $pendingRefresh = [];

    /**
     * @param  Closure():array|null  $refresh  rebuilds $data later (for *.created); return null to keep it
     * @return int|null the change event id, or null when nothing was written
     */
    public static function record(
        int $companyId,
        string $type,
        string $subjectType,
        int $subjectId,
        ?int $leadId,
        array|Closure $data,
        ?Closure $refresh = null,
    ): ?int {
        if ($companyId <= 0 || ! Flags::changeLog($companyId)) {
            return null;
        }
        if (! Catalogue::has($type)) {
            throw new InvalidArgumentException("Unknown change event type [{$type}].");
        }

        try {
            $ctx = \App\BulkGate\Burst::contextFor($companyId, $type, 'v2');   // bulk context, or the burst guard's
            $now = now();
            $id = (int) DB::table('change_events')->insertGetId([
                'event_uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'event_type' => $type,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'lead_id' => $leadId ?: null,
                'occurred_at' => $now->format('Y-m-d H:i:s.v'),
                'origin' => $ctx['origin'],
                'bulk_batch_id' => $ctx['bulk_batch_id'],
                'payload' => json_encode($data instanceof Closure ? $data() : $data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at' => $now,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[ChangeLog] could not record '.$type, ['company_id' => $companyId, 'subject_id' => $subjectId, 'error' => $e->getMessage()]);

            return null;
        }
        OpenWrites::recorded($id);

        if ($refresh) {
            self::$pendingRefresh[$id] = $refresh;
            if (DB::transactionLevel() > 0) {
                DB::afterCommit(fn () => self::flushPending());
            }
            if (count(self::$pendingRefresh) > 500) {
                self::flushPending();   // a long import: keep memory flat
            }
        }

        // Webhooks v2: queue this event for the company's v2 endpoints once it is committed
        // (registered after the refresh above, so a *.created event is refreshed first).
        if (Flags::global('webhooks_v2')) {
            $event = ['id' => $id, 'company_id' => $companyId, 'type' => $type, 'subject_type' => $subjectType,
                'subject_id' => $subjectId, 'lead_id' => $leadId ?: null, 'bulk_batch_id' => $ctx['bulk_batch_id'], 'origin' => $ctx['origin']];
            DB::afterCommit(fn () => V2FanOut::handle($event));
        }

        return $id;
    }

    /**
     * Rebuild the data of *.created events recorded earlier in this request / job.
     * Run automatically after commit and at the end of the request, job or command.
     */
    public static function flushPending(): void
    {
        $pending = self::$pendingRefresh;
        self::$pendingRefresh = [];

        foreach ($pending as $id => $refresh) {
            try {
                $data = $refresh();
                if (is_array($data)) {
                    DB::table('change_events')->where('id', $id)
                        ->update(['payload' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
                }
            } catch (\Throwable $e) {
                Log::warning('[ChangeLog] could not refresh change event '.$id, ['error' => $e->getMessage()]);
            }
        }
    }

    /** Forget pending refreshes (tests). */
    public static function reset(): void
    {
        self::$pendingRefresh = [];
    }
}
