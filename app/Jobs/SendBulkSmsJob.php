<?php

namespace App\Jobs;

use App\Models\BulkSmsBatch;
use App\Models\BulkSmsRecipient;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\SmsTemplate;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendBulkSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $backoff = 10;

    public int $recipientId;
    public string $authKey;
    public string $senderId;

    public function __construct(int $recipientId, string $authKey = '', string $senderId = '')
    {
        $this->recipientId = $recipientId;
        $this->authKey     = $authKey ?: config('services.msg91.authkey', '');
        $this->senderId    = $senderId ?: config('services.msg91.sms_sender', '');
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $recipient = BulkSmsRecipient::with('batch')->find($this->recipientId);
        if (!$recipient) {
            Log::warning("SendBulkSmsJob: Recipient #{$this->recipientId} not found.");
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

        $template = $batch->sms_template_id ? SmsTemplate::find($batch->sms_template_id) : null;

        if (!$template) {
            $this->markFailed($recipient, 'SMS template not found.');
            return;
        }
        if (empty($template->template_id)) {
            $this->markFailed($recipient, 'Template has no provider Template ID configured.');
            return;
        }
        if (empty($recipient->phone)) {
            $this->markFailed($recipient, 'No phone number.');
            return;
        }

        $sms       = new SmsService($this->authKey, $this->senderId);
        $crmData   = $this->buildCrmData($recipient);
        $variables = $sms->buildVariablesFromMessage($template->message ?? '', $crmData);

        $result = $sms->sendFlow($sms->normalizePhone($recipient->phone), $template->template_id, $variables);

        if ($result['ok'] ?? false) {
            $recipient->update([
                'status'  => 'sent',
                'error'   => null,
                'sent_at' => now(),
            ]);
            $this->logToLeadTimeline($recipient, $batch, $template);
        } else {
            $this->markFailed($recipient, $this->extractError($result));
        }

        $batch->refreshCounts();
    }

    /**
     * Record a timeline entry on the lead so bulk sends show up in the lead
     * history feed. Only applies to pipeline-sourced recipients tied to a lead;
     * data-source recipients have no lead timeline to appear in.
     */
    private function logToLeadTimeline(BulkSmsRecipient $recipient, BulkSmsBatch $batch, SmsTemplate $template): void
    {
        if (!$recipient->lead_id) {
            return;
        }

        $batchLabel = $batch->name ? " \"{$batch->name}\"" : '';

        LeadHistory::create([
            'lead_id'     => $recipient->lead_id,
            'user_id'     => $batch->created_by,
            'action'      => 'SMS Sent (Bulk)',
            'description' => "Sent Bulk SMS{$batchLabel} using template \"{$template->name}\".",
        ]);
    }

    /**
     * If the job blows up unexpectedly (exhausted retries), record the failure
     * so the recipient doesn't get stuck in "sending".
     */
    public function failed(\Throwable $e): void
    {
        $recipient = BulkSmsRecipient::with('batch')->find($this->recipientId);
        if ($recipient && in_array($recipient->status, ['pending', 'sending'], true)) {
            $recipient->update([
                'status' => 'failed',
                'error'  => 'Job failed: ' . $e->getMessage(),
            ]);
            $recipient->batch?->refreshCounts();
        }
    }

    private function markFailed(BulkSmsRecipient $recipient, string $error): void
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
     * Build the placeholder data map. Lead-based recipients (sales pipeline) get
     * full lead + contact fields; data-source recipients get contact-only data.
     * Keys match SmsTemplateController::leadVariables()/contactVariables().
     */
    private function buildCrmData(BulkSmsRecipient $recipient): array
    {
        $lead    = $recipient->lead_id ? Lead::with(['contact', 'assignee', 'source', 'stage', 'pipeline'])->find($recipient->lead_id) : null;
        $contact = $lead?->contact ?: ($recipient->contact_id ? Contact::with('source')->find($recipient->contact_id) : null);

        $email = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $recipient->phone ?: ($contact?->phones()->whereNull('company_id')->value('phone') ?? '');

        return [
            // Lead (empty for data-source recipients)
            'lead_title'      => $lead?->title ?? '',
            'lead_value'      => $lead?->value ?? '',
            'lead_status'     => $lead?->status ?? '',
            'lead_priority'   => $lead?->priority ?? '',
            'lead_source'     => $lead?->source?->name ?? '',
            'pipeline_name'   => $lead?->pipeline?->name ?? $recipient->pipeline_name ?? '',
            'stage_name'      => $lead?->stage?->name ?? $recipient->stage_name ?? '',
            'assigned_to'     => $lead?->assignee?->name ?? '',
            'created_at'      => optional($lead?->created_at)->format('d M Y') ?? '',

            // Contact
            'contact_name'    => $contact?->name ?? $recipient->name ?? '',
            'contact_phone'   => $phone,
            'contact_email'   => $email,
            'contact_address' => $contact?->address ?? '',
            'contact_city'    => $contact?->city ?? '',
            'contact_taluka'  => $contact?->taluka ?? '',
            'contact_district'=> $contact?->district ?? '',
            'contact_state'   => $contact?->state ?? '',
            'contact_country' => $contact?->country ?? '',
            'contact_zip'     => $contact?->zip_code ?? '',
            'contact_pan'     => $contact?->pan_no ?? '',
            'contact_source'  => $contact?->source?->name ?? '',
        ];
    }
}
