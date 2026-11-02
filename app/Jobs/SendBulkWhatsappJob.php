<?php

namespace App\Jobs;

use App\Models\BulkWhatsappBatch;
use App\Models\BulkWhatsappRecipient;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappMessage;
use App\Services\WhatsappApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendBulkWhatsappJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $backoff = 10;

    public int $recipientId;
    public string $authKey;
    public string $integratedNumber;

    public function __construct(int $recipientId, string $authKey = '', string $integratedNumber = '')
    {
        $this->recipientId      = $recipientId;
        $this->authKey          = $authKey ?: config('services.msg91.authkey', '');
        $this->integratedNumber = $integratedNumber ?: config('services.msg91.whatsapp_number', '');
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $recipient = BulkWhatsappRecipient::with('batch')->find($this->recipientId);
        if (!$recipient) {
            Log::warning("SendBulkWhatsappJob: Recipient #{$this->recipientId} not found.");
            return;
        }

        // Guard against double-sends: only process rows that are queued.
        if ($recipient->status !== 'pending') {
            return;
        }

        $batch = $recipient->batch;
        if (!$batch) {
            return;
        }

        $recipient->update(['status' => 'sending', 'attempts' => $recipient->attempts + 1]);

        $template = $batch->whatsapp_api_template_id
            ? WhatsappApiTemplate::find($batch->whatsapp_api_template_id)
            : null;

        if (!$template) {
            $this->markFailed($recipient, 'WhatsApp template not found.');
            return;
        }
        if (empty($template->template_name)) {
            $this->markFailed($recipient, 'Template has no MSG91 template name configured.');
            return;
        }
        if (empty($recipient->phone)) {
            $this->markFailed($recipient, 'No phone number.');
            return;
        }

        $whatsapp         = new WhatsappApiService($this->authKey, $this->integratedNumber);
        $crmData          = $this->buildCrmData($recipient);
        $variableMappings = $batch->variable_mappings ?? [];

        $normalizedPhone = $whatsapp->normalizePhone($recipient->phone);

        $result = $whatsapp->sendTemplate(
            $normalizedPhone,
            $template->template_name,
            $template->namespace,
            $variableMappings,
            $crmData,
            $batch->headerMedia()
        );

        $ok = $result['ok'] ?? false;

        if ($ok) {
            $recipient->update([
                'status'  => 'sent',
                'error'   => null,
                'sent_at' => now(),
            ]);
        } else {
            $this->markFailed($recipient, $this->extractError($result));
        }

        // Persist the message so it shows in the lead's WhatsApp timeline.
        WhatsappMessage::logOutbound([
            'admin_id'                 => $batch->admin_id,
            'lead_id'                  => $recipient->lead_id,
            'contact_id'               => $recipient->contact_id,
            'phone'                    => $normalizedPhone,
            'source'                   => 'bulk',
            'whatsapp_api_template_id' => $template->id,
            'template_name'            => $template->template_name,
            'body'                     => $whatsapp->renderBody($template->template_components ?? [], $variableMappings, $crmData),
            'status'                   => $ok ? 'sent' : 'failed',
            'error'                    => $ok ? null : $this->extractError($result),
            'provider_message_id'      => $this->extractMessageId($result),
        ]);

        if ($ok) {
            $this->logToLeadTimeline($recipient, $batch, $template);
        }

        $batch->refreshCounts();
    }

    /**
     * Record a timeline entry on the lead so bulk sends show up in the lead
     * history feed. Only applies to pipeline-sourced recipients tied to a lead;
     * data-source recipients have no lead timeline to appear in.
     */
    private function logToLeadTimeline(BulkWhatsappRecipient $recipient, BulkWhatsappBatch $batch, WhatsappApiTemplate $template): void
    {
        if (!$recipient->lead_id) {
            return;
        }

        $batchLabel   = $batch->name ? " \"{$batch->name}\"" : '';
        $templateName = $template->name ?: $template->template_name;

        LeadHistory::create([
            'lead_id'     => $recipient->lead_id,
            'user_id'     => $batch->created_by,
            'action'      => 'WhatsApp Sent (Bulk)',
            'description' => "Sent Bulk WhatsApp{$batchLabel} using template \"{$templateName}\".",
        ]);
    }

    /**
     * If the job blows up unexpectedly (exhausted retries), record the failure
     * so the recipient doesn't get stuck in "sending".
     */
    public function failed(\Throwable $e): void
    {
        $recipient = BulkWhatsappRecipient::with('batch')->find($this->recipientId);
        if ($recipient && in_array($recipient->status, ['pending', 'sending'], true)) {
            $recipient->update([
                'status' => 'failed',
                'error'  => 'Job failed: ' . $e->getMessage(),
            ]);
            $recipient->batch?->refreshCounts();
        }
    }

    private function markFailed(BulkWhatsappRecipient $recipient, string $error): void
    {
        $recipient->update(['status' => 'failed', 'error' => $error]);
        $recipient->batch?->refreshCounts();
    }

    private function extractError(array $result): string
    {
        $body = $result['body'] ?? '';
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            return (string) ($decoded['message'] ?? $decoded['error'] ?? substr($body, 0, 200));
        }
        return $body !== '' ? substr($body, 0, 200) : 'Send failed.';
    }

    /**
     * Best-effort pull of the MSG91 request/message id from the send response,
     * for later correlation with delivery/read status callbacks.
     */
    private function extractMessageId(array $result): ?string
    {
        $decoded = json_decode($result['body'] ?? '', true);
        if (!is_array($decoded)) return null;

        return $decoded['request_id']
            ?? $decoded['data']['request_id']
            ?? $decoded['messageId']
            ?? $decoded['data']['messageId']
            ?? null;
    }

    /**
     * Build the placeholder data map with the dotted keys used by the WhatsApp
     * variable mappings (contact.name, lead.title, …). Lead-based recipients
     * (sales pipeline) get lead + contact fields; data-source recipients get
     * contact-only data. Keys match the composer's CRM_FIELDS list and
     * SendStageChangeWhatsappJob::buildCrmData().
     */
    private function buildCrmData(BulkWhatsappRecipient $recipient): array
    {
        $lead    = $recipient->lead_id ? Lead::with(['contact', 'stage', 'pipeline'])->find($recipient->lead_id) : null;
        $contact = $lead?->contact ?: ($recipient->contact_id ? Contact::find($recipient->contact_id) : null);

        $email = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $recipient->phone ?: ($contact?->phones()->whereNull('company_id')->value('phone') ?? '');

        return [
            'contact.name'  => $contact?->name ?? $recipient->name ?? '',
            'contact.phone' => $phone,
            'contact.email' => $email,
            'lead.title'    => $lead?->title ?? '',
            'lead.value'    => $lead?->value ?? '',
            'lead.status'   => $lead?->status ?? '',
            'pipeline.name' => $lead?->pipeline?->name ?? $recipient->pipeline_name ?? '',
            'stage.name'    => $lead?->stage?->name ?? $recipient->stage_name ?? '',
            'date.today'    => now()->format('d M Y'),
        ];
    }
}
