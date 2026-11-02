<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactImportBatch;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Services\ContactImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Bulk-create contacts from an uploaded sheet — any column layout, matched by
 * hand in the mapping step rather than by guessing header names — and undo
 * the last import in one click.
 *
 * The Data Source page uses the same dialog: it posts a datasource_stage_id,
 * the new contacts land in that stage, and the user is sent back there.
 */
class ContactImportController extends Controller
{
    /** Where an uploaded file waits between the mapping preview and the confirmed import. */
    private const TEMP_DIR = 'contact-imports';

    /** A preview that is never confirmed leaves its file behind; anything older than this is stale. */
    private const TEMP_TTL_MINUTES = 60;

    public function __construct(private ContactImportService $importer) {}

    /**
     * The blank sheet users fill in. CSV with a UTF-8 BOM so Excel opens it
     * directly — the same convention the contact export already uses.
     */
    public function sample(): StreamedResponse
    {
        if (! auth()->user()->can('contact.create')) {
            abort(403);
        }

        // Every column the importer understands — the contact export's set, plus
        // the note, the repeat Phone/Email slots and the company block. Only Full
        // Name and Phone have to be filled in; leave the rest empty or delete the
        // columns entirely.
        $rows = [
            [
                'Full Name', 'Phone', 'Phone Type', 'Phone 2', 'Phone 2 Type',
                'Email', 'Email Type', 'Email 2', 'Email 2 Type',
                'Contact Type', 'Source', 'City', 'Taluka', 'District', 'State', 'Country', 'Zip Code',
                'Transport', 'Destination', 'Branding', 'PAN No', 'Aadhaar No', 'Address', 'Note',
                'Company Name', 'Position', 'Company Phone', 'Company Email', 'Company Address',
                'Company City', 'Company State', 'Company Country', 'Company Zip Code',
                'Company GST No', 'Company Website',
            ],
            [
                'Ashish Sahni', 'p:+919184465772', 'Personal', '9924473394', 'Work',
                'smartashish07772@example.com', 'Personal', 'accounts@example.com', 'Work',
                'FACEBOOK', 'ADVERTISEMENT', 'Vadodara', 'Padra', 'Vadodara', 'Gujarat', 'India', '390019',
                'VRL Logistics', 'Vadodara Branch', 'Retail', 'ABCPS1234H', '5608 4893 7521',
                '303, Taaj Complex, Ajwa Main Road', 'Met at the Vadodara expo, wants the 5 kg pack.',
                'Sahni Foods LLP', 'Proprietor', '02652345678', 'sales@sahnifoods.example', 'Plot 12, GIDC Estate',
                'Vadodara', 'Gujarat', 'India', '390019',
                '24ABCPS1234H1Z5', 'https://sahnifoods.example',
            ],
            [
                'Ravi Agrawal', '+919425014563', '', '', '',
                'ravi.agrawalbpl@example.com', '', '', '',
                'INDIAMART', 'ADVERTISEMENT', 'Bhopal', '', 'Bhopal', 'Madhya Pradesh', 'India', '462001',
                'Delhivery courier', 'Bhopal', 'Retail, Wholesale', '', '',
                '12 MP Nagar, Bhopal', '',
                '', '', '', '', '',
                '', '', '', '',
                '', '',
            ],
            [
                'M S Enterprises', '9925030650', '', '', '',
                '', '', '', '',
                '', 'WEBSITE', '', '', '', '', 'India', '',
                '', '', '', '', '',
                '', '',
                '', '', '', '', '',
                '', '', '', '',
                '', '',
            ],
        ];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'contacts_import_sample.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Step 1: read the sheet's header and a few sample rows, so the mapping
     * step can offer them without the user having to open the file
     * themselves. The file is stashed under a token; step 2 (store()) reads
     * it back by that token instead of asking the browser to upload it twice.
     */
    public function preview(Request $request)
    {
        if (! auth()->user()->can('contact.create')) {
            abort(403);
        }

        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ], [
            'file.mimes' => 'Upload a .csv or .xlsx file.',
            'file.max' => 'The file may not be larger than 10 MB.',
        ]);

        $this->cleanupStaleTempFiles();

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension());
        $token = (string) Str::uuid();
        $storedPath = $file->storeAs(self::TEMP_DIR, $token.'.'.$extension, 'local');

        try {
            $preview = $this->importer->preview(Storage::disk('local')->path($storedPath), $extension);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($storedPath);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'token' => $token,
            'extension' => $extension,
            'file_name' => $file->getClientOriginalName(),
            'headers' => $preview['headers'],
            'rows' => $preview['rows'],
            'suggestions' => $preview['suggestions'],
            'fields' => $this->importer->targetFieldGroups(),
        ]);
    }

    public function store(Request $request)
    {
        if (! auth()->user()->can('contact.create')) {
            abort(403);
        }

        $request->validate([
            'token' => ['required', 'uuid'],
            'extension' => ['required', 'in:csv,txt,xlsx'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'mapping' => ['required', 'string'],
            'on_duplicate' => ['nullable', 'in:skip,update,create'],
            'tags' => ['nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:255'],
            'create_lead' => ['nullable', 'boolean'],
            'lead_pipeline_id' => ['required_if:create_lead,1', 'nullable', 'exists:pipelines,id'],
            'lead_stage_id' => ['required_if:create_lead,1', 'nullable', 'exists:pipleline_stages,id'],
            'datasource_stage_id' => ['nullable', 'integer'],
        ]);

        // Sent by the Data Source page's import. Only a stage of this tenant's
        // own data-source pipeline is accepted.
        $datasourceStage = null;
        if ($request->filled('datasource_stage_id')) {
            if (! auth()->user()->can('datasource.view')) {
                abort(403);
            }
            $adminId = $request->user()->admin_id ?? $request->user()->id;
            $datasourceStage = DataSourceStage::whereKey($request->input('datasource_stage_id'))
                ->whereHas('pipeline', fn ($q) => $q->where('admin_id', $adminId))
                ->first();
            if (! $datasourceStage) {
                return back()->with('error', 'Import failed: that data-source stage no longer exists. Reload the page and pick a stage again.');
            }
        }

        $mapping = json_decode((string) $request->input('mapping'), true);
        if (! is_array($mapping)) {
            return back()->with('error', 'Import failed: the column mapping was not received correctly. Choose the file again and try once more.');
        }

        // Trimmed, blanks dropped, case-insensitive duplicates collapsed — the
        // same tag typed twice (or picked once and typed once) should not
        // trip the array size limit or create two Tag rows.
        $tags = [];
        $seen = [];
        foreach ((array) $request->input('tags', []) as $tagName) {
            $tagName = trim((string) $tagName);
            $key = mb_strtolower($tagName);
            if ($tagName === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $tags[] = $tagName;
        }

        $relativePath = self::TEMP_DIR.'/'.$request->input('token').'.'.$request->input('extension');
        if (! Storage::disk('local')->exists($relativePath)) {
            return back()->with('error', 'That uploaded file has expired. Choose the file again.');
        }

        // A data-source contact that has a lead drops off the Data Source board,
        // so an import into a stage never creates leads.
        $createLead = $datasourceStage === null && $request->boolean('create_lead');

        try {
            $result = $this->importer->import(
                Storage::disk('local')->path($relativePath),
                $request->input('extension'),
                $request->input('file_name') ?: 'Uploaded file',
                $request->user(),
                $mapping,
                $request->input('on_duplicate', ContactImportService::ON_DUPLICATE_SKIP),
                $tags,
                $createLead ? $request->input('lead_pipeline_id') : null,
                $createLead ? $request->input('lead_stage_id') : null,
                $datasourceStage?->id,
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->with('error', 'Import failed: '.$e->getMessage());
        } finally {
            Storage::disk('local')->delete($relativePath);
        }

        $message = $result['imported'] > 0
            ? $result['imported'].' contact'.($result['imported'] === 1 ? '' : 's').' imported'
                .($datasourceStage ? ' into the '.$datasourceStage->name.' stage' : ' successfully').'.'
            : 'No new contacts were imported.';

        if ($result['updated'] > 0) {
            $message .= ' '.$result['updated'].' existing contact'.($result['updated'] === 1 ? '' : 's')
                .' filled in from the sheet.';
        }

        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' row'.($result['skipped'] === 1 ? '' : 's').' skipped.';
        }

        if ($tags !== [] && ($result['imported'] > 0 || $result['updated'] > 0)) {
            $message .= ' Tagged with '.implode(', ', $tags).' — filter by it on the contact list to find them again.';
        }

        // Names the sheet used that were not in the tenant's lists yet — worth
        // saying out loud, since they now show up in the contact form dropdowns.
        if (! empty($result['created_lists'])) {
            $labels = [
                'contact_type' => 'contact type',
                'source' => 'source',
                'transport' => 'transport',
                'branding' => 'branding',
                'tag' => 'tag',
            ];
            $added = [];
            foreach ($result['created_lists'] as $field => $count) {
                $added[] = $count.' '.$labels[$field].($count === 1 ? '' : 's');
            }
            $message .= ' Added '.implode(', ', $added).' to your lists.';
        }

        $touched = $result['imported'] + $result['updated'];

        return $this->backToList($datasourceStage?->datasource_pipeline_id)
            ->with($touched > 0 ? 'success' : 'error', $message)
            ->with('import_issues', $result['issues']);
    }

    /**
     * Remove the contacts created by the most recent (not yet reverted) import.
     */
    public function revert(Request $request)
    {
        if (! auth()->user()->can('contact.delete')) {
            abort(403);
        }

        $user = $request->user();
        $adminId = $user->admin_id ?? $user->id;

        $batchId = $request->input('batch_id');
        $batch = $batchId
            ? ContactImportBatch::where('admin_id', $adminId)->where('status', 'completed')->find($batchId)
            : ContactImportBatch::lastRevertable($adminId);

        if (! $batch) {
            return back()->with('error', 'There is no import left to revert.');
        }

        try {
            $result = $this->importer->revert($batch);
        } catch (Throwable $e) {
            return back()->with('error', 'Revert failed: '.$e->getMessage());
        }

        $message = 'Reverted the import of '.($batch->file_name ?: 'the last file').' — '
            .$result['reverted'].' contact'.($result['reverted'] === 1 ? '' : 's').' removed.';

        if ($result['kept'] > 0) {
            $message .= ' '.$result['kept'].' contact'.($result['kept'] === 1 ? '' : 's')
                .' kept because they already have leads attached.';
        }

        // The Data Source page's revert form says which pipeline to return to.
        $datasourcePipelineId = $request->filled('datasource_pipeline_id')
            ? DataSourcePipeline::where('admin_id', $adminId)->whereKey($request->input('datasource_pipeline_id'))->value('id')
            : null;

        return $this->backToList($datasourcePipelineId)->with('success', $message);
    }

    /** Contacts list, or the Data Source page for that pipeline when the import ran from there. */
    private function backToList(?int $datasourcePipelineId): RedirectResponse
    {
        return $datasourcePipelineId
            ? redirect()->route('admin.datasource.index', ['ds_pipeline_id' => $datasourcePipelineId])
            : redirect()->route('admin.contact.index');
    }

    /**
     * A preview the user never confirms leaves its file in the temp
     * directory. Sweeping it on the next preview keeps that directory from
     * growing forever without needing a scheduled command of its own.
     */
    private function cleanupStaleTempFiles(): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subMinutes(self::TEMP_TTL_MINUTES)->getTimestamp();

        foreach ($disk->files(self::TEMP_DIR) as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
    }
}
