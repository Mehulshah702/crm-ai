<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoogleDriveConnection;
use App\Models\GoogleSheetImport;
use App\Services\GoogleSheetSyncService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * "Connect Google Drive" on the Contacts page: OAuth-connect a tenant's own
 * Google account (see SCOPES below), let them pick a sheet through
 * Google's own Picker, map its columns once, then hand the recurring import
 * off to GoogleSheetSyncService / the sync:google-drive-sheets schedule.
 *
 * The connection is one per tenant (admin_id) and is managed by the account
 * Admin; picking/managing individual sheets only needs contact.create, the
 * same permission the manual CSV import already requires.
 */
class GoogleDriveController extends Controller
{
    /**
     * drive.file covers actual read/write access, scoped per-file to whatever
     * the user picks. drive.metadata.readonly is the addition that lets the
     * Picker list their existing spreadsheets to pick from in the first
     * place — drive.file alone only shows files the app already created.
     * Deliberately not drive.readonly: that's a Restricted scope requiring a
     * full Google CASA security assessment, not just standard verification.
     */
    private const SCOPES = [
        'email',
        'https://www.googleapis.com/auth/drive.file',
        'https://www.googleapis.com/auth/drive.metadata.readonly',
    ];

    public function __construct(private GoogleSheetSyncService $syncService) {}

    public function connect()
    {
        $this->authorizeAdmin();

        return Socialite::driver('google')
            ->scopes(self::SCOPES)
            ->with(['access_type' => 'offline', 'prompt' => 'consent'])
            ->redirectUrl(route('admin.contact.google-drive.callback'))
            ->redirect();
    }

    public function callback()
    {
        $this->authorizeAdmin();

        try {
            $googleUser = Socialite::driver('google')
                ->redirectUrl(route('admin.contact.google-drive.callback'))
                ->user();
        } catch (Throwable $e) {
            Log::warning('Google Drive connect failed: '.$e->getMessage());

            return redirect()->route('admin.contact.index')->with('error', 'Google Drive connection failed. Please try again.');
        }

        if (! $googleUser->refreshToken) {
            return redirect()->route('admin.contact.index')
                ->with('error', 'Google did not grant offline access. Remove SetuCRM from myaccount.google.com/permissions and try connecting again.');
        }

        GoogleDriveConnection::updateOrCreate(
            ['admin_id' => $this->adminId()],
            [
                'created_by' => auth()->id(),
                'google_email' => $googleUser->getEmail(),
                'access_token' => $googleUser->token,
                'refresh_token' => $googleUser->refreshToken,
                'token_expires_at' => now()->addSeconds((int) ($googleUser->expiresIn ?: 3600)),
                'scopes' => implode(' ', array_diff(self::SCOPES, ['email'])),
                'status' => 'connected',
            ]
        );

        return redirect()->route('admin.contact.index', ['gdrive' => 1])
            ->with('success', 'Google Drive connected as '.$googleUser->getEmail().'.');
    }

    public function disconnect()
    {
        $this->authorizeAdmin();

        $connection = GoogleDriveConnection::where('admin_id', $this->adminId())->first();
        if ($connection) {
            $this->revokeAtGoogle($connection);
            $connection->delete(); // cascades google_sheet_imports
        }

        return response()->json(['message' => 'Google Drive disconnected. Contacts already imported were kept.']);
    }

    /** A fresh access token (refreshed if needed) for the front-end Picker widget. Never returns the refresh token. */
    public function pickerToken()
    {
        $this->authorizeContactCreate();
        $connection = $this->connectionOrFail();

        try {
            $this->syncService->client($connection);
        } catch (Throwable $e) {
            $connection->update(['status' => 'needs_reauth']);

            return response()->json(['message' => 'Reconnect Google Drive: '.$e->getMessage()], 422);
        }

        return response()->json([
            'access_token' => $connection->access_token,
            'api_key' => config('services.google.picker_api_key'),
            // PickerBuilder.setAppId() wants the Cloud project number, which is
            // reliably the numeric prefix of any OAuth client ID for that
            // project — without it, drive.file doesn't grant the picked file
            // to our backend and reading it 404s.
            'app_id' => strtok(config('services.google.client_id'), '-'),
        ]);
    }

    /** Tab titles inside a spreadsheet the user just picked. */
    public function tabs(string $spreadsheetId)
    {
        $this->authorizeContactCreate();
        $connection = $this->connectionOrFail();

        try {
            $tabs = $this->syncService->listTabs($connection, $spreadsheetId);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['tabs' => $tabs]);
    }

    /** Header/sample-rows/suggestions for the mapping step — same shape as the CSV import preview. */
    public function preview(Request $request, string $spreadsheetId)
    {
        $this->authorizeContactCreate();
        $connection = $this->connectionOrFail();

        $tab = (string) $request->query('tab', '');
        if ($tab === '') {
            return response()->json(['message' => 'A sheet tab is required.'], 422);
        }

        try {
            $preview = $this->syncService->previewSheet($connection, $spreadsheetId, $tab);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($preview);
    }

    /** Save the mapping and run the first sync immediately. */
    public function store(Request $request)
    {
        $this->authorizeContactCreate();
        $connection = $this->connectionOrFail();

        $request->validate([
            'spreadsheet_id' => ['required', 'string', 'max:255'],
            'spreadsheet_name' => ['required', 'string', 'max:255'],
            'sheet_tab' => ['required', 'string', 'max:255'],
            'mapping' => ['required', 'string'],
            'on_duplicate' => ['nullable', 'in:skip,update,create'],
            'tags' => ['nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:255'],
            'create_lead' => ['nullable', 'boolean'],
            'lead_pipeline_id' => ['required_if:create_lead,1', 'nullable', 'exists:pipelines,id'],
            'lead_stage_id' => ['required_if:create_lead,1', 'nullable', 'exists:pipleline_stages,id'],
        ]);

        $mapping = json_decode((string) $request->input('mapping'), true);
        if (! is_array($mapping)) {
            return response()->json(['message' => 'The column mapping was not received correctly.'], 422);
        }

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

        $adminId = $this->adminId();

        $alreadyConnected = GoogleSheetImport::where('admin_id', $adminId)
            ->where('spreadsheet_id', $request->input('spreadsheet_id'))
            ->where('sheet_tab', $request->input('sheet_tab'))
            ->exists();
        if ($alreadyConnected) {
            return response()->json(['message' => 'That sheet is already connected.'], 422);
        }

        $import = GoogleSheetImport::create([
            'admin_id' => $adminId,
            'google_drive_connection_id' => $connection->id,
            'created_by' => auth()->id(),
            'spreadsheet_id' => $request->input('spreadsheet_id'),
            'spreadsheet_name' => $request->input('spreadsheet_name'),
            'sheet_tab' => $request->input('sheet_tab'),
            'column_mapping' => $mapping,
            'on_duplicate' => $request->input('on_duplicate', 'skip'),
            'tags' => $tags,
            'create_lead' => $request->boolean('create_lead'),
            'lead_pipeline_id' => $request->boolean('create_lead') ? $request->input('lead_pipeline_id') : null,
            'lead_stage_id' => $request->boolean('create_lead') ? $request->input('lead_stage_id') : null,
        ]);

        // Only the first block here (0 seconds: the first block always runs),
        // so the request stays short and a failure has saved nothing, which
        // keeps deleting the half-made connection below safe. The scheduler
        // imports the rest within a minute.
        try {
            $result = $this->syncService->syncOne($import, 0);
        } catch (Throwable $e) {
            $import->delete();

            return response()->json(['message' => 'Connected, but the first import failed: '.$e->getMessage()], 422);
        }

        if ($result === null) {
            return response()->json(['message' => 'Connected. The first import is already running in the background.']);
        }

        // A big sheet imports a block at a time, so the first sync only covers
        // its first rows — say so, or the count reads like the rest was lost.
        $more = $result['remaining'] > 0
            ? ' The rest of the sheet is importing in the background over the next few minutes, and new rows will keep importing automatically.'
            : ' New rows added to the sheet will import automatically from now on.';

        return response()->json([
            'message' => $result['imported'].' contact'.($result['imported'] === 1 ? '' : 's').' imported.'.$more,
            'result' => $result,
        ]);
    }

    public function syncNow(GoogleSheetImport $sheetImport)
    {
        $this->authorizeContactCreate();
        $this->authorizeSheetImport($sheetImport);

        try {
            $result = $this->syncService->syncOne($sheetImport);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Sync failed for "'.$sheetImport->spreadsheet_name.'": '.$e->getMessage()], 422);
        }

        if ($result === null) {
            return response()->json([
                'message' => "\"{$sheetImport->spreadsheet_name}\" is already syncing in the background. New rows will appear in a moment.",
                'result' => null,
                'last_synced_at' => $sheetImport->last_synced_at?->diffForHumans(),
            ]);
        }

        return response()->json([
            'message' => $result['imported'].' new contact'.($result['imported'] === 1 ? '' : 's')." imported from \"{$sheetImport->spreadsheet_name}\"."
                .($result['remaining'] > 0 ? ' More rows are still importing in the background.' : ''),
            'result' => $result,
            'last_synced_at' => $sheetImport->fresh()->last_synced_at?->diffForHumans(),
        ]);
    }

    public function toggleSheet(GoogleSheetImport $sheetImport)
    {
        $this->authorizeContactCreate();
        $this->authorizeSheetImport($sheetImport);

        $sheetImport->update(['status' => $sheetImport->status === 'active' ? 'paused' : 'active']);

        $verb = $sheetImport->status === 'active' ? 'resumed' : 'paused';

        return response()->json([
            'message' => "\"{$sheetImport->spreadsheet_name}\" {$verb}.",
            'status' => $sheetImport->status,
        ]);
    }

    public function destroySheet(GoogleSheetImport $sheetImport)
    {
        $this->authorizeContactCreate();
        $this->authorizeSheetImport($sheetImport);

        $name = $sheetImport->spreadsheet_name;
        $sheetImport->delete();

        return response()->json(['message' => "\"{$name}\" disconnected. Contacts already imported were kept."]);
    }

    private function revokeAtGoogle(GoogleDriveConnection $connection): void
    {
        try {
            (new GuzzleClient)->post('https://oauth2.googleapis.com/revoke', [
                'form_params' => ['token' => $connection->refresh_token ?: $connection->access_token],
            ]);
        } catch (Throwable $e) {
            Log::warning('Google Drive token revoke failed: '.$e->getMessage());
        }
    }

    private function adminId(): int
    {
        return auth()->user()->admin_id ?? auth()->id();
    }

    private function authorizeContactCreate(): void
    {
        abort_unless(auth()->user()->can('contact.create'), 403);
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()->hasRole('Admin'), 403, 'Only the account admin can manage the Google Drive connection.');
    }

    private function connectionOrFail(): GoogleDriveConnection
    {
        $connection = GoogleDriveConnection::where('admin_id', $this->adminId())->first();
        abort_if(! $connection, 404, 'Connect Google Drive first.');

        return $connection;
    }

    private function authorizeSheetImport(GoogleSheetImport $sheetImport): void
    {
        abort_if((int) $sheetImport->admin_id !== $this->adminId(), 403);
    }
}
