<?php

namespace App\SetuSms\Sync;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The four big tables (leads, contacts, contact_company_phones, contact_company_emails) as Setu-SMS copies them: one company's rows, in the contract's shape.
 * Used for the first load and repairs (`rows`), to resolve the current row behind a change (`changes`) and by the fingerprint.
 * Soft-deleted leads and contacts are included (with deleted_at): Setu-SMS needs to know they are gone. Phones and emails belong to a company through their contact.
 */
class Rows
{
    public const MAX_LIMIT = 2000;
    public const DEFAULT_LIMIT = 1000;

    /** This company's rows of $table. Columns are qualified so the join for phones and emails stays unambiguous. */
    public static function query(string $table, int $adminId): Builder
    {
        $q = DB::table($table);
        if (in_array($table, ['contact_company_phones', 'contact_company_emails'], true)) {
            return $q->join('contacts as c', 'c.id', '=', $table.'.contact_id')->where('c.admin_id', $adminId);
        }

        return $q->where($table.'.admin_id', $adminId);
    }

    /** @return list<string> the select list, qualified with the table */
    public static function select(string $table): array
    {
        return array_map(fn ($c) => $table.'.'.$c, Tables::columns($table));
    }

    /**
     * A page of rows ordered by id.
     *
     * @return array{rows: list<array>, next_after_id: ?int}
     */
    public static function page(string $table, int $adminId, int $afterId, int $limit): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit ?: self::DEFAULT_LIMIT));
        $got = self::query($table, $adminId)->where($table.'.id', '>', $afterId)->orderBy($table.'.id')->limit($limit + 1)->get(self::select($table));
        $more = $got->count() > $limit;
        $rows = $got->take($limit)->map(fn ($r) => Tables::shape($table, $r))->values()->all();

        return ['rows' => $rows, 'next_after_id' => $more ? (int) end($rows)['id'] : null];
    }

    /**
     * The current rows with these ids (of this company). A row that is gone, or belongs to another company, is simply missing from the answer.
     *
     * @param  list<int>  $ids
     * @return array<int, array> id => row
     */
    public static function byIds(string $table, int $adminId, array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
            foreach (self::query($table, $adminId)->whereIn($table.'.id', $chunk)->get(self::select($table)) as $r) {
                $out[(int) $r->id] = Tables::shape($table, $r);
            }
        }

        return $out;
    }
}
