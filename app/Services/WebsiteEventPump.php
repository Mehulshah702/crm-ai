<?php

namespace App\Services;

use App\Models\WebsiteEventLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Drives website events from "received" to "done", with no queue worker.
 *
 * The website is entitled to be dumb: it POSTs and gets an immediate 202.
 * Everything after that — ordering, concurrency, retries, recovering from a
 * process that died mid-flight — is this class's problem, which is the point.
 *
 * The work queue is the website_event_logs table itself rather than Laravel's
 * jobs table, because that row already has to exist for the admin's Activity
 * screen. Using it as the queue too means there is exactly one place that
 * knows what still needs doing, and an event physically cannot be accepted but
 * then lost: the row is committed before the response is sent.
 *
 * Nothing here depends on `queue:work` running. Processing happens in the same
 * PHP process immediately after the response is flushed, and anything missed —
 * because the server was restarted at the wrong moment — is picked up by the
 * next request that arrives, or by the scheduled command.
 */
class WebsiteEventPump
{
    /** Give up after this many tries and leave the row visible as failed. */
    private const MAX_ATTEMPTS = 3;

    /** A claim older than this means the process holding it died. */
    private const STALE_MINUTES = 5;

    /** How long one shopper's lock is held, and how long to wait for it. */
    private const LOCK_SECONDS = 30;
    private const LOCK_WAIT_SECONDS = 5;

    /**
     * Process one specific event. Returns false when another process already
     * owns it, which is normal and not an error.
     */
    public function pump(int $logId): bool
    {
        $log = WebsiteEventLog::with('integration')->find($logId);

        if (!$log || !$log->integration) {
            return false;
        }

        if (!$this->claim($log)) {
            return false;
        }

        $this->runClaimed($log->refresh());

        return true;
    }

    /**
     * Process whatever is outstanding: events never started, and events whose
     * claim went stale because the process handling them died.
     *
     * Called opportunistically on inbound webhooks and by the scheduled
     * command, so the system heals itself from ordinary traffic alone.
     */
    public function pumpPending(int $limit = 25): int
    {
        $ids = WebsiteEventLog::query()
            ->where(function ($query) {
                $query->where('status', 'queued')
                    // A claim that is old, or absent entirely, belongs to a
                    // process that is no longer running. Treating a missing
                    // claim as stale matters: without it a row written by
                    // anything other than claim() would sit in "processing"
                    // forever, invisible to every sweep.
                    ->orWhere(function ($stale) {
                        $stale->where('status', 'processing')
                            ->where(function ($claim) {
                                $claim->whereNull('claimed_at')
                                    ->orWhere('claimed_at', '<=', now()->subMinutes(self::STALE_MINUTES));
                            });
                    });
            })
            ->orderBy('id')          // oldest first, so a shopper's events keep their order
            ->limit($limit)
            ->pluck('id');

        $done = 0;

        foreach ($ids as $id) {
            if ($this->pump($id)) {
                $done++;
            }
        }

        return $done;
    }

    // ------------------------------------------------------------------ internals

    /**
     * Take ownership of a row, or discover that someone else already has.
     *
     * One UPDATE with the status in the WHERE clause is what makes this safe:
     * two processes racing on the same event both run the statement, the
     * database serialises them, and exactly one sees a row affected. Reading
     * the row and then writing it would leave a window where both see "queued"
     * and both process it, which is how a shopper ends up with two leads.
     */
    private function claim(WebsiteEventLog $log): bool
    {
        $affected = WebsiteEventLog::query()
            ->where('id', $log->id)
            ->where(function ($query) {
                $query->where('status', 'queued')
                    // A claim that is old, or absent entirely, belongs to a
                    // process that is no longer running. Treating a missing
                    // claim as stale matters: without it a row written by
                    // anything other than claim() would sit in "processing"
                    // forever, invisible to every sweep.
                    ->orWhere(function ($stale) {
                        $stale->where('status', 'processing')
                            ->where(function ($claim) {
                                $claim->whereNull('claimed_at')
                                    ->orWhere('claimed_at', '<=', now()->subMinutes(self::STALE_MINUTES));
                            });
                    });
            })
            ->update([
                'status'     => 'processing',
                'claimed_at' => now(),
                'attempts'   => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        return $affected === 1;
    }

    private function runClaimed(WebsiteEventLog $log): void
    {
        if ($log->attempts > self::MAX_ATTEMPTS) {
            $this->markFailed($log, 'Gave up after ' . self::MAX_ATTEMPTS . ' attempts. ' . ($log->outcome ?? ''));

            return;
        }

        $lock = $this->lockFor($log);

        // Serialise everything for one shopper. Two events arriving together
        // for someone the CRM has never seen would otherwise both find no
        // contact and both create one, splitting them across two leads.
        if ($lock && !$lock->get()) {
            if (!$lock->block(self::LOCK_WAIT_SECONDS, fn () => true)) {
                $this->release($log);

                return;
            }
        }

        try {
            (new WebsiteEventProcessor($log->integration))->process($log);
        } catch (\Throwable $e) {
            report($e);

            if ($log->attempts >= self::MAX_ATTEMPTS) {
                $this->markFailed($log, $e->getMessage());
            } else {
                // Back to the pile; the next pump picks it up.
                $this->release($log, $e->getMessage());
            }
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * One lock per shopper per tenant. Keyed on the identity in the payload
     * rather than the contact id, because at this point the contact may not
     * exist yet — which is exactly the case that needs protecting.
     */
    private function lockFor(WebsiteEventLog $log)
    {
        $data  = is_array($log->payload['data'] ?? null) ? $log->payload['data'] : [];
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));

        $identity = $phone !== ''
            ? substr(preg_replace('/\D/', '', $phone), -10)
            : strtolower($email);

        if ($identity === '') {
            return null;
        }

        return Cache::lock('website-event:' . $log->admin_id . ':' . md5($identity), self::LOCK_SECONDS);
    }

    private function release(WebsiteEventLog $log, ?string $note = null): void
    {
        $log->forceFill([
            'status'     => 'queued',
            'claimed_at' => null,
            'outcome'    => $note ? 'Retrying after: ' . $note : $log->outcome,
        ])->save();
    }

    private function markFailed(WebsiteEventLog $log, string $error): void
    {
        $log->forceFill([
            'status'     => 'failed',
            'claimed_at' => null,
            'outcome'    => trim($error),
        ])->save();
    }
}
