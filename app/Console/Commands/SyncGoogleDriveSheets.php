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
    protected $signature = 'sync:google-drive-sheets {--seconds=50 : Stop starting new work after this many seconds; the rest is the next run\'s}';

    protected $description = 'Import new rows from every connected Google Sheet (Contacts → Connect Google Drive) into contacts';

    public function handle(GoogleSheetSyncService $sync): int
    {
        $deadline = microtime(true) + (int) $this->option('seconds');

        // Least recently synced first, so the sheets a run did not get to are
        // the first ones the next run picks up.
        $imports = GoogleSheetImport::where('status', 'active')
            ->whereHas('connection', fn ($q) => $q->where('status', 'connected'))
            ->with('connection')
            ->orderBy('last_synced_at')
            ->get();

        if ($imports->isEmpty()) {
            $this->info('No active Google Sheet imports.');

            return self::SUCCESS;
        }

        foreach ($imports as $import) {
            $seconds = (int) floor($deadline - microtime(true));
            if ($seconds <= 0) {
                $this->info('Out of time; the remaining sheets go first next run.');
                break;
            }

            try {
                $result = $sync->syncOne($import, $seconds);
            } catch (Throwable $e) {
                $this->handleFailure($import, $e);

                continue;
            }

            if ($result === null) {
                $this->info("{$import->spreadsheet_name} ({$import->sheet_tab}): another run is syncing it, skipped.");

                continue;
            }

            $this->info("{$import->spreadsheet_name} ({$import->sheet_tab}): imported {$result['imported']}, updated {$result['updated']}, skipped {$result['skipped']}, {$result['remaining']} row(s) left for the next run.");
        }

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
