<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendBulkEmailJob;
use App\Jobs\SendBulkSmsJob;
use App\Jobs\SendBulkWhatsappJob;
use App\Models\BulkEmailBatch;
use App\Models\BulkEmailRecipient;
use App\Models\BulkSmsBatch;
use App\Models\BulkSmsRecipient;
use App\Models\BulkWhatsappBatch;
use App\Models\BulkWhatsappRecipient;
use App\Models\Branding;
use App\Models\Contact;
use App\Models\ContactType;
use App\Models\DataSourcePipeline;
use App\Models\EmailMarketingTemplate;
use App\Models\Lead;
use App\Models\Source;
use App\Models\Transport;
use App\Models\PiplelineStages;
use App\Models\Pipeline;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsappApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BulkActionController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    private function authorizePermission(string $permission): void
    {
        if (!auth()->user()->can($permission)) {
            abort(403);
        }
    }

    /**
     * Bulk SMS composer screen: pick a source (sales pipeline OR data source),
     * select stages across pipelines, choose a template, build a queue, send
     * and monitor progress with per-recipient retry.
     */
    public function sms()
    {
        $this->authorizePermission('bulk_sms.view');

        $adminId = $this->adminId();

        $salesPipelines = Pipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        $dataSources = DataSourcePipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        // Templates for Setu-SMS (employee phones) are used by stage rules and Setu-SMS campaigns, not by this MSG91 screen
        $smsTemplates = SmsTemplate::where('admin_id', $adminId)
            ->where(fn ($q) => $q->whereNull('provider')->orWhere('provider', '!=', \App\SetuSms\SetuSms::PROVIDER))
            ->orderBy('name')
            ->get();

        $hasSmsProvider = SmsProvider::where('admin_id', $adminId)
            ->where('is_active', true)
            ->exists();

        // Recent batches so the queue survives page refreshes: the newest is
        // auto-restored on load (and polling resumes if it is still sending).
        $recentBatches = BulkSmsBatch::with('template')
            ->where('admin_id', $adminId)
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn ($b) => [
                'id'           => $b->id,
                'name'         => $b->name,
                'status'       => $b->status,
                'source_type'  => $b->source_type,
                'template'     => $b->template?->name,
                'total_count'  => $b->total_count,
                'sent_count'   => $b->sent_count,
                'failed_count' => $b->failed_count,
                'created_at'   => optional($b->created_at)->diffForHumans(),
            ])->values();

        // Options for the "Refine audience" filters (shared with Bulk WhatsApp).
        $filterOptions = $this->audienceFilterOptions($adminId);

        return view('admin.bulk_action.sms', compact(
            'salesPipelines',
            'dataSources',
            'smsTemplates',
            'hasSmsProvider',
            'recentBatches',
            'filterOptions'
        ));
    }

    /**
     * Return the deduplicated recipient count for the selected stages, without
     * persisting anything. Powers the "Recipients selected" estimate.
     */
    public function smsPreview(Request $request)
    {
        $this->authorizePermission('bulk_sms.view');

        $data = $request->validate([
            'source_type' => 'required|in:sales,datasource',
            'stage_ids'   => 'required|array|min:1',
            'stage_ids.*' => 'integer',
            'filters'     => 'nullable|array',
        ]);

        $recipients = $this->gatherRecipients(
            $data['source_type'],
            $data['stage_ids'],
            $this->sanitizeContactFilters($data['filters'] ?? [])
        );

        return response()->json([
            'count' => count($recipients),
        ]);
    }

    /**
     * Build a sending queue: create the batch and its recipient rows.
     */
    public function smsStore(Request $request)
    {
        $this->authorizePermission('bulk_sms.create');

        $adminId = $this->adminId();

        $data = $request->validate([
            'source_type'     => 'required|in:sales,datasource',
            'stage_ids'       => 'required|array|min:1',
            'stage_ids.*'     => 'integer',
            'sms_template_id' => 'required|integer',
            'filters'         => 'nullable|array',
            'queue_name'      => 'nullable|string|max:255',
        ]);

        $template = SmsTemplate::where('admin_id', $adminId)->find($data['sms_template_id']);
        if (!$template) {
            return response()->json(['message' => 'Selected SMS template was not found.'], 422);
        }
        if (\App\SetuSms\SetuSms::isProvider($template->provider)) {
            return response()->json(['message' => 'That template sends through Setu-SMS (employee phones). Use a Setu-SMS campaign for it, or pick an MSG91 template here.'], 422);
        }

        $filters    = $this->sanitizeContactFilters($data['filters'] ?? []);
        $recipients = $this->gatherRecipients($data['source_type'], $data['stage_ids'], $filters);

        if (empty($recipients)) {
            return response()->json([
                'message' => 'No contacts with a phone number were found in the selected stages.',
            ], 422);
        }

        $queueName = trim((string) ($data['queue_name'] ?? ''));

        $batch = DB::transaction(function () use ($adminId, $data, $template, $recipients, $filters, $queueName) {
            $batch = BulkSmsBatch::create([
                'admin_id'        => $adminId,
                'created_by'      => auth()->id(),
                'name'            => $queueName !== '' ? $queueName : null,
                'source_type'     => $data['source_type'],
                'sms_template_id' => $template->id,
                'status'          => 'draft',
                'total_count'     => count($recipients),
                'sent_count'      => 0,
                'failed_count'    => 0,
                'stages'          => $this->stageSnapshot($recipients),
                'filters'         => !empty($filters) ? $filters : null,
            ]);

            $now  = now();
            $rows = array_map(function ($r) use ($batch, $now) {
                return [
                    'bulk_sms_batch_id' => $batch->id,
                    'contact_id'        => $r['contact_id'],
                    'lead_id'           => $r['lead_id'],
                    'name'              => $r['name'],
                    'phone'             => $r['phone'],
                    'stage_id'          => $r['stage_id'],
                    'stage_name'        => $r['stage_name'],
                    'pipeline_id'       => $r['pipeline_id'],
                    'pipeline_name'     => $r['pipeline_name'],
                    'status'            => 'pending',
                    'attempts'          => 0,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }, $recipients);

            foreach (array_chunk($rows, 500) as $chunk) {
                BulkSmsRecipient::insert($chunk);
            }

            return $batch;
        });

        return response()->json([
            'batch'      => $this->batchPayload($batch->fresh()),
            'recipients' => $this->recipientsPayload($batch),
        ]);
    }

    /**
     * Dispatch send jobs for every pending recipient in the batch.
     */
    public function smsStart(BulkSmsBatch $batch)
    {
        $this->authorizePermission('bulk_sms.create');
        $this->guardBatch($batch);

        $creds = $this->resolveProviderCreds($batch);
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $senderId] = $creds;

        $pending = $batch->recipients()->where('status', 'pending')->pluck('id');
        if ($pending->isEmpty()) {
            return response()->json(['message' => 'Nothing to send — no queued recipients.'], 422);
        }

        $batch->update([
            'status'     => 'queued',
            'started_at' => $batch->started_at ?? now(),
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $pending, fn (int $id) => new SendBulkSmsJob($id, $authKey, $senderId), auth()->id());

        return response()->json(['ok' => true, 'queued' => $pending->count()]);
    }

    /**
     * Live status for polling: counts + per-recipient state.
     */
    public function smsStatus(BulkSmsBatch $batch)
    {
        $this->authorizePermission('bulk_sms.view');
        $this->guardBatch($batch);

        return response()->json([
            'batch'      => $this->batchPayload($batch),
            'recipients' => $this->recipientsPayload($batch),
        ]);
    }

    /**
     * Retry a single failed recipient.
     */
    public function smsRetryRecipient(BulkSmsBatch $batch, BulkSmsRecipient $recipient)
    {
        $this->authorizePermission('bulk_sms.create');
        $this->guardBatch($batch);

        if ((int) $recipient->bulk_sms_batch_id !== (int) $batch->id) {
            abort(404);
        }
        if ($recipient->status !== 'failed') {
            return response()->json(['message' => 'Only failed recipients can be retried.'], 422);
        }

        $creds = $this->resolveProviderCreds($batch);
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $senderId] = $creds;

        $recipient->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        SendBulkSmsJob::dispatch($recipient->id, $authKey, $senderId);

        return response()->json(['ok' => true]);
    }

    /**
     * Retry all failed recipients in the batch.
     */
    public function smsRetryFailed(BulkSmsBatch $batch)
    {
        $this->authorizePermission('bulk_sms.create');
        $this->guardBatch($batch);

        $creds = $this->resolveProviderCreds($batch);
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $senderId] = $creds;

        $failedIds = $batch->recipients()->where('status', 'failed')->pluck('id');
        if ($failedIds->isEmpty()) {
            return response()->json(['message' => 'No failed recipients to retry.'], 422);
        }

        $batch->recipients()->whereIn('id', $failedIds)->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $failedIds, fn (int $id) => new SendBulkSmsJob($id, $authKey, $senderId), auth()->id());

        return response()->json(['ok' => true, 'queued' => $failedIds->count()]);
    }

    /**
     * Resend the whole batch: reset every recipient (sent, failed and pending)
     * back to pending and dispatch send jobs again.
     */
    public function smsResend(BulkSmsBatch $batch)
    {
        $this->authorizePermission('bulk_sms.create');
        $this->guardBatch($batch);

        $creds = $this->resolveProviderCreds($batch);
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $senderId] = $creds;

        $ids = $batch->recipients()->pluck('id');
        if ($ids->isEmpty()) {
            return response()->json(['message' => 'This batch has no recipients to resend.'], 422);
        }

        $batch->recipients()->update(['status' => 'pending', 'error' => null, 'sent_at' => null]);
        $batch->update([
            'status'       => 'queued',
            'sent_count'   => 0,
            'failed_count' => 0,
            'started_at'   => now(),
            'completed_at' => null,
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $ids, fn (int $id) => new SendBulkSmsJob($id, $authKey, $senderId), auth()->id());

        return response()->json(['ok' => true, 'queued' => $ids->count()]);
    }

    /**
     * Clear (delete) a batch and its recipient rows. Any send jobs still
     * referencing deleted recipients simply no-op when they run.
     */
    public function smsDestroy(BulkSmsBatch $batch)
    {
        $this->authorizePermission('bulk_sms.delete');
        $this->guardBatch($batch);

        $batch->delete(); // recipients cascade via FK

        return response()->json(['ok' => true]);
    }

    /* ===================== Bulk WhatsApp ===================== */
    /*
     * Mirrors the Bulk SMS pipeline (batch + per-recipient rows + queued send
     * jobs + polling + retry/resend), but sends WhatsApp API templates via
     * MSG91: the batch stores the chosen template and its per-variable mappings,
     * and credentials come from the admin's active WhatsAppAccount.
     */

    /**
     * Bulk WhatsApp composer screen: same source/stage picker as SMS, but the
     * template step also renders a variable-mapping row per {{n}} placeholder.
     */
    public function whatsapp()
    {
        $this->authorizePermission('bulk_whatsapp.view');

        $adminId = $this->adminId();

        $salesPipelines = Pipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        $dataSources = DataSourcePipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $adminId)
            ->where('is_active', true)
            ->exists();

        // Parse each template's {{n}} variables so the composer can render a
        // mapping row per variable (mirrors WhatsappApiTemplateController::fetchForDropdown).
        // parseTemplateVariables() is pure, so credentials are not needed here.
        $service = new WhatsappApiService('', '');

        $whatsappTemplates = WhatsappApiTemplate::where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(function ($t) use ($service) {
                $components = is_array($t->template_components) ? $t->template_components : [];
                return [
                    'id'            => $t->id,
                    'name'          => $t->name,
                    'template_name' => $t->template_name,
                    'namespace'     => $t->namespace,
                    'body_text'     => $this->whatsappBodyText($components),
                    'variables'     => $service->parseTemplateVariables($components),
                    // IMAGE/VIDEO/DOCUMENT when the template opens with a media
                    // header — the composer then demands a media URL before sending.
                    'header_format' => $service->headerMediaFormat($components),
                ];
            })->values();

        // Recent batches so the queue survives page refreshes: the newest is
        // auto-restored on load (and polling resumes if it is still sending).
        $recentBatches = BulkWhatsappBatch::with('template')
            ->where('admin_id', $adminId)
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn ($b) => [
                'id'           => $b->id,
                'name'         => $b->name,
                'status'       => $b->status,
                'source_type'  => $b->source_type,
                'template'     => $b->template?->name,
                'total_count'  => $b->total_count,
                'sent_count'   => $b->sent_count,
                'failed_count' => $b->failed_count,
                'created_at'   => optional($b->created_at)->diffForHumans(),
            ])->values();

        // Options for the "Refine audience" filters. Reference lists come from
        // their tables; free-text location fields are gathered as the distinct
        // values that actually exist on this admin's contacts.
        $filterOptions = $this->audienceFilterOptions($adminId);

        return view('admin.bulk_action.whatsapp', compact(
            'salesPipelines',
            'dataSources',
            'whatsappTemplates',
            'hasWhatsappAccount',
            'recentBatches',
            'filterOptions'
        ));
    }

    /**
     * Build the option lists that populate the "Refine audience" filters (shared
     * by Bulk SMS + WhatsApp): reference tables (source, contact type, transport,
     * branding) plus the distinct location values present on the admin's contacts.
     */
    private function audienceFilterOptions(int $adminId): array
    {
        // Country / State / City come from the shared location JSON library (the
        // same source the contact form uses) — loaded client-side via the
        // admin.location.* routes — so their values can never mismatch what was
        // saved on a contact. Only the free-text fields are gathered here as the
        // distinct values actually present on the admin's contacts.
        return [
            'sources'       => Source::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'contact_types' => ContactType::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'transports'    => Transport::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'brandings'     => Branding::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'talukas'       => $this->distinctContactValues($adminId, 'taluka'),
            'districts'     => $this->distinctContactValues($adminId, 'district'),
            'zip_codes'     => $this->distinctContactValues($adminId, 'zip_code'),
            'destinations'  => $this->distinctContactValues($adminId, 'destination'),
        ];
    }

    /**
     * Distinct non-empty values of a free-text contact column, scoped to the
     * admin — used to populate the location filter dropdowns with real data.
     *
     * @return array<int, string>
     */
    private function distinctContactValues(int $adminId, string $column): array
    {
        return Contact::where('admin_id', $adminId)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Deduplicated recipient count for the selected stages (no persistence).
     * Powers the "Recipients selected" estimate — reuses the SMS gatherer.
     */
    public function whatsappPreview(Request $request)
    {
        $this->authorizePermission('bulk_whatsapp.view');

        $data = $request->validate([
            'source_type' => 'required|in:sales,datasource',
            'stage_ids'   => 'required|array|min:1',
            'stage_ids.*' => 'integer',
            'filters'     => 'nullable|array',
        ]);

        $recipients = $this->gatherRecipients(
            $data['source_type'],
            $data['stage_ids'],
            $this->sanitizeContactFilters($data['filters'] ?? [])
        );

        return response()->json([
            'count' => count($recipients),
        ]);
    }

    /**
     * Upload the header image for a media-header template and hand back its
     * public URL. MSG91 fetches the media itself when the message is sent, so
     * the file has to live somewhere publicly reachable — hence public/ rather
     * than storage/ (same pattern as lead-note and team-note attachments).
     */
    public function whatsappMediaUpload(Request $request)
    {
        $this->authorizePermission('bulk_whatsapp.create');

        // WhatsApp only renders JPEG/PNG in an image header.
        $request->validate([
            'file' => 'required|file|image|mimes:jpg,jpeg,png|max:5120',
        ], [
            'file.mimes' => 'WhatsApp image headers accept JPG and PNG files only.',
            'file.max'   => 'The image must be 5 MB or smaller.',
        ]);

        $file = $request->file('file');

        $destDir = public_path('whatsapp-media');
        if (! file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $origName = $file->getClientOriginalName();
        $fileName = time() . '_' . mt_rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
        $file->move($destDir, $fileName);

        return response()->json([
            'url'  => asset('whatsapp-media/' . $fileName),
            'name' => $origName,
        ]);
    }

    /**
     * Build a sending queue: create the batch (with its template + variable
     * mappings) and its recipient rows.
     */
    public function whatsappStore(Request $request)
    {
        $this->authorizePermission('bulk_whatsapp.create');

        $adminId = $this->adminId();

        $data = $request->validate([
            'source_type'          => 'required|in:sales,datasource',
            'stage_ids'            => 'required|array|min:1',
            'stage_ids.*'          => 'integer',
            'whatsapp_template_id' => 'required|integer',
            'variable_mappings'    => 'nullable|array',
            'header_media_url'     => 'nullable|url|max:2048',
            'header_media_name'    => 'nullable|string|max:255',
            'filters'              => 'nullable|array',
            'queue_name'           => 'nullable|string|max:255',
        ]);

        $template = WhatsappApiTemplate::where('admin_id', $adminId)->find($data['whatsapp_template_id']);
        if (!$template) {
            return response()->json(['message' => 'Selected WhatsApp template was not found.'], 422);
        }

        // A template whose header is IMAGE/VIDEO/DOCUMENT is rejected by MSG91
        // without a media URL, so the media is mandatory for those templates and
        // ignored for every other one.
        $headerFormat = (new WhatsappApiService('', ''))->headerMediaFormat(
            is_array($template->template_components) ? $template->template_components : []
        );
        $headerMediaUrl = trim((string) ($data['header_media_url'] ?? ''));

        if ($headerFormat && $headerMediaUrl === '') {
            $label   = strtolower($headerFormat);
            $article = $headerFormat === 'IMAGE' ? 'an' : 'a';
            return response()->json([
                'message' => "This template starts with {$article} {$label} header — choose {$article} {$label} to send with it.",
            ], 422);
        }

        if ($headerFormat && $headerMediaUrl !== '') {
            if ($problem = $this->verifyHeaderMediaUrl($headerMediaUrl, $headerFormat)) {
                return response()->json(['message' => $problem], 422);
            }
        }

        $filters    = $this->sanitizeContactFilters($data['filters'] ?? []);
        $recipients = $this->gatherRecipients($data['source_type'], $data['stage_ids'], $filters);

        if (empty($recipients)) {
            return response()->json([
                'message' => 'No contacts with a phone number were found in the selected stages.',
            ], 422);
        }

        $queueName = trim((string) ($data['queue_name'] ?? ''));

        $batch = DB::transaction(function () use ($adminId, $data, $template, $recipients, $filters, $queueName, $headerFormat, $headerMediaUrl) {
            $batch = BulkWhatsappBatch::create([
                'admin_id'                 => $adminId,
                'created_by'               => auth()->id(),
                'name'                     => $queueName !== '' ? $queueName : null,
                'source_type'              => $data['source_type'],
                'whatsapp_api_template_id' => $template->id,
                'variable_mappings'        => $data['variable_mappings'] ?? [],
                'header_media_type'        => $headerFormat ? strtolower($headerFormat) : null,
                'header_media_url'         => $headerFormat ? $headerMediaUrl : null,
                'header_media_name'        => $headerFormat ? ($data['header_media_name'] ?? null) : null,
                'status'                   => 'draft',
                'total_count'              => count($recipients),
                'sent_count'               => 0,
                'failed_count'             => 0,
                'stages'                   => $this->stageSnapshot($recipients),
                'filters'                  => !empty($filters) ? $filters : null,
            ]);

            $now  = now();
            $rows = array_map(function ($r) use ($batch, $now) {
                return [
                    'bulk_whatsapp_batch_id' => $batch->id,
                    'contact_id'             => $r['contact_id'],
                    'lead_id'                => $r['lead_id'],
                    'name'                   => $r['name'],
                    'phone'                  => $r['phone'],
                    'stage_id'               => $r['stage_id'],
                    'stage_name'             => $r['stage_name'],
                    'pipeline_id'            => $r['pipeline_id'],
                    'pipeline_name'          => $r['pipeline_name'],
                    'status'                 => 'pending',
                    'attempts'               => 0,
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ];
            }, $recipients);

            foreach (array_chunk($rows, 500) as $chunk) {
                BulkWhatsappRecipient::insert($chunk);
            }

            return $batch;
        });

        return response()->json([
            'batch'      => $this->whatsappBatchPayload($batch->fresh()),
            'recipients' => $this->whatsappRecipientsPayload($batch),
        ]);
    }

    /**
     * Dispatch send jobs for every pending recipient in the batch.
     */
    public function whatsappStart(BulkWhatsappBatch $batch)
    {
        $this->authorizePermission('bulk_whatsapp.create');
        $this->guardWhatsappBatch($batch);

        $creds = $this->resolveWhatsappCreds();
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $integratedNumber] = $creds;

        $pending = $batch->recipients()->where('status', 'pending')->pluck('id');
        if ($pending->isEmpty()) {
            return response()->json(['message' => 'Nothing to send — no queued recipients.'], 422);
        }

        $batch->update([
            'status'     => 'queued',
            'started_at' => $batch->started_at ?? now(),
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $pending, fn (int $id) => new SendBulkWhatsappJob($id, $authKey, $integratedNumber), auth()->id());

        return response()->json(['ok' => true, 'queued' => $pending->count()]);
    }

    /**
     * Live status for polling: counts + per-recipient state.
     */
    public function whatsappStatus(BulkWhatsappBatch $batch)
    {
        $this->authorizePermission('bulk_whatsapp.view');
        $this->guardWhatsappBatch($batch);

        return response()->json([
            'batch'      => $this->whatsappBatchPayload($batch),
            'recipients' => $this->whatsappRecipientsPayload($batch),
        ]);
    }

    /**
     * Retry a single failed recipient.
     */
    public function whatsappRetryRecipient(BulkWhatsappBatch $batch, BulkWhatsappRecipient $recipient)
    {
        $this->authorizePermission('bulk_whatsapp.create');
        $this->guardWhatsappBatch($batch);

        if ((int) $recipient->bulk_whatsapp_batch_id !== (int) $batch->id) {
            abort(404);
        }
        if ($recipient->status !== 'failed') {
            return response()->json(['message' => 'Only failed recipients can be retried.'], 422);
        }

        $creds = $this->resolveWhatsappCreds();
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $integratedNumber] = $creds;

        $recipient->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        SendBulkWhatsappJob::dispatch($recipient->id, $authKey, $integratedNumber);

        return response()->json(['ok' => true]);
    }

    /**
     * Retry all failed recipients in the batch.
     */
    public function whatsappRetryFailed(BulkWhatsappBatch $batch)
    {
        $this->authorizePermission('bulk_whatsapp.create');
        $this->guardWhatsappBatch($batch);

        $creds = $this->resolveWhatsappCreds();
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $integratedNumber] = $creds;

        $failedIds = $batch->recipients()->where('status', 'failed')->pluck('id');
        if ($failedIds->isEmpty()) {
            return response()->json(['message' => 'No failed recipients to retry.'], 422);
        }

        $batch->recipients()->whereIn('id', $failedIds)->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $failedIds, fn (int $id) => new SendBulkWhatsappJob($id, $authKey, $integratedNumber), auth()->id());

        return response()->json(['ok' => true, 'queued' => $failedIds->count()]);
    }

    /**
     * Resend the whole batch: reset every recipient back to pending and
     * dispatch send jobs again.
     */
    public function whatsappResend(BulkWhatsappBatch $batch)
    {
        $this->authorizePermission('bulk_whatsapp.create');
        $this->guardWhatsappBatch($batch);

        $creds = $this->resolveWhatsappCreds();
        if ($creds instanceof \Illuminate\Http\JsonResponse) {
            return $creds;
        }
        [$authKey, $integratedNumber] = $creds;

        $ids = $batch->recipients()->pluck('id');
        if ($ids->isEmpty()) {
            return response()->json(['message' => 'This batch has no recipients to resend.'], 422);
        }

        $batch->recipients()->update(['status' => 'pending', 'error' => null, 'sent_at' => null]);
        $batch->update([
            'status'       => 'queued',
            'sent_count'   => 0,
            'failed_count' => 0,
            'started_at'   => now(),
            'completed_at' => null,
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $ids, fn (int $id) => new SendBulkWhatsappJob($id, $authKey, $integratedNumber), auth()->id());

        return response()->json(['ok' => true, 'queued' => $ids->count()]);
    }

    /**
     * Clear (delete) a batch and its recipient rows. Any send jobs still
     * referencing deleted recipients simply no-op when they run.
     */
    public function whatsappDestroy(BulkWhatsappBatch $batch)
    {
        $this->authorizePermission('bulk_whatsapp.delete');
        $this->guardWhatsappBatch($batch);

        $batch->delete(); // recipients cascade via FK

        return response()->json(['ok' => true]);
    }

    /* --- Bulk WhatsApp helpers --- */

    /**
     * Preflight the header media URL the way Meta will.
     *
     * Meta downloads the link itself and decodes it as a real media file; a share
     * page, a redirect to HTML, or a host it cannot reach all come back as
     * "131053 Media upload error". MSG91 accepts the send regardless and returns
     * 200, so without this check the batch reports "sent" for messages that were
     * never delivered. Returns an error message, or null when the URL looks sendable.
     */
    private function verifyHeaderMediaUrl(string $url, string $format): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return 'That media link could not be read. Paste the full URL of the file, starting with https://.';
        }

        // A LAN/loopback address resolves fine from this server but not from Meta's.
        if ($this->isPrivateHost($host)) {
            return "Meta downloads the media from the internet, and {$host} is only reachable on this network. "
                 . 'Host the file on your public site or a CDN and paste that link instead.';
        }

        if (!$this->hostResolves($host)) {
            return "No server was found at {$host}. Check the link — Meta has to download the file from a public address.";
        }

        $response = $this->probeMediaUrl($url);

        // The probe itself failed (timeout, TLS, an edge that blocks unknown
        // clients). Meta fetches from its own network and may well succeed, so
        // this is logged rather than treated as a rejection.
        if ($response === null) {
            Log::warning("Bulk WhatsApp: could not preflight header media {$url} — allowing the send.");
            return null;
        }

        if (in_array($response->status(), [404, 410], true)) {
            return "The media link returned HTTP {$response->status()} — there is no file at that address.";
        }

        // 401/403/5xx are ambiguous: many CDNs refuse HEAD or unknown user-agents
        // while serving Meta normally. Only a readable response is judged below.
        if (!$response->successful()) {
            Log::warning("Bulk WhatsApp: header media {$url} answered HTTP {$response->status()} — allowing the send.");
            return null;
        }

        // The decisive check: Meta needs the file itself, not a page that displays it.
        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $allowed     = self::HEADER_MEDIA_MIMES[$format] ?? [];

        // A ranged GET or an edge that omits the type tells us nothing either way.
        if ($allowed && $contentType !== '' && !in_array($contentType, $allowed, true)) {
            $expected = implode(' or ', $allowed);
            $got      = $contentType;

            $hint = str_starts_with($contentType, 'text/')
                ? ' That link opens a web page rather than the file — open the image itself and copy its direct link (it usually ends in .jpg or .png).'
                : '';

            return "That link serves {$got}, but Meta needs {$expected}.{$hint}";
        }

        return null;
    }

    /** Content types Meta accepts for each media header format. */
    private const HEADER_MEDIA_MIMES = [
        'IMAGE'    => ['image/jpeg', 'image/png'],
        'VIDEO'    => ['video/mp4', 'video/3gpp'],
        'DOCUMENT' => [], // Meta accepts many document types; leave the type unchecked.
    ];

    /**
     * HEAD the media URL to read its content type. Some CDNs reject HEAD, so fall
     * back to a GET that asks for only the first byte. Null means unreachable.
     *
     * A browser user-agent is sent because plenty of CDNs (Wikimedia among them)
     * refuse default HTTP-library agents outright, which would otherwise look
     * like a broken link.
     */
    private function probeMediaUrl(string $url): ?\Illuminate\Http\Client\Response
    {
        $client = fn () => Http::timeout(8)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; SetuCRM-MediaCheck/1.0)'])
            ->withOptions(['allow_redirects' => true]);

        try {
            $response = $client()->head($url);

            if (in_array($response->status(), [403, 405, 501], true)) {
                $response = $client()->withHeaders(['Range' => 'bytes=0-0'])->get($url);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::warning("Bulk WhatsApp: header media preflight failed for {$url}: " . $e->getMessage());
            return null;
        }
    }

    /** False when the hostname does not resolve at all. */
    private function hostResolves(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        return gethostbyname($host) !== $host;   // unchanged return means lookup failed
    }

    /**
     * True when the host is loopback, a private/reserved IP, or a .local name —
     * i.e. resolvable here but not from Meta's servers.
     */
    private function isPrivateHost(string $host): bool
    {
        $host = strtolower($host);

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return true;
        }

        // Resolve names too: a domain pointed at 192.168.x.x is just as unreachable.
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false; // could not resolve — let the fetch below decide
        }

        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function guardWhatsappBatch(BulkWhatsappBatch $batch): void
    {
        if ((int) $batch->admin_id !== $this->adminId()) {
            abort(403);
        }
    }

    /**
     * Resolve the MSG91 auth key + integrated number from the admin's active
     * WhatsApp account. Returns [authKey, integratedNumber] or a JSON 422.
     */
    private function resolveWhatsappCreds()
    {
        $account = WhatsAppAccount::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->first();

        if (!$account || empty($account->auth_key) || empty($account->integrated_number)) {
            return response()->json([
                'message' => 'No active WhatsApp account with credentials is configured.',
            ], 422);
        }

        return [$account->auth_key, $account->integrated_number];
    }

    private function whatsappBatchPayload(BulkWhatsappBatch $batch): array
    {
        return [
            'id'           => $batch->id,
            'name'         => $batch->name,
            'status'       => $batch->status,
            'total_count'  => $batch->total_count,
            'sent_count'   => $batch->sent_count,
            'failed_count' => $batch->failed_count,
        ];
    }

    private function whatsappRecipientsPayload(BulkWhatsappBatch $batch): array
    {
        return $batch->recipients()
            ->orderBy('id')
            ->get(['id', 'name', 'phone', 'stage_name', 'pipeline_name', 'status', 'error'])
            ->map(fn ($r) => [
                'id'            => $r->id,
                'name'          => $r->name,
                'phone'         => $r->phone,
                'stage_name'    => $r->stage_name,
                'pipeline_name' => $r->pipeline_name,
                'status'        => $r->status,
                'error'         => $r->error,
            ])->all();
    }

    /**
     * Extract the body component's text from MSG91 template components, for the
     * composer preview. Returns null when there is no text body.
     */
    private function whatsappBodyText(array $components): ?string
    {
        foreach ($components as $c) {
            if (strtolower($c['type'] ?? '') === 'body') {
                return $c['text'] ?? null;
            }
        }
        return null;
    }

    /* ===================== Bulk Email ===================== */
    /*
     * Mirrors the Bulk SMS/WhatsApp pipeline (batch + per-recipient rows +
     * queued send jobs + polling + retry/resend), but recipients are gathered
     * by EMAIL and the template is an EmailMarketingTemplate whose content lives
     * on a connected website — so there is no message body or variable-mapping
     * step. Sending posts {template_id, email} to the website's send API via
     * SendBulkEmailJob (same transport as the stage-change email jobs).
     */

    /**
     * Bulk Email composer screen: source/stage picker + email template select.
     */
    public function email()
    {
        $this->authorizePermission('bulk_email.view');

        $adminId = $this->adminId();

        $salesPipelines = Pipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        $dataSources = DataSourcePipeline::with('stages')
            ->where('admin_id', $adminId)
            ->get();

        // Only templates tied to a connected website can actually be sent
        // (the send API is derived from the website URL), so scope to those.
        $emailTemplates = EmailMarketingTemplate::with('connectWebsite')
            ->whereHas('connectWebsite')
            ->where('admin_id', $adminId)
            ->orderBy('name')
            ->get();

        $hasEmailTemplate = $emailTemplates->isNotEmpty();

        // Recent batches so the queue survives page refreshes: the newest is
        // auto-restored on load (and polling resumes if it is still sending).
        $recentBatches = BulkEmailBatch::with('template')
            ->where('admin_id', $adminId)
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn ($b) => [
                'id'           => $b->id,
                'name'         => $b->name,
                'status'       => $b->status,
                'source_type'  => $b->source_type,
                'template'     => $b->template?->name,
                'total_count'  => $b->total_count,
                'sent_count'   => $b->sent_count,
                'failed_count' => $b->failed_count,
                'created_at'   => optional($b->created_at)->diffForHumans(),
            ])->values();

        // Options for the "Refine audience" filters (shared with Bulk SMS/WhatsApp).
        $filterOptions = $this->audienceFilterOptions($adminId);

        return view('admin.bulk_action.email', compact(
            'salesPipelines',
            'dataSources',
            'emailTemplates',
            'hasEmailTemplate',
            'recentBatches',
            'filterOptions'
        ));
    }

    /**
     * Deduplicated recipient count for the selected stages (no persistence).
     * Powers the "Recipients selected" estimate — gathers by email address.
     */
    public function emailPreview(Request $request)
    {
        $this->authorizePermission('bulk_email.view');

        $data = $request->validate([
            'source_type' => 'required|in:sales,datasource',
            'stage_ids'   => 'required|array|min:1',
            'stage_ids.*' => 'integer',
            'filters'     => 'nullable|array',
        ]);

        $recipients = $this->gatherEmailRecipients(
            $data['source_type'],
            $data['stage_ids'],
            $this->sanitizeContactFilters($data['filters'] ?? [])
        );

        return response()->json([
            'count' => count($recipients),
        ]);
    }

    /**
     * Build a sending queue: create the batch and its recipient rows.
     */
    public function emailStore(Request $request)
    {
        $this->authorizePermission('bulk_email.create');

        $adminId = $this->adminId();

        $data = $request->validate([
            'source_type'       => 'required|in:sales,datasource',
            'stage_ids'         => 'required|array|min:1',
            'stage_ids.*'       => 'integer',
            'email_template_id' => 'required|integer',
            'filters'           => 'nullable|array',
            'queue_name'        => 'nullable|string|max:255',
        ]);

        $template = EmailMarketingTemplate::where('admin_id', $adminId)->find($data['email_template_id']);
        if (!$template) {
            return response()->json(['message' => 'Selected email template was not found.'], 422);
        }

        $filters    = $this->sanitizeContactFilters($data['filters'] ?? []);
        $recipients = $this->gatherEmailRecipients($data['source_type'], $data['stage_ids'], $filters);

        if (empty($recipients)) {
            return response()->json([
                'message' => 'No contacts with an email address were found in the selected stages.',
            ], 422);
        }

        $queueName = trim((string) ($data['queue_name'] ?? ''));

        $batch = DB::transaction(function () use ($adminId, $data, $template, $recipients, $filters, $queueName) {
            $batch = BulkEmailBatch::create([
                'admin_id'                    => $adminId,
                'created_by'                  => auth()->id(),
                'name'                        => $queueName !== '' ? $queueName : null,
                'source_type'                 => $data['source_type'],
                'email_marketing_template_id' => $template->id,
                'status'                      => 'draft',
                'total_count'                 => count($recipients),
                'sent_count'                  => 0,
                'failed_count'                => 0,
                'stages'                      => $this->stageSnapshot($recipients),
                'filters'                     => !empty($filters) ? $filters : null,
            ]);

            $now  = now();
            $rows = array_map(function ($r) use ($batch, $now) {
                return [
                    'bulk_email_batch_id' => $batch->id,
                    'contact_id'          => $r['contact_id'],
                    'lead_id'             => $r['lead_id'],
                    'name'                => $r['name'],
                    'email'               => $r['email'],
                    'stage_id'            => $r['stage_id'],
                    'stage_name'          => $r['stage_name'],
                    'pipeline_id'         => $r['pipeline_id'],
                    'pipeline_name'       => $r['pipeline_name'],
                    'status'              => 'pending',
                    'attempts'            => 0,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ];
            }, $recipients);

            foreach (array_chunk($rows, 500) as $chunk) {
                BulkEmailRecipient::insert($chunk);
            }

            return $batch;
        });

        return response()->json([
            'batch'      => $this->emailBatchPayload($batch->fresh()),
            'recipients' => $this->emailRecipientsPayload($batch),
        ]);
    }

    /**
     * Dispatch send jobs for every pending recipient in the batch.
     */
    public function emailStart(BulkEmailBatch $batch)
    {
        $this->authorizePermission('bulk_email.create');
        $this->guardEmailBatch($batch);

        $target = $this->resolveEmailTarget($batch);
        if ($target instanceof \Illuminate\Http\JsonResponse) {
            return $target;
        }
        [$baseUrl] = $target;

        $pending = $batch->recipients()->where('status', 'pending')->pluck('id');
        if ($pending->isEmpty()) {
            return response()->json(['message' => 'Nothing to send — no queued recipients.'], 422);
        }

        $batch->update([
            'status'     => 'queued',
            'started_at' => $batch->started_at ?? now(),
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $pending, fn (int $id) => new SendBulkEmailJob($id, $baseUrl), auth()->id());

        return response()->json(['ok' => true, 'queued' => $pending->count()]);
    }

    /**
     * Live status for polling: counts + per-recipient state.
     */
    public function emailStatus(BulkEmailBatch $batch)
    {
        $this->authorizePermission('bulk_email.view');
        $this->guardEmailBatch($batch);

        return response()->json([
            'batch'      => $this->emailBatchPayload($batch),
            'recipients' => $this->emailRecipientsPayload($batch),
        ]);
    }

    /**
     * Retry a single failed recipient.
     */
    public function emailRetryRecipient(BulkEmailBatch $batch, BulkEmailRecipient $recipient)
    {
        $this->authorizePermission('bulk_email.create');
        $this->guardEmailBatch($batch);

        if ((int) $recipient->bulk_email_batch_id !== (int) $batch->id) {
            abort(404);
        }
        if ($recipient->status !== 'failed') {
            return response()->json(['message' => 'Only failed recipients can be retried.'], 422);
        }

        $target = $this->resolveEmailTarget($batch);
        if ($target instanceof \Illuminate\Http\JsonResponse) {
            return $target;
        }
        [$baseUrl] = $target;

        $recipient->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        SendBulkEmailJob::dispatch($recipient->id, $baseUrl);

        return response()->json(['ok' => true]);
    }

    /**
     * Retry all failed recipients in the batch.
     */
    public function emailRetryFailed(BulkEmailBatch $batch)
    {
        $this->authorizePermission('bulk_email.create');
        $this->guardEmailBatch($batch);

        $target = $this->resolveEmailTarget($batch);
        if ($target instanceof \Illuminate\Http\JsonResponse) {
            return $target;
        }
        [$baseUrl] = $target;

        $failedIds = $batch->recipients()->where('status', 'failed')->pluck('id');
        if ($failedIds->isEmpty()) {
            return response()->json(['message' => 'No failed recipients to retry.'], 422);
        }

        $batch->recipients()->whereIn('id', $failedIds)->update(['status' => 'pending', 'error' => null]);
        $batch->update(['status' => 'processing']);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $failedIds, fn (int $id) => new SendBulkEmailJob($id, $baseUrl), auth()->id());

        return response()->json(['ok' => true, 'queued' => $failedIds->count()]);
    }

    /**
     * Resend the whole batch: reset every recipient back to pending and
     * dispatch send jobs again.
     */
    public function emailResend(BulkEmailBatch $batch)
    {
        $this->authorizePermission('bulk_email.create');
        $this->guardEmailBatch($batch);

        $target = $this->resolveEmailTarget($batch);
        if ($target instanceof \Illuminate\Http\JsonResponse) {
            return $target;
        }
        [$baseUrl] = $target;

        $ids = $batch->recipients()->pluck('id');
        if ($ids->isEmpty()) {
            return response()->json(['message' => 'This batch has no recipients to resend.'], 422);
        }

        $batch->recipients()->update(['status' => 'pending', 'error' => null, 'sent_at' => null]);
        $batch->update([
            'status'       => 'queued',
            'sent_count'   => 0,
            'failed_count' => 0,
            'started_at'   => now(),
            'completed_at' => null,
        ]);

        // One job per recipient, or one bulk lane job when bulk_lane.bulk_messages is on (bulk gate).
        \App\BulkGate\Bulk\Routed\CampaignSend::queue($this->adminId(), $ids, fn (int $id) => new SendBulkEmailJob($id, $baseUrl), auth()->id());

        return response()->json(['ok' => true, 'queued' => $ids->count()]);
    }

    /**
     * Clear (delete) a batch and its recipient rows. Any send jobs still
     * referencing deleted recipients simply no-op when they run.
     */
    public function emailDestroy(BulkEmailBatch $batch)
    {
        $this->authorizePermission('bulk_email.delete');
        $this->guardEmailBatch($batch);

        $batch->delete(); // recipients cascade via FK

        return response()->json(['ok' => true]);
    }

    /* --- Bulk Email helpers --- */

    private function guardEmailBatch(BulkEmailBatch $batch): void
    {
        if ((int) $batch->admin_id !== $this->adminId()) {
            abort(403);
        }
    }

    /**
     * Resolve the send API base URL from this batch's template's connected
     * website. Returns [baseUrl] or a JSON 422 if unavailable.
     */
    private function resolveEmailTarget(BulkEmailBatch $batch)
    {
        $template = $batch->email_marketing_template_id
            ? EmailMarketingTemplate::with('connectWebsite')->find($batch->email_marketing_template_id)
            : null;

        if (!$template) {
            return response()->json(['message' => 'The batch template no longer exists.'], 422);
        }
        if (empty($template->external_id)) {
            return response()->json(['message' => 'The selected template has no external ID configured.'], 422);
        }

        $url = $template->connectWebsite->url ?? '';
        if ($url === '') {
            return response()->json([
                'message' => 'The template is not linked to a connected website with a URL.',
            ], 422);
        }

        $baseUrl = str_contains($url, '/api') ? explode('/api', $url)[0] : rtrim($url, '/');

        return [$baseUrl];
    }

    private function emailBatchPayload(BulkEmailBatch $batch): array
    {
        return [
            'id'           => $batch->id,
            'name'         => $batch->name,
            'status'       => $batch->status,
            'total_count'  => $batch->total_count,
            'sent_count'   => $batch->sent_count,
            'failed_count' => $batch->failed_count,
        ];
    }

    private function emailRecipientsPayload(BulkEmailBatch $batch): array
    {
        return $batch->recipients()
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'stage_name', 'pipeline_name', 'status', 'error'])
            ->map(fn ($r) => [
                'id'            => $r->id,
                'name'          => $r->name,
                'email'         => $r->email,
                'stage_name'    => $r->stage_name,
                'pipeline_name' => $r->pipeline_name,
                'status'        => $r->status,
                'error'         => $r->error,
            ])->all();
    }

    /**
     * Collect recipients for the given source type and stage ids, gathering
     * EMAIL addresses. Mirrors gatherRecipients() but keyed on email instead of
     * phone — every lead/contact-email combination becomes its own recipient.
     * All queries are scoped to the current admin.
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherEmailRecipients(string $sourceType, array $stageIds, array $filters = []): array
    {
        $adminId = $this->adminId();
        $out     = [];

        $push = function (array $row) use (&$out) {
            $email = trim((string) ($row['email'] ?? ''));
            if ($email === '') {
                return; // only rows with an email address can be mailed
            }
            $out[] = $row;
        };

        if ($sourceType === 'sales') {
            // Expand any selected master stage to its linked child stages, so a
            // master-pipeline selection also matches the child-pipeline leads
            // shown under it (mirrors gatherRecipients()).
            $childStageIds = PiplelineStages::whereIn('master_stage_id', $stageIds)
                ->pluck('id')
                ->all();

            $allStageIds = array_values(array_unique(array_merge($stageIds, $childStageIds)));

            $leads = Lead::where('admin_id', $adminId)
                ->whereIn('stage_id', $allStageIds)
                ->when(!empty($filters), fn ($q) => $q->whereHas('contact', fn ($c) => $this->applyContactFilters($c, $filters)))
                ->with(['contact.emails', 'pipeline', 'stage'])
                ->get();

            foreach ($leads as $lead) {
                $contact = $lead->contact;
                if (!$contact) {
                    continue;
                }
                foreach ($contact->emails as $em) {
                    $push([
                        'contact_id'    => $contact->id,
                        'lead_id'       => $lead->id,
                        'name'          => $contact->name,
                        'email'         => $em->email,
                        'stage_id'      => $lead->stage_id,
                        'stage_name'    => $lead->stage?->name,
                        'pipeline_id'   => $lead->pipeline_id,
                        'pipeline_name' => $lead->pipeline?->name,
                    ]);
                }
            }
        } else {
            // Match the Data Source board: only unconverted contacts. Converted
            // contacts live in a sales pipeline and are reached via that source.
            $contacts = Contact::where('admin_id', $adminId)
                ->whereIn('datasource_stage_id', $stageIds)
                ->whereDoesntHave('leads')
                ->when(!empty($filters), fn ($q) => $this->applyContactFilters($q, $filters))
                ->with(['emails', 'datasourceStage.pipeline'])
                ->get();

            foreach ($contacts as $contact) {
                $stage = $contact->datasourceStage;
                foreach ($contact->emails as $em) {
                    $push([
                        'contact_id'    => $contact->id,
                        'lead_id'       => null,
                        'name'          => $contact->name,
                        'email'         => $em->email,
                        'stage_id'      => $contact->datasource_stage_id,
                        'stage_name'    => $stage?->name,
                        'pipeline_id'   => $stage?->datasource_pipeline_id,
                        'pipeline_name' => $stage?->pipeline?->name,
                    ]);
                }
            }
        }

        return $out;
    }

    /* ===================== Helpers ===================== */

    private function guardBatch(BulkSmsBatch $batch): void
    {
        if ((int) $batch->admin_id !== $this->adminId()) {
            abort(403);
        }
    }

    /**
     * Resolve the MSG91 auth key + sender id for this batch's template provider.
     * Returns [authKey, senderId] or a JSON 422 response if unavailable.
     */
    private function resolveProviderCreds(BulkSmsBatch $batch)
    {
        $template = $batch->sms_template_id ? SmsTemplate::find($batch->sms_template_id) : null;
        if (!$template) {
            return response()->json(['message' => 'The batch template no longer exists.'], 422);
        }

        $provider = SmsProvider::where('admin_id', $this->adminId())
            ->where('name', $template->provider)
            ->where('is_active', true)
            ->first();

        if (!$provider || empty($provider->api_secret)) {
            return response()->json([
                'message' => "No active SMS provider \"{$template->provider}\" with credentials is configured.",
            ], 422);
        }

        return [$provider->api_secret, $provider->sender_id ?? ''];
    }

    /**
     * Collect recipients for the given source type and stage ids. Every
     * lead-phone (sales) / contact-phone (data source) combination becomes its
     * own recipient — no phone deduplication — so the count matches the leads
     * in the selected stages. All queries are scoped to the current admin.
     *
     * @return array<int, array<string, mixed>>
     */
    private function gatherRecipients(string $sourceType, array $stageIds, array $filters = []): array
    {
        $adminId = $this->adminId();
        $out     = [];

        $push = function (array $row) use (&$out) {
            $phone = trim((string) ($row['phone'] ?? ''));
            if ($phone === '') {
                return; // only rows with a phone number can be texted
            }
            $out[] = $row;
        };

        if ($sourceType === 'sales') {
            // A selected stage may be a *master* stage (belonging to the master
            // pipeline). The master pipeline aggregates leads from every child
            // pipeline, where each child stage links back to a master stage via
            // master_stage_id. So expand any selected master stage to also
            // include its linked child stages — otherwise selecting the master
            // pipeline would only match leads sitting directly on it and miss
            // all the child-pipeline leads shown under it.
            $childStageIds = PiplelineStages::whereIn('master_stage_id', $stageIds)
                ->pluck('id')
                ->all();

            $allStageIds = array_values(array_unique(array_merge($stageIds, $childStageIds)));

            $leads = Lead::where('admin_id', $adminId)
                ->whereIn('stage_id', $allStageIds)
                ->when(!empty($filters), fn ($q) => $q->whereHas('contact', fn ($c) => $this->applyContactFilters($c, $filters)))
                ->with(['contact.phones', 'pipeline', 'stage'])
                ->get();

            foreach ($leads as $lead) {
                $contact = $lead->contact;
                if (!$contact) {
                    continue;
                }
                foreach ($contact->phones as $ph) {
                    $push([
                        'contact_id'    => $contact->id,
                        'lead_id'       => $lead->id,
                        'name'          => $contact->name,
                        'phone'         => $ph->phone,
                        'stage_id'      => $lead->stage_id,
                        'stage_name'    => $lead->stage?->name,
                        'pipeline_id'   => $lead->pipeline_id,
                        'pipeline_name' => $lead->pipeline?->name,
                    ]);
                }
            }
        } else {
            // Match the Data Source board, which only shows *unconverted*
            // contacts (whereDoesntHave('leads')). Contacts already converted to
            // a lead live in a sales pipeline and are reached via the Sales
            // Pipeline source — including them here would double-count/double-text.
            $contacts = Contact::where('admin_id', $adminId)
                ->whereIn('datasource_stage_id', $stageIds)
                ->whereDoesntHave('leads')
                ->when(!empty($filters), fn ($q) => $this->applyContactFilters($q, $filters))
                ->with(['phones', 'datasourceStage.pipeline'])
                ->get();

            foreach ($contacts as $contact) {
                $stage = $contact->datasourceStage;
                foreach ($contact->phones as $ph) {
                    $push([
                        'contact_id'    => $contact->id,
                        'lead_id'       => null,
                        'name'          => $contact->name,
                        'phone'         => $ph->phone,
                        'stage_id'      => $contact->datasource_stage_id,
                        'stage_name'    => $stage?->name,
                        'pipeline_id'   => $stage?->datasource_pipeline_id,
                        'pipeline_name' => $stage?->pipeline?->name,
                    ]);
                }
            }
        }

        return $out;
    }

    /**
     * Whitelist and trim the incoming audience filters so only known contact
     * attributes survive (protects the query builder from arbitrary keys) and
     * blank values are dropped.
     *
     * @return array<string, string>
     */
    private function sanitizeContactFilters(array $filters): array
    {
        $allowed = [
            'source_id', 'contact_type_id', 'transport_id', 'branding_id',
            'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination',
        ];

        $clean = [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $filters)) {
                continue;
            }
            $value = is_array($filters[$key]) ? '' : trim((string) $filters[$key]);
            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Apply the sanitized contact-attribute filters to a Contact query builder.
     * Used both directly (data-source contacts) and inside a lead's
     * whereHas('contact', …) (sales leads). Values are bound parameters and the
     * columns are a fixed set, so this is injection-safe.
     */
    private function applyContactFilters($query, array $filters): void
    {
        foreach (['source_id', 'contact_type_id', 'transport_id'] as $col) {
            if (!empty($filters[$col])) {
                $query->where($col, $filters[$col]);
            }
        }

        foreach (['city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination'] as $col) {
            if (!empty($filters[$col])) {
                $query->where($col, $filters[$col]);
            }
        }

        if (!empty($filters['branding_id'])) {
            $query->whereHas('brandings', fn ($b) => $b->where('brandings.id', $filters['branding_id']));
        }
    }

    /**
     * A compact snapshot of the distinct stages represented in the recipients,
     * stored on the batch for display/history.
     */
    private function stageSnapshot(array $recipients): array
    {
        $stages = [];
        foreach ($recipients as $r) {
            $id = $r['stage_id'];
            if ($id === null || isset($stages[$id])) {
                continue;
            }
            $stages[$id] = [
                'stage_id'      => $id,
                'stage_name'    => $r['stage_name'],
                'pipeline_id'   => $r['pipeline_id'],
                'pipeline_name' => $r['pipeline_name'],
            ];
        }
        return array_values($stages);
    }

    private function batchPayload(BulkSmsBatch $batch): array
    {
        return [
            'id'           => $batch->id,
            'name'         => $batch->name,
            'status'       => $batch->status,
            'total_count'  => $batch->total_count,
            'sent_count'   => $batch->sent_count,
            'failed_count' => $batch->failed_count,
        ];
    }

    private function recipientsPayload(BulkSmsBatch $batch): array
    {
        return $batch->recipients()
            ->orderBy('id')
            ->get(['id', 'name', 'phone', 'stage_name', 'pipeline_name', 'status', 'error'])
            ->map(fn ($r) => [
                'id'            => $r->id,
                'name'          => $r->name,
                'phone'         => $r->phone,
                'stage_name'    => $r->stage_name,
                'pipeline_name' => $r->pipeline_name,
                'status'        => $r->status,
                'error'         => $r->error,
            ])->all();
    }
}
