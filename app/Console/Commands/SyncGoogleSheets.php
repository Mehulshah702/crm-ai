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
    protected $signature = 'sync:google-sheets {--seconds=50 : Stop starting new work after this many seconds; the rest is the next run\'s}';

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

        $deadline = microtime(true) + (int) $this->option('seconds');

        // Least recently touched first (a synced row bumps updated_at), so the
        // stages a run did not get to are the first ones the next run picks up.
        $stages = DataSourceStage::where('connection_type', 'google_sheet')
            ->whereNotNull('google_spreadsheet_id')
            ->whereNotNull('google_sheet_name')
            ->whereNotNull('google_service_account_json')
            ->orderBy('updated_at')
            ->get();

        if ($stages->isEmpty()) {
            $this->info('No Google Sheet connections found.');
            return;
        }

        foreach ($stages as $stage) {
            if (microtime(true) >= $deadline) {
                $this->info('Out of time; the remaining stages go first next run.');
                break;
            }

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
                $this->syncStage($stage->refresh(), $deadline);
            } catch (\Throwable $e) {
                $this->error("Failed to sync stage {$stage->name}: " . $e->getMessage());
                Log::error("Google Sheet Sync Error (Stage ID: {$stage->id}): " . $e->getMessage());
            } finally {
                $lock->release();
            }
        }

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

        // Fetch header row first (row 1) to resolve column positions
        try {
            $headerResponse = $service->spreadsheets_values->get($spreadsheetId, "{$sheetName}!A1:AZ1");
            $headerRow = $headerResponse->getValues()[0] ?? [];
            $headerRow = array_map('strtolower', array_map('trim', $headerRow));
            $headerIndex = array_flip($headerRow);
        } catch (\Exception $e) {
            $this->error("Could not read headers for {$stage->name}: " . $e->getMessage());
            return;
        }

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
            DB::transaction(function () use ($data, $email, $phone, $stage, $startRow, $index) {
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
            });

            $importedCount++;
        }

        $this->info("Imported {$importedCount} new contacts for {$stage->name}.");
    }
}
