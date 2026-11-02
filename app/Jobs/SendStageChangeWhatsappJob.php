<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\StageChangeRuleStep;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappMessage;
use App\Services\WhatsappApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendStageChangeWhatsappJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 10;

    public int $leadId;
    public int $templateId;
    public int $stepId;
    public string $authKey;
    public string $integratedNumber;

    public function __construct(int $leadId, int $templateId, int $stepId, string $authKey = '', string $integratedNumber = '')
    {
        $this->leadId            = $leadId;
        $this->templateId        = $templateId;
        $this->stepId            = $stepId;
        $this->authKey           = $authKey ?: config('services.msg91.authkey', '');
        $this->integratedNumber  = $integratedNumber ?: config('services.msg91.whatsapp_number', '');
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        Log::debug("SendStageChangeWhatsappJob handle: authKey={$this->authKey}, integratedNumber={$this->integratedNumber}");
        $whatsapp = new WhatsappApiService($this->authKey, $this->integratedNumber);

        $lead = Lead::with(['contact', 'stage', 'pipeline'])->find($this->leadId);
        if (!$lead) {
            Log::warning("SendStageChangeWhatsappJob: Lead #{$this->leadId} not found.");
            return;
        }
        if (!$lead->contact_id) {
            Log::warning("SendStageChangeWhatsappJob: Lead #{$this->leadId} has no contact.");
            return;
        }

        $template = WhatsappApiTemplate::find($this->templateId);
        if (!$template) {
            Log::error("SendStageChangeWhatsappJob: WhatsApp template #{$this->templateId} not found.");
            return;
        }

        $step = StageChangeRuleStep::find($this->stepId);

        $phones = $lead->contact->phones()->whereNull('company_id')->pluck('phone')->filter()->unique()->values()->all();
        if (empty($phones)) {
            Log::warning("SendStageChangeWhatsappJob: No phones for Contact #{$lead->contact_id}.");
            return;
        }

        $crmData          = $this->buildCrmData($lead);
        $variableMappings = $step?->whatsapp_variable_mappings ?? [];
        $renderedBody     = $whatsapp->renderBody($template->template_components ?? [], $variableMappings, $crmData);

        $successCount = 0;

        foreach ($phones as $phone) {
            $normalizedPhone = $whatsapp->normalizePhone($phone);

            $result = $whatsapp->sendTemplate(
                $normalizedPhone,
                $template->template_name,
                $template->namespace,
                $variableMappings,
                $crmData,
                $step?->headerMedia() ?? []
            );

            $ok = $result['ok'] ?? false;
            if ($ok) {
                $successCount++;
            }

            WhatsappMessage::logOutbound([
                'admin_id'                 => $lead->admin_id,
                'lead_id'                  => $lead->id,
                'contact_id'               => $lead->contact_id,
                'phone'                    => $normalizedPhone,
                'source'                   => 'automation',
                'whatsapp_api_template_id' => $template->id,
                'template_name'            => $template->template_name,
                'body'                     => $renderedBody,
                'status'                   => $ok ? 'sent' : 'failed',
                'error'                    => $ok ? null : substr((string) ($result['body'] ?? ''), 0, 200),
                'provider_message_id'      => $this->extractRequestId($result),
            ]);
        }

        if ($successCount > 0) {
            $templateName = $template->name ?: $template->template_name;
            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $lead->assigned_to,
                'action'      => 'WhatsApp Sent (Stage Rule)',
                'description' => "Successfully dispatched WhatsApp template \"{$templateName}\" to {$successCount} number(s).",
            ]);
        }
    }

    /**
     * Pull MSG91's request_id from the send response so inbound replies (which
     * echo the same requestId) can be linked back to this exact message.
     */
    private function extractRequestId(array $result): ?string
    {
        $decoded = json_decode($result['body'] ?? '', true);
        return is_array($decoded) ? ($decoded['request_id'] ?? $decoded['data']['request_id'] ?? null) : null;
    }

    private function buildCrmData(Lead $lead): array
    {
        $contact = $lead->contact;
        $email   = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone   = $contact?->phones()->whereNull('company_id')->value('phone') ?? '';

        return [
            'contact.name'    => $contact?->name ?? '',
            'contact.email'   => $email,
            'contact.phone'   => $phone,
            'lead.title'      => $lead->title ?? '',
            'pipeline.name'   => $lead->pipeline?->name ?? '',
            'stage.name'      => $lead->stage?->name ?? '',
            'date.today'      => now()->format('d M Y'),
        ];
    }
}
