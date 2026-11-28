<?php

namespace App\TransactionLog;

/**
 * The few calls the rest of the app makes to enrich the transaction it is part of.
 * All of them do nothing when the log is off or no transaction is open, and none can throw.
 *
 *   TxLog::company($adminId);                 // this transaction belongs to this company
 *   TxLog::summary('Telecaller call.created'); // the one line shown in the list
 *   TxLog::signature(true);                   // the webhook signature checked out
 *   TxLog::ref('telecaller_events', 55);      // the row in another table that holds more about it
 */
final class TxLog
{
    public static function enabled(): bool
    {
        return (bool) config('transactionlog.enabled');
    }

    public static function company(?int $companyId): void
    {
        if ($companyId && self::enabled() && TraceContext::get('company') === null) {
            TraceContext::set('company', (int) $companyId);
        }
    }

    public static function summary(string $summary): void
    {
        if (self::enabled()) {
            TraceContext::set('summary', mb_substr($summary, 0, 255));
        }
    }

    public static function signature(bool $valid): void
    {
        if (self::enabled()) {
            TraceContext::set('signature', $valid);
        }
    }

    public static function ref(string $type, ?int $id): void
    {
        if ($id && self::enabled()) {
            TraceContext::set('ref_type', $type);
            TraceContext::set('ref_id', $id);
        }
    }

    /** A record this transaction created / updated / deleted. */
    public static function affected(string $model, int $id, string $action, array $fields = []): void
    {
        if (! self::enabled() || ! TraceContext::active()) {
            return;
        }
        $entry = ['model' => $model, 'id' => $id, 'action' => $action];
        if ($fields !== []) {
            $entry['fields'] = array_slice($fields, 0, 30);
        }
        TraceContext::addAffected($entry, (int) config('transactionlog.max_affected', 200));
    }
}
