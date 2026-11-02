<?php

namespace App\Jobs;

use App\Models\Contact;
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

class SendDatasourceStageChangeWhatsappJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 10;

    public int $contactId;
    public int $templateId;
    public int $stepId;
    public string $authKey;
    public string $integratedNumber;

    public function __construct(int $contactId, int $templateId, int $stepId, string $authKey = '', string $integratedNumber = '')
    {
        $this->contactId         = $contactId;
        $this->templateId        = $templateId;
        $this->stepId            = $stepId;
        $this->authKey           = $authKey ?: config('services.msg91.authkey', '');
        $this->integratedNumber  = $integratedNumber ?: config('services.msg91.whatsapp_number', '');
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        Log::debug("SendDatasourceStageChangeWhatsappJob handle: authKey={$this->authKey}, integratedNumber={$this->integratedNumber}");
        $whatsapp = new WhatsappApiService($this->authKey, $this->integratedNumber);

        $contact = Contact::with(['datasourceStage.pipeline'])->find($this->contactId);
        if (!$contact) {
            Log::warning("SendDatasourceStageChangeWhatsappJob: Contact #{$this->contactId} not found.");
            return;
        }

        $template = WhatsappApiTemplate::find($this->templateId);
        if (!$template) {
            Log::error("SendDatasourceStageChangeWhatsappJob: WhatsApp template #{$this->templateId} not found.");
            return;
        }

        $step = StageChangeRuleStep::find($this->stepId);

        $phones = $contact->phones()->whereNull('company_id')->pluck('phone')->filter()->unique()->values()->all();
        if (empty($phones)) {
            Log::warning("SendDatasourceStageChangeWhatsappJob: No phones for Contact #{$this->contactId}.");
            return;
        }

        $crmData          = $this->buildCrmData($contact);
        $variableMappings = $step?->whatsapp_variable_mappings ?? [];
        $renderedBody     = $whatsapp->renderBody($template->template_components ?? [], $variableMappings, $crmData);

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

            WhatsappMessage::logOutbound([
                'admin_id'                 => $contact->admin_id,
                'contact_id'               => $contact->id,
                'phone'                    => $normalizedPhone,
                'source'                   => 'datasource_automation',
                'whatsapp_api_template_id' => $template->id,
                'template_name'            => $template->template_name,
                'body'                     => $renderedBody,
                'status'                   => $ok ? 'sent' : 'failed',
                'error'                    => $ok ? null : substr((string) ($result['body'] ?? ''), 0, 200),
                'provider_message_id'      => $this->extractRequestId($result),
            ]);
        }
    }

    /**
     * Pull MSG91's request_id so inbound replies can be linked to this message.
     */
    private function extractRequestId(array $result): ?string
    {
        $decoded = json_decode($result['body'] ?? '', true);
        return is_array($decoded) ? ($decoded['request_id'] ?? $decoded['data']['request_id'] ?? null) : null;
    }

    private function buildCrmData(Contact $contact): array
    {
        $email = $contact->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $contact->phones()->whereNull('company_id')->value('phone') ?? '';
        $stage = $contact->datasourceStage;

        return [
            'contact.name'  => $contact->name ?? '',
            'contact.email' => $email,
            'contact.phone' => $phone,
            'lead.title'    => '',
            'pipeline.name' => $stage?->pipeline?->name ?? '',
            'stage.name'    => $stage?->name ?? '',
            'date.today'    => now()->format('d M Y'),
        ];
    }
}
