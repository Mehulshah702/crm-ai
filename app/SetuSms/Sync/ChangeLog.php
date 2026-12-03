<?php

namespace App\SetuSms\Sync;

use App\SetuSms\SetuSms;
use Illuminate\Support\Facades\DB;

/**
 * Setu-SMS's change log (table setusms_changes): which row of leads / contacts / contact_company_phones / contact_company_emails changed.
 * It only names the row. What the row looks like NOW is resolved when Setu-SMS reads (Changes::read), so a burst of edits is one upsert and a row that was
 * deleted afterwards comes out as a delete, whatever op was logged.
 *
 * Written from the model events (ChangeObservers), from BulkGate's Raw::update / Raw::created (the places that write with the query builder) and from a few
 * explicit calls where phones are deleted in bulk. Does nothing at all while the Setu-SMS link is off.
 * What it cannot see (a raw write nobody wrapped) is found by the fingerprint audit that Setu-SMS runs every 5 minutes.
 */
class ChangeLog
{
    public const RETENTION_DAYS = 7;

    /** Log one row (the company is looked up when not known). */
    public static function record(string $table, int $rowId, string $op = 'upsert', ?int $adminId = null): void
    {
        if (! SetuSms::enabled() || ! in_array($table, Tables::BIG, true) || $rowId <= 0) {
            return;
        }
        try {
            $adminId ??= self::company($table, $rowId);
            if (! $adminId) {
                return;
            }
            DB::table('setusms_changes')->insert(['admin_id' => $adminId, 'tbl' => $table, 'row_id' => $rowId, 'op' => $op === 'delete' ? 'delete' : 'upsert', 'created_at' => now()]);
            SetuSms::nudge($adminId, ['big']);
        } catch (\Throwable $e) {
            // a lead, a contact or a phone must save even when the log cannot be written (its table not migrated yet): the fingerprint audit finds what was missed
            \Illuminate\Support\Facades\Log::warning('SetuSms: change log not written for '.$table.' #'.$rowId.': '.$e->getMessage());
        }
    }

    /** The company a row belongs to (phones and emails: through their contact). Null when the row is not there any more. */
    public static function company(string $table, int $rowId): ?int
    {
        $id = match ($table) {
            'contact_company_phones', 'contact_company_emails' => DB::table('contacts')->where('id', DB::table($table)->where('id', $rowId)->value('contact_id'))->value('admin_id'),
            default => DB::table($table)->where('id', $rowId)->value('admin_id'),
        };

        return $id ? (int) $id : null;
    }

    /** Every phone and email a contact has right now: after a raw insert that did not log them. */
    public static function contactChildren(int $contactId, ?int $adminId = null): void
    {
        if (! SetuSms::enabled()) {
            return;
        }
        $adminId ??= (int) DB::table('contacts')->where('id', $contactId)->value('admin_id');
        if (! $adminId) {
            return;
        }
        foreach (['contact_company_phones', 'contact_company_emails'] as $table) {
            foreach (DB::table($table)->where('contact_id', $contactId)->pluck('id') as $id) {
                self::record($table, (int) $id, 'upsert', $adminId);
            }
        }
    }

    /**
     * BEFORE a bulk delete of phones or emails (`$contact->phones()->delete()` fires no model events): log what is about to go.
     * Pass the relation or query that is about to be deleted.
     */
    public static function beforeBulkDelete($query): void
    {
        if (! SetuSms::enabled()) {
            return;
        }
        $table = $query->getModel()->getTable();
        if (! in_array($table, ['contact_company_phones', 'contact_company_emails'], true)) {
            return;
        }
        $rows = (clone $query)->get(['id', 'contact_id']);
        $company = DB::table('contacts')->whereIn('id', $rows->pluck('contact_id')->unique()->all())->pluck('admin_id', 'id');
        foreach ($rows as $r) {
            self::record($table, (int) $r->id, 'delete', (int) ($company[$r->contact_id] ?? 0) ?: null);
        }
    }

    // ---- the Raw::update / Raw::created hooks (app/BulkGate/Changes/Raw.php) ----

    /** Before a raw write to leads or contacts: remember each row's company (a row may be gone afterwards). @return array{table: string, ids: array<int,int>}|null */
    public static function rawBegin(string $model, array $ids): ?array
    {
        $table = self::rawTable($model);
        if (! $table || $ids === [] || ! SetuSms::enabled()) {
            return null;
        }
        $map = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table($table)->whereIn('id', $chunk)->pluck('admin_id', 'id') as $id => $admin) {
                $map[(int) $id] = (int) $admin;
            }
        }

        return ['table' => $table, 'ids' => $map];
    }

    /** After the raw write: every row it may have touched is logged (reading resolves what became of it). */
    public static function rawEnd(?array $mark): void
    {
        if (! $mark) {
            return;
        }
        foreach ($mark['ids'] as $id => $admin) {
            self::record($mark['table'], $id, 'upsert', $admin);
        }
    }

    /** A row was just inserted with the query builder. A contact's phones and emails are logged with it. */
    public static function rawCreated(string $model, ?int $id): void
    {
        $table = self::rawTable($model);
        if (! $table || ! $id || ! SetuSms::enabled()) {
            return;
        }
        self::record($table, $id, 'upsert');
        if ($table === 'contacts') {
            self::contactChildren($id);
        }
    }

    private static function rawTable(string $model): ?string
    {
        return match ($model) {
            \App\Models\Lead::class => 'leads',
            \App\Models\Contact::class => 'contacts',
            default => null,
        };
    }

    // ---- reading helpers and housekeeping ----

    /** The log's current end: the highest sequence of all companies, 0 while the log is empty. */
    public static function end(): int
    {
        return (int) DB::table('setusms_changes')->max('id');
    }

    /** Old log rows (never the newest one: it is what an idle company's cursor moves to) and old timeline keys. @return array{changes: int, keys: int} */
    public static function prune(): array
    {
        $newest = (int) DB::table('setusms_changes')->max('id');
        $changes = DB::table('setusms_changes')->where('id', '<', $newest)->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
        $keys = DB::table('setusms_timeline_keys')->where('created_at', '<', now()->subDays(90))->delete();

        return ['changes' => $changes, 'keys' => $keys];
    }
}
