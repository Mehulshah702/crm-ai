<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;

/**
 * `fingerprint`: for each big table, how many rows the company has and a hash of the columns that matter. Setu-SMS computes the same on its copy every 5 minutes;
 * a difference means a change slipped past the change log, and it repairs that table with a full copy.
 *
 *   hash = SUM(CRC32(CONCAT_WS('|', IFNULL(col1,''), IFNULL(col2,''), ...)))   over the company's rows, as an integer string ("0" when there are none)
 *
 * with the columns of Tables::FINGERPRINT (leads: id, contact_id, title, assigned_to, pipeline_id, stage_id, status, deleted_at; contacts: id, name, deleted_at;
 * phones: id, contact_id, phone; emails: id, contact_id, email). Phones and emails of the company are those whose contact belongs to it.
 */
class Fingerprint
{
    /** @return array{tables: array<string, array{count: int, hash: string}>} */
    public static function of(int $adminId): array
    {
        $out = [];
        foreach (Tables::BIG as $table) {
            $parts = implode(', ', array_map(fn ($c) => "IFNULL({$table}.{$c}, '')", Tables::FINGERPRINT[$table]));
            $row = Rows::query($table, $adminId)->selectRaw("COUNT(*) AS n, COALESCE(SUM(CRC32(CONCAT_WS('|', {$parts}))), 0) AS h")->first();
            $out[$table] = ['count' => (int) $row->n, 'hash' => (string) $row->h];
        }

        return ['tables' => $out];
    }
}
