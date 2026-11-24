<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Backs up everything that belongs to one company (tenant = the company admin's user id)
 * before it can be deleted.
 *
 * What is included:
 *  - every row of every table that has an admin_id column equal to the company id;
 *  - the company admin and its employees (users.id = company or users.admin_id = company);
 *  - every row of other tables that points at those rows (lead_id, contact_id, chat_id,
 *    pipeline_id, user_id, …), found through real foreign keys and the *_id naming
 *    convention, followed several levels deep (lead → lead_histories → call_reports …).
 *
 * The file is gzip-compressed JSON lines on the local disk, under company-backups/:
 *   line 1:  {"meta": {...}}
 *   then:    {"t": "<table>", "r": {<row>}} per row
 * Rows are read in chunks, so large companies do not load into memory at once.
 */
class CompanyBackup
{
    /** Framework / global tables that never belong to one company. */
    private const SKIP = [
        'migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions',
        'password_reset_tokens', 'password_resets', 'personal_access_tokens', 'permissions', 'roles',
        'role_has_permissions', 'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring',
        'countries', 'states', 'cities', 'company_deletion_requests',
    ];

    /** Columns that are never followed (they point at shared / global rows). */
    private const NEVER_FOLLOW = ['admin_id', 'country_id', 'state_id', 'city_id', 'role_id', 'permission_id'];

    /** Column → parent table where the name alone is not enough. */
    private const COLUMN_PARENTS = [
        'stage_id' => 'pipleline_stages',
        'master_stage_id' => 'pipleline_stages',
        'datasource_stage_id' => 'data_source_stages',
        'datasource_pipeline_id' => 'data_source_pipelines',
        'created_by' => 'users',
        'updated_by' => 'users',
        'assigned_to' => 'users',
        'user_id' => 'users',
        'sent_by_user_id' => 'users',
        'responsible_id' => 'users',
        'responsible_to' => 'users',
        'requested_by' => 'users',
        'approved_by' => 'users',
        'lead_history_id' => 'lead_histories',
        'parent_followup_id' => 'followups',
        'note_id' => 'notes',
        'followup_id' => 'followups',
    ];

    /** Row ids per table already backed up (only kept for tables something points at). */
    private array $ids = [];

    private array $counts = [];

    /**
     * @return array{path: string, size: int, counts: array<string,int>, rows: int}
     */
    public function run(User $company): array
    {
        $companyId = (int) $company->id;
        $tables = $this->tables();
        $columns = [];
        foreach ($tables as $t) {
            $columns[$t] = Schema::getColumnListing($t);
        }
        $links = $this->links($tables, $columns);
        $parents = array_unique(array_merge(...array_map(fn ($l) => array_values($l), array_values($links) ?: [[]])));

        $dir = 'company-backups';
        $file = $dir.'/company-'.$companyId.'-'.now()->format('Ymd-His').'-'.Str::random(6).'.jsonl.gz';
        Storage::disk('local')->makeDirectory($dir);
        $abs = Storage::disk('local')->path($file);
        $gz = gzopen($abs, 'wb6');
        if (! $gz) {
            throw new \RuntimeException('Could not create the backup file.');
        }

        try {
            gzwrite($gz, json_encode(['meta' => [
                'company_id' => $companyId,
                'company_name' => $company->name,
                'company_email' => $company->email,
                'created_at' => now()->toIso8601String(),
                'app' => config('app.name'),
                'database' => DB::connection()->getDatabaseName(),
            ]], JSON_UNESCAPED_UNICODE)."\n");

            $done = [];

            // 1. The company's users (admin + employees).
            if (in_array('users', $tables, true)) {
                $this->export($gz, 'users', DB::table('users')->where('id', $companyId)
                    ->when(in_array('admin_id', $columns['users'], true), fn ($q) => $q->orWhere('admin_id', $companyId)), $parents);
                $done['users'] = true;
            }

            // 2. Every table with admin_id = company.
            foreach ($tables as $t) {
                if (isset($done[$t]) || ! in_array('admin_id', $columns[$t], true)) {
                    continue;
                }
                $this->export($gz, $t, DB::table($t)->where('admin_id', $companyId), $parents);
                $done[$t] = true;
            }

            // 3. Tables that only point at rows already backed up (several levels deep).
            for ($pass = 0; $pass < 6; $pass++) {
                $progress = false;
                foreach ($tables as $t) {
                    $morphUsers = in_array('model_id', $columns[$t], true) && in_array('model_type', $columns[$t], true);
                    if (isset($done[$t]) || (empty($links[$t]) && ! $morphUsers)) {
                        continue;
                    }
                    $usable = array_filter($links[$t] ?? [], fn ($parent) => ! empty($this->ids[$parent]));
                    if (! $usable && ! ($morphUsers && ! empty($this->ids['users']))) {
                        continue;
                    }
                    // Wait until every parent this table points at has been visited, so one pass sees all ids.
                    $pending = array_filter($links[$t] ?? [], fn ($parent) => ! isset($done[$parent]) && in_array($parent, $tables, true));
                    if ($pending && $pass < 5) {
                        continue;
                    }
                    $this->exportLinked($gz, $t, $usable, $columns[$t], $parents);
                    $done[$t] = true;
                    $progress = true;
                }
                if (! $progress && $pass >= 1) {
                    break;
                }
            }
        } finally {
            gzclose($gz);
        }

        $counts = array_filter($this->counts);
        ksort($counts);

        return ['path' => $file, 'size' => (int) filesize($abs), 'counts' => $counts, 'rows' => array_sum($counts)];
    }

    /** A summary of what the company holds, without writing a backup (for the review screen). */
    public static function quickCounts(int $companyId): array
    {
        $count = fn (string $table, string $col = 'admin_id') => Schema::hasTable($table) && Schema::hasColumn($table, $col)
            ? (int) DB::table($table)->where($col, $companyId)->count() : 0;

        return [
            'Users (employees)' => Schema::hasColumn('users', 'admin_id') ? (int) DB::table('users')->where('admin_id', $companyId)->count() : 0,
            'Pipelines' => $count('pipelines'),
            'Leads' => $count('leads'),
            'Contacts' => $count('contacts'),
            'WhatsApp Lite numbers' => $count('walite_accounts'),
            'WhatsApp groups' => $count('walite_groups'),
            'Products' => $count('products'),
            'Website integrations' => $count('website_integrations'),
        ];
    }

    private function tables(): array
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $names = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"))->pluck('name');
        } else {
            $names = collect(DB::select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0]);
        }

        return $names->reject(fn ($t) => in_array($t, self::SKIP, true))->sort()->values()->all();
    }

    /** table => [column => parent table] for every column that points at another table's id. */
    private function links(array $tables, array $columns): array
    {
        $exists = array_flip($tables);
        $fks = $this->foreignKeys();
        $links = [];
        foreach ($tables as $t) {
            foreach ($columns[$t] as $col) {
                if (in_array($col, self::NEVER_FOLLOW, true)) {
                    continue;
                }
                $parent = $fks[$t][$col] ?? $this->guessParent($t, $col);
                if ($parent && $parent !== $t && isset($exists[$parent])) {
                    $links[$t][$col] = $parent;
                }
            }
        }

        return $links;
    }

    private function guessParent(string $table, string $col): ?string
    {
        if (isset(self::COLUMN_PARENTS[$col])) {
            return self::COLUMN_PARENTS[$col];
        }
        if (! str_ends_with($col, '_id')) {
            return null;
        }
        $base = substr($col, 0, -3);
        // WhatsApp Lite / groups tables say "chat_id", "account_id", "group_id" for their own tables.
        if (str_starts_with($table, 'walite_') && in_array($base, ['chat', 'account', 'group', 'bot', 'broadcast', 'template', 'run'], true)) {
            return 'walite_'.Str::plural($base);
        }

        return Str::plural($base);
    }

    /** Real foreign keys (MySQL / MariaDB): table => [column => referenced table]. */
    private function foreignKeys(): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return [];
        }
        $out = [];
        $rows = DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME r FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        foreach ($rows as $r) {
            $out[$r->t][$r->c] = $r->r;
        }

        return $out;
    }

    private function exportLinked($gz, string $table, array $usable, array $columns, array $parents): void
    {
        $seen = [];
        foreach ($usable as $col => $parent) {
            foreach (array_chunk(array_keys($this->ids[$parent]), 1000) as $chunk) {
                $this->export($gz, $table, DB::table($table)->whereIn($col, $chunk), $parents, $seen);
            }
        }
        // Spatie: model_has_roles / model_has_permissions point at users by model_id.
        if (in_array('model_id', $columns, true) && in_array('model_type', $columns, true) && ! empty($this->ids['users'])) {
            foreach (array_chunk(array_keys($this->ids['users']), 1000) as $chunk) {
                $this->export($gz, $table, DB::table($table)->where('model_type', User::class)->whereIn('model_id', $chunk), $parents, $seen);
            }
        }
    }

    /** Write every row of $query. $seen de-duplicates rows reached through more than one column. */
    private function export($gz, string $table, $query, array $parents, ?array &$seen = null): void
    {
        $keepIds = in_array($table, $parents, true);
        $hasId = Schema::hasColumn($table, 'id');
        $write = function ($rows) use ($gz, $table, $keepIds, $hasId, &$seen) {
            foreach ($rows as $row) {
                $row = (array) $row;
                if ($hasId && isset($row['id'])) {
                    if ($seen !== null && isset($seen[$row['id']])) {
                        continue;
                    }
                    if ($seen !== null) {
                        $seen[$row['id']] = true;
                    }
                    if ($keepIds) {
                        $this->ids[$table][$row['id']] = true;
                    }
                }
                gzwrite($gz, json_encode(['t' => $table, 'r' => $row], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                $this->counts[$table] = ($this->counts[$table] ?? 0) + 1;
            }
        };

        if ($hasId) {
            $query->orderBy('id')->chunk(1000, $write);
        } else {
            $write($query->get());
        }
    }
}
