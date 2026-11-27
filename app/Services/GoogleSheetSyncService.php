<?php

namespace App\Services;

use App\Models\GoogleDriveConnection;
use App\Models\GoogleSheetImport;
use App\Models\User;
use Google\Client;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reads a tenant's connected Google Sheets through their own OAuth grant
 * (the narrow drive.file scope, limited to the specific sheets they picked
 * via the Google Picker) and feeds the rows through ContactImportService —
 * the same engine the manual CSV/XLSX import uses — so a synced sheet
 * behaves exactly like a recurring file import.
 */
class GoogleSheetSyncService
{
    /**
     * Rows per import block. Each block is its own transaction and import
     * batch, so leads appear as each block commits and a process killed
     * part-way loses one block, not the whole sync. A sync used to import
     * everything new in one transaction that could run for hours.
     */
    private const ROWS_PER_BLOCK = 100;

    /**
     * How long a sheet stays locked if the process syncing it dies without
     * releasing it. Comfortably longer than one sync can run: the scheduler
     * gives it 50 seconds, plus one block and a slow Google read.
     */
    private const LOCK_SECONDS = 600;

    public function __construct(private ContactImportService $importer) {}

    /**
     * A Google API client authorised for this connection, refreshing and
     * persisting a new access token first if the stored one has expired.
     *
     * @throws RuntimeException when the refresh token is missing or Google
     *                           rejects it (revoked access) — callers should
     *                           mark the connection needs_reauth on this.
     */
    public function client(GoogleDriveConnection $connection): Client
    {
        $client = new Client();
        $client->setHttpClient(self::httpClient($client));
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setAccessToken(['access_token' => $connection->access_token]);

        $expired = $connection->token_expires_at === null || $connection->token_expires_at->isPast();

        if ($expired) {
            if (! $connection->refresh_token) {
                throw new RuntimeException('invalid_grant: no refresh token stored, reconnect Google Drive.');
            }

            $token = $client->fetchAccessTokenWithRefreshToken($connection->refresh_token);

            if (isset($token['error'])) {
                throw new RuntimeException($token['error'].': '.($token['error_description'] ?? 'reconnect Google Drive.'));
            }

            $connection->update([
                'access_token' => $token['access_token'],
                'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            ]);
        }

        return $client;
    }

    /**
     * The Google client's own default HTTP client, plus timeouts: it has none,
     * so a stalled Google call would hold its sync, and the sheet's lock,
     * indefinitely. Also used by the Data Source sheet sync.
     */
    public static function httpClient(Client $client): GuzzleClient
    {
        return new GuzzleClient([
            'base_uri' => $client->getConfig('base_path'),
            'http_errors' => false,
            'connect_timeout' => 10,
            'timeout' => 60,
        ]);
    }

    /**
     * The tab (sheet) titles inside a spreadsheet, in their on-screen order.
     *
     * @return array<int, string>
     */
    public function listTabs(GoogleDriveConnection $connection, string $spreadsheetId): array
    {
        $service = new Sheets($this->client($connection));
        $spreadsheet = $this->withRetry(fn () => $service->spreadsheets->get($spreadsheetId, ['fields' => 'sheets.properties.title']));

        return array_map(
            fn ($sheet) => $sheet->getProperties()->getTitle(),
            $spreadsheet->getSheets()
        );
    }

    /**
     * Google's Sheets API occasionally answers a good request with a transient
     * 503/500 "backendError" — retrying almost always succeeds a moment later,
     * so retry a couple of times with a short backoff before giving up. A 429
     * (one Google account reading many sheets inside the same minute) gets a
     * longer wait.
     */
    private function withRetry(callable $call, int $attempts = 3)
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $call();
            } catch (GoogleServiceException $e) {
                if ($attempt >= $attempts || ! in_array($e->getCode(), [429, 500, 503], true)) {
                    throw $e;
                }

                usleep(($e->getCode() === 429 ? 2_000_000 : 300_000) * $attempt);
            }
        }
    }

    /**
     * The mapping step's shape (headers/sample rows/suggestions) for one tab
     * — same return shape as ContactImportService::preview(), so the
     * front-end mapping table renders either source identically.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>, suggestions: array<int, string>, fields: array<string, array<int, array{key: string, label: string, required?: bool}>>}
     */
    public function previewSheet(GoogleDriveConnection $connection, string $spreadsheetId, string $tab): array
    {
        $service = new Sheets($this->client($connection));
        $response = $this->withRetry(fn () => $service->spreadsheets_values->get($spreadsheetId, $this->range($tab, 1, 6)));
        $values = $response->getValues() ?? [];

        if ($values === []) {
            throw new RuntimeException('That sheet has no rows yet.');
        }

        $header = array_shift($values);

        return $this->importer->previewFromRows($header, $values) + [
            'fields' => $this->importer->targetFieldGroups(),
        ];
    }

    /**
     * Fetch whatever rows are new since the last sync and import them through
     * ContactImportService, ROWS_PER_BLOCK at a time. Each block creates a
     * ContactImportBatch exactly like a manual import, so it shows up in the
     * Contacts page's "Last import" card and can be reverted the same way.
     *
     * Blocks keep coming until the sheet is done or $seconds have passed (the
     * first block always runs); `remaining` is the rows left for the next run.
     *
     * Only one process syncs a given sheet at a time. Returns null, having
     * done nothing, when another one already is: two syncs reading the same
     * last_synced_row would import the same rows twice.
     *
     * @return array{imported: int, updated: int, skipped: int, total: int, remaining: int}|null
     */
    public function syncOne(GoogleSheetImport $import, int $seconds = 20): ?array
    {
        $lock = Cache::lock('google-sheet-import-sync:'.$import->id, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return null;
        }

        try {
            // Re-read under the lock: the run that held it may have moved
            // last_synced_row on since this model was loaded.
            // Bulk gate: one sync run is one bulk batch, origin sheet_sync.
            return \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::SHEET_SYNC, fn () => $this->syncLocked($import->refresh(), $seconds));
        } finally {
            $lock->release();
        }
    }

    /** @return array{imported: int, updated: int, skipped: int, total: int, remaining: int} */
    private function syncLocked(GoogleSheetImport $import, int $seconds): array
    {
        $startedAt = microtime(true);
        $service = new Sheets($this->client($import->connection));

        // Everything after the last synced row is read in one API call, then
        // imported a block at a time. Reading to the end means a stretch of
        // blank rows mid-sheet is stepped over instead of stalling the sync.
        $range = $this->range($import->sheet_tab, $import->last_synced_row + 1, null);
        $response = $this->withRetry(fn () => $service->spreadsheets_values->get($import->spreadsheet_id, $range));
        $pending = $response->getValues() ?? [];

        $summary = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'total' => 0, 'remaining' => count($pending)];

        if ($pending === []) {
            $import->update(['last_synced_at' => now()]);

            return $summary;
        }

        $user = User::find($import->created_by);
        if (! $user) {
            throw new RuntimeException('The user who connected this sheet no longer exists.');
        }

        $label = 'Google Sheet: '.$import->spreadsheet_name.' ('.$import->sheet_tab.') — auto sync';

        foreach (array_chunk($pending, self::ROWS_PER_BLOCK) as $i => $rows) {
            if ($i > 0 && microtime(true) - $startedAt >= $seconds) {
                break;
            }

            // The block and the row counter commit together. Saved apart, a
            // process killed between the two would import the block again.
            $result = DB::transaction(function () use ($import, $rows, $label, $user) {
                $result = $this->importer->importRows(
                    $rows,
                    $label,
                    $user,
                    $import->column_mapping,
                    $import->on_duplicate,
                    $import->tags ?? [],
                    $import->create_lead ? $import->lead_pipeline_id : null,
                    $import->create_lead ? $import->lead_stage_id : null
                );

                $import->update(['last_synced_row' => $import->last_synced_row + count($rows)]);

                return $result;
            });

            foreach (['imported', 'updated', 'skipped', 'total'] as $key) {
                $summary[$key] += $result[$key];
            }
            $summary['remaining'] -= count($rows);
        }

        $import->update([
            'last_synced_at' => now(),
            'last_sync_result' => $summary,
        ]);

        return $summary;
    }

    /** A single-quoted A1 range for a tab, so a title containing a space or an apostrophe still resolves. */
    private function range(string $tab, int $fromRow, ?int $toRow): string
    {
        $quoted = "'".str_replace("'", "''", $tab)."'";

        return $toRow === null
            ? "{$quoted}!A{$fromRow}:AZ"
            : "{$quoted}!A{$fromRow}:AZ{$toRow}";
    }
}
