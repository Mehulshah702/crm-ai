<?php

namespace App\Console\Commands;

use App\Models\GoogleSheetImport;
use App\Services\GoogleSheetSyncService;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncGoogleDriveSheets extends Command
{
    protected $signature = 'sync:google-drive-sheets
        {--seconds=50 : Stop starting new work after this many seconds; the rest is the next run\'s}
        {--every=0 : Check each sheet again every this many seconds until --seconds is up; 0 checks each once}';

    protected $description = 'Import new rows from every connected Google Sheet (Contacts → Connect Google Drive) into contacts';

    /**
     * Google's Sheets read quota, with a margin: 60 reads a minute per Google
     * account and 300 a minute for the whole app (the defaults; raise these
     * if the Cloud project's quota is raised). A check is one read, so with
     * --every a sheet is checked less often when its Google account, or the
     * app as a whole, has many sheets.
     */
    private const READS_PER_MINUTE_PER_ACCOUNT = 50;

    private const READS_PER_MINUTE_TOTAL = 250;

    /** With --every, the longest one sheet's import runs before the others get their check. */
    private const SECONDS_PER_TURN = 10;

    public function handle(GoogleSheetSyncService $sync): int
    {
        $deadline  = microtime(true) + (int) $this->option('seconds');
        $every     = max(0, (int) $this->option('every'));
        $nextCheck = [];   // import id => when it is due again
        $failed    = [];   // import id => true; retried by the next run, not every few seconds

        do {
            // Reloaded every pass, so a sheet connected, paused or removed
            // mid-run is picked up or dropped within a second. Least recently
            // synced first, so the sheets a run did not get to are the first
            // ones the next run picks up.
            $imports = GoogleSheetImport::where('status', 'active')
                ->whereHas('connection', fn ($q) => $q->where('status', 'connected'))
                ->when($failed, fn ($q) => $q->whereNotIn('id', array_keys($failed)))
                ->with('connection')
                ->orderBy('last_synced_at')
                ->get();

            if ($imports->isEmpty() && $every === 0) {
                $this->info('No active Google Sheet imports.');

                return self::SUCCESS;
            }

            $perAccount = $imports->countBy(fn (GoogleSheetImport $i) => $i->connection->google_email);

            foreach ($imports as $import) {
                if (($nextCheck[$import->id] ?? 0) > microtime(true)) {
                    continue;
                }

                $seconds = (int) floor($deadline - microtime(true));
                if ($seconds <= 0) {
                    $this->info('Out of time; the remaining sheets go first next run.');
                    break 2;
                }

                $nextCheck[$import->id] = microtime(true) + max(
                    $every,
                    60 * $perAccount[$import->connection->google_email] / self::READS_PER_MINUTE_PER_ACCOUNT,
                    60 * $imports->count() / self::READS_PER_MINUTE_TOTAL
                );

                try {
                    $result = $sync->syncOne($import, $every ? min($seconds, self::SECONDS_PER_TURN) : $seconds);
                } catch (Throwable $e) {
                    $this->handleFailure($import, $e);
                    $failed[$import->id] = true;

                    continue;
                }

                if ($result === null) {
                    $this->info("{$import->spreadsheet_name} ({$import->sheet_tab}): another run is syncing it, skipped.");

                    continue;
                }

                // A big batch carries on at the next pass instead of waiting its turn.
                if ($result['remaining'] > 0) {
                    $nextCheck[$import->id] = 0;
                }

                if ($every === 0 || $result['total'] > 0) {
                    $this->info("{$import->spreadsheet_name} ({$import->sheet_tab}): imported {$result['imported']}, updated {$result['updated']}, skipped {$result['skipped']}, {$result['remaining']} row(s) left for the next run.");
                }
            }

            if ($every > 0) {
                sleep(1);
            }
        } while ($every > 0 && microtime(true) < $deadline);

        return self::SUCCESS;
    }

    private function handleFailure(GoogleSheetImport $import, Throwable $e): void
    {
        Log::error("Google Sheet sync failed (import #{$import->id}, spreadsheet {$import->spreadsheet_id}): {$e->getMessage()}");

        $revoked = str_contains($e->getMessage(), 'invalid_grant') || str_contains($e->getMessage(), 'reconnect Google Drive');

        if ($revoked) {
            $import->connection->update(['status' => 'needs_reauth']);
        }

        $this->error("Failed to sync {$import->spreadsheet_name}: {$e->getMessage()}");

        $type = $revoked ? 'google_sheet_needs_reauth' : 'google_sheet_sync_failed';

        // A failing sheet is retried every minute; without this each attempt
        // would add another notification. At most one per sheet per hour.
        if (! Cache::add("google-sheet-sync-notified:{$import->id}:{$type}", true, now()->addHour())) {
            return;
        }

        NotificationService::raise([
            'admin_id' => $import->admin_id,
            'channel' => 'google_sheets',
            'type' => $type,
            'title' => $revoked
                ? 'Google Drive access expired — reconnect to keep importing "'.$import->spreadsheet_name.'"'
                : 'Google Sheet sync failed for "'.$import->spreadsheet_name.'"',
            'body' => $revoked
                ? 'Open Contacts → Google Sheets Import to reconnect your Google account.'
                : $e->getMessage(),
            'meta' => ['google_sheet_import_id' => $import->id],
        ]);
    }
}
