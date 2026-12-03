<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;

/**
 * `changes` (docs/setu-sms-sync.md): what changed in a company's big tables since Setu-SMS's cursor.
 *
 *  - cursor null / absent = "from now": no history, just where this company's log stands (next_cursor: its highest sequence, 0 when the log is empty).
 *    Setu-SMS takes it BEFORE its first full copy and continues from it with a NUMBER, so nothing changed during the copy is missed.
 *  - a number, 0 included = "after this sequence" (0 = from the very beginning of the log: the first change ever recorded is not skipped).
 *    The log rows after it, oldest first, at most `limit`; several changes to one row collapse into the last one; every upserted id comes with its CURRENT row
 *    in `rows` (a row that is gone comes out as a delete, whatever was logged), so the data is never older than the answer and applying a page twice changes nothing.
 *  - reset: the cursor is beyond the log's end or older than what the log still holds (7-day retention): Setu-SMS must copy everything again and start over from cursor null.
 *  - next_cursor: the last sequence returned while there is more; when the company's entries are used up, the log's end (so a quiet company's cursor never ages out of the retention).
 *    "From now" never hands out a cursor older than the log's oldest retained row minus one, so the very next call is not a reset.
 */
class Changes
{
    /** @param  int|string|null  $cursor  null = from now; a number = after that sequence */
    public static function read(int $adminId, $cursor, ?int $limit): array
    {
        $limit = max(1, min(Rows::MAX_LIMIT, $limit ?: Rows::DEFAULT_LIMIT));
        $empty = array_fill_keys(Tables::BIG, []);
        $end = ChangeLog::end();
        $oldest = (int) DB::table('setusms_changes')->min('id');

        if ($cursor === null || $cursor === '') {
            $mine = (int) DB::table('setusms_changes')->where('admin_id', $adminId)->max('id');

            return self::answer([], $empty, $oldest ? max($mine, $oldest - 1) : 0, false, false);
        }
        $cursor = (int) $cursor;
        if ($cursor > $end || ($oldest && $cursor + 1 < $oldest)) {
            return self::answer([], $empty, 0, false, true);
        }

        $log = DB::table('setusms_changes')->where('admin_id', $adminId)->where('id', '>', $cursor)->where('id', '<=', $end)
            ->orderBy('id')->limit($limit + 1)->get(['id', 'tbl', 'row_id']);
        $more = $log->count() > $limit;
        $log = $log->take($limit);
        $next = $more ? (int) $log->last()->id : $end;

        // the last entry per row wins; entries stay in sequence order
        $latest = [];
        foreach ($log as $e) {
            $latest[$e->tbl.':'.$e->row_id] = ['seq' => (int) $e->id, 'table' => $e->tbl, 'id' => (int) $e->row_id];
        }
        $byTable = [];
        foreach ($latest as $e) {
            $byTable[$e['table']][] = $e['id'];
        }
        $rows = $empty;
        $current = [];
        foreach ($byTable as $table => $ids) {
            $current[$table] = Rows::byIds($table, $adminId, $ids);
            $rows[$table] = array_values($current[$table]);
        }
        $changes = [];
        foreach ($latest as $e) {
            $changes[] = $e + ['op' => isset($current[$e['table']][$e['id']]) ? 'upsert' : 'delete'];
        }
        usort($changes, fn ($a, $b) => $a['seq'] <=> $b['seq']);

        return self::answer($changes, $rows, $next, $more, false);
    }

    private static function answer(array $changes, array $rows, int $next, bool $more, bool $reset): array
    {
        // the contract's key order: seq, table, id, op
        $changes = array_map(fn ($c) => ['seq' => $c['seq'], 'table' => $c['table'], 'id' => $c['id'], 'op' => $c['op']], $changes);

        return ['changes' => $changes, 'rows' => $rows, 'next_cursor' => $next, 'has_more' => $more, 'reset' => $reset];
    }
}
