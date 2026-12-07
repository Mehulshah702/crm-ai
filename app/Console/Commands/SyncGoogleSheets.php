<?php

namespace App\Console\Commands;

use App\Jobs\RunDatasourceStageAutomation;
use App\Services\GoogleSheetSyncService;
use Illuminate\Console\Command;
use App\Models\DataSourceStage;
use App\Models\Contact;
use Google\Client;
use Google\Service\Sheets;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncGoogleSheets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:google-sheets
        {--seconds=50 : Stop starting new work after this many seconds; the rest is the next run\'s}
        {--every=0 : Check each stage\'s sheet again every this many seconds until --seconds is up; 0 checks each once}';

    /**
     * Each stage reads with its own service account, whose Google project
     * allows 60 reads a minute per account; kept to 50 with a margin. A check
     * is two reads (header row, then new rows), so with --every a stage is
     * checked less often when its service account serves several stages.
     */
    private const READS_PER_MINUTE_PER_ACCOUNT = 50;

    private const READS_PER_CHECK = 2;

    /** With --every, the longest one stage's import runs before the others get their check. */
    private const SECONDS_PER_TURN = 10;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch new entries from connected Google Sheets and import as contacts';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting Google Sheets sync...');

        $deadline  = microtime(true) + (int) $this->option('seconds');
        $every     = max(0, (int) $this->option('every'));
        $nextCheck = [];   // stage id => when it is due again
        $failed    = [];   // stage id => true; retried by the next run, not every few seconds

        do {
            // Reloaded every pass, so a stage connected or disconnected mid-run
            // is picked up or dropped within a second. Least recently touched
            // first (a synced row bumps updated_at), so the stages a run did
            // not get to are the first ones the next run picks up.
            $stages = DataSourceStage::where('connection_type', 'google_sheet')
                ->whereNotNull('google_spreadsheet_id')
                ->whereNotNull('google_sheet_name')
                ->whereNotNull('google_service_account_json')
                ->when($failed, fn ($q) => $q->whereNotIn('id', array_keys($failed)))
                ->orderBy('updated_at')
                ->get();

            if ($stages->isEmpty() && $every === 0) {
                $this->info('No Google Sheet connections found.');
                return;
            }

            $account    = fn (DataSourceStage $s) => json_decode($s->google_service_account_json, true)['client_email'] ?? "stage-{$s->id}";
            $perAccount = $stages->countBy($account);

            foreach ($stages as $stage) {
                if (($nextCheck[$stage->id] ?? 0) > microtime(true)) {
                    continue;
                }

                if (microtime(true) >= $deadline) {
                    $this->info('Out of time; the remaining stages go first next run.');
                    break 2;
                }

                $nextCheck[$stage->id] = microtime(true) + max(
                    $every,
                    60 * self::READS_PER_CHECK * $perAccount[$account($stage)] / self::READS_PER_MINUTE_PER_ACCOUNT
                );

                // One process per stage at a time, so runs that overlap work on
                // different stages instead of importing the same rows twice. The
                // lock outlives any run (50 seconds plus a slow Google read) and
                // only matters if a process dies holding it.
                $lock = Cache::lock('google-sheet-datasource-sync:'.$stage->id, 600);
                if (! $lock->get()) {
                    $this->info("Stage {$stage->name}: another run is syncing it, skipped.");
                    continue;
                }

                try {
                    // Bulk gate: each stage turn is one bulk batch, origin sheet_sync.
                    \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::SHEET_SYNC,
                        fn () => $this->syncStage($stage->refresh(), $every ? min($deadline, microtime(true) + self::SECONDS_PER_TURN) : $deadline));
                } catch (\Throwable $e) {
                    $this->error("Failed to sync stage {$stage->name}: " . $e->getMessage());
                    Log::error("Google Sheet Sync Error (Stage ID: {$stage->id}): " . $e->getMessage());
                    $failed[$stage->id] = true;
                } finally {
                    $lock->release();
                }
            }

            if ($every > 0) {
                sleep(1);
            }
        } while ($every > 0 && microtime(true) < $deadline);

        $this->info('Sync completed.');
    }

    private function syncStage(DataSourceStage $stage, float $deadline)
    {
        $this->info("Processing stage: {$stage->name}");

        $client = new Client();
        $client->setHttpClient(GoogleSheetSyncService::httpClient($client));
        $client->setAuthConfig(json_decode($stage->google_service_account_json, true));
        $client->addScope(Sheets::SPREADSHEETS_READONLY);

        $service = new Sheets($client);
        $spreadsheetId = $stage->google_spreadsheet_id;
        $sheetName = $stage->google_sheet_name;

        // Fetch header row first (row 1) to resolve column positions. A failure
        // here is thrown, so handle() logs it and leaves the stage until the
        // next run instead of retrying it every few seconds.
        $headerResponse = $service->spreadsheets_values->get($spreadsheetId, "{$sheetName}!A1:AZ1");
        $headerRow = $headerResponse->getValues()[0] ?? [];
        $headerRow = array_map('strtolower', array_map('trim', $headerRow));
        $headerIndex = array_flip($headerRow);

        $columnMapping = $stage->google_column_mapping;
        if (empty($columnMapping)) {
            // Default mapping fallback
            $columnMapping = [
                'name'    => 'full_name',
                'email'   => 'email',
                'phone'   => 'phone',
            ];
        }

        $fieldToIndex = [];
        foreach ($columnMapping as $contactField => $sheetHeader) {
            $normalizedHeader = strtolower(trim($sheetHeader));
            if (isset($headerIndex[$normalizedHeader])) {
                $fieldToIndex[$contactField] = $headerIndex[$normalizedHeader];
            }
        }

        // Fields to map directly (excluding city, state, country as requested)
        $directFields = [
            'pan_no', 'adhaar_no', 'address', 'taluka', 'district', 'zip_code', 'destination'
        ];

        $startRow = max((int)$stage->last_processed_row + 1, 2);
        $response = $service->spreadsheets_values->get($spreadsheetId, "{$sheetName}!A{$startRow}:AZ");
        $rows = $response->getValues();

        if (empty($rows)) {
            $this->info("No new rows found for {$stage->name}.");
            return;
        }

        $adminId = $stage->pipeline->admin_id ?? \App\Models\User::role('Admin')->first()?->id;
        $importedCount = 0;
        $refreshedCount = 0;
        $loggedCount = 0;

        foreach ($rows as $index => $row) {
            // Progress is saved row by row, so stopping here loses nothing.
            if (microtime(true) >= $deadline) {
                $this->info("Out of time; {$stage->name} continues next run.");
                break;
            }

            $row = array_map(fn($val) => is_string($val) ? trim($val) : $val, $row);
            if (empty(array_filter($row))) {
                $stage->update(['last_processed_row' => $startRow + $index]);
                continue;
            }

            $name  = isset($fieldToIndex['name'])  ? ($row[$fieldToIndex['name']]  ?? 'Unknown') : 'Unknown';
            $email = isset($fieldToIndex['email'])  ? ($row[$fieldToIndex['email']] ?? null)      : null;
            $phone = isset($fieldToIndex['phone'])  ? ($row[$fieldToIndex['phone']] ?? null)      : null;

            // Collect direct fields data
            $mappedData = [];
            foreach ($directFields as $field) {
                if (isset($fieldToIndex[$field]) && isset($row[$fieldToIndex[$field]])) {
                    $val = $row[$fieldToIndex[$field]];
                    if ($val !== '') $mappedData[$field] = $val;
                }
            }
            if (isset($fieldToIndex['email']) && isset($row[$fieldToIndex['email']])) {
                $val = $row[$fieldToIndex['email']];
                if ($val !== '') $email = $val;
            }
            if (isset($fieldToIndex['phone']) && isset($row[$fieldToIndex['phone']])) {
                $val = $row[$fieldToIndex['phone']];
                if ($val !== '') $phone = $val;
            }

            // If name is unknown and no contact info (email/phone) AND no other mapped data, skip
            if ($name === 'Unknown' && empty($email) && empty($phone) && empty($mappedData)) {
                $stage->update(['last_processed_row' => $startRow + $index]);
                continue;
            }

            // Basic email-in-name check
            if (filter_var($name, FILTER_VALIDATE_EMAIL) && empty($email)) {
                $email = $name;
                $name = explode('@', $name)[0];
            }

            // Already waiting in this Data Source (same mobile number / email,
            // not a lead yet), in this stage or another one? That card moves
            // here, to the top, instead of a second "… duplicate" contact.
            if ($adminId && ($waiting = \App\Services\DataSourceIntake::findWaitingInStage($stage, (int) $adminId, $email, $phone))) {
                $fromStageId = (int) $waiting->datasource_stage_id;
                DB::transaction(function () use ($waiting, $mappedData, $email, $phone, $stage, $startRow, $index) {
                    \App\Services\DataSourceIntake::refresh($waiting, $mappedData, $email, $phone, null, $stage);
                    $stage->update(['last_processed_row' => $startRow + $index]);
                });
                if ($fromStageId !== (int) $stage->id) {
                    try {
                        \App\Services\DataSourceLeads::sendToConnectedStage($waiting->fresh(), $stage, 'Google Sheet');
                    } catch (\Throwable $e) {
                        Log::error('Google Sheet sync: could not send contact ' . $waiting->id . ' to its connected pipeline stage: ' . $e->getMessage());
                    }
                }
                $refreshedCount++;
                continue;
            }

            // Already a lead in a sales pipeline? The row goes on that lead's
            // timeline instead of a "… duplicate" Data Source card.
            if ($adminId && ($existingLead = \App\Services\DataSourceIntake::findPipelineLead((int) $adminId, $email, $phone))) {
                DB::transaction(function () use ($existingLead, $stage, $name, $email, $phone, $mappedData, $startRow, $index) {
                    \App\Services\DataSourceIntake::logOnLead($existingLead, $stage, 'Google Sheet', $name, $email, $phone, $mappedData);
                    $stage->update(['last_processed_row' => $startRow + $index]);
                });
                $loggedCount++;
                continue;
            }

            // Duplicate Detection
            $isDuplicate = false;
            if ($email) {
                $exists = \App\Models\ContactCompanyEmail::where('email', $email)
                    ->whereNotNull('contact_id')
                    ->whereNull('company_id')
                    ->whereHas('contact', function($q) use ($adminId) {
                        $q->where('admin_id', $adminId);
                    })->exists();
                if ($exists) $isDuplicate = true;
            }
            if (!$isDuplicate && $phone) {
                $exists = \App\Models\ContactCompanyPhone::where('phone', $phone)
                    ->whereNotNull('contact_id')
                    ->whereNull('company_id')
                    ->whereHas('contact', function($q) use ($adminId) {
                        $q->where('admin_id', $adminId);
                    })->exists();
                if ($exists) $isDuplicate = true;
            }

            if ($isDuplicate) {
                $name .= ' duplicate';
            }

            $data = array_merge([
                'datasource_stage_id' => $stage->id,
                'admin_id'            => $adminId,
                'created_by'          => $adminId,
                'name'                => $name,
                'source_id'           => $stage->source_id,
            ], $mappedData);

            // The contact and the row counter commit together, so a process
            // killed between the two cannot import the row a second time.
            $contact = DB::transaction(function () use ($data, $email, $phone, $stage, $startRow, $index) {
                $contact = Contact::create($data);

                // Handle email and phone relations if they are separate tables
                if ($email) {
                    $contact->emails()->create(['email' => $email, 'type' => 'Other']);
                }
                if ($phone) {
                    $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
                }

                $stage->update(['last_processed_row' => $startRow + $index]);

                // The stage's rules (WhatsApp / email / SMS) run from the
                // queue, so the sync is not held up sending them row by row.
                RunDatasourceStageAutomation::dispatch($contact->id, $stage->id)->afterCommit();

                return $contact;
            });

            // Stage connected to a pipeline stage: the contact becomes a lead there.
            try {
                \App\Services\DataSourceLeads::sendToConnectedStage($contact->fresh(), $stage, 'Google Sheet');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Google Sheet sync: could not send contact {$contact->id} to its connected pipeline stage: " . $e->getMessage());
            }

            $importedCount++;
        }

        $this->info("Imported {$importedCount} new contacts for {$stage->name}; moved {$refreshedCount} already waiting there to the top; added {$loggedCount} to existing leads' timelines.");
    }
}
