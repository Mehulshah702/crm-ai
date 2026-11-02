<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\SmsTemplate;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendDatasourceStageChangeSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 10;

    public int $contactId;
    public int $smsTemplateId;
    public int $stepId;
    public string $authKey;
    public string $senderId;

    public function __construct(int $contactId, int $smsTemplateId, int $stepId, string $authKey = '', string $senderId = '')
    {
        $this->contactId     = $contactId;
        $this->smsTemplateId = $smsTemplateId;
        $this->stepId        = $stepId;
        $this->authKey       = $authKey ?: config('services.msg91.authkey', '');
        $this->senderId      = $senderId ?: config('services.msg91.sms_sender', '');
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $contact = Contact::with(['datasourceStage.pipeline', 'source'])->find($this->contactId);
        if (!$contact) {
            Log::warning("SendDatasourceStageChangeSmsJob: Contact #{$this->contactId} not found.");
            return;
        }

        $template = SmsTemplate::find($this->smsTemplateId);
        if (!$template) {
            Log::error("SendDatasourceStageChangeSmsJob: SMS template #{$this->smsTemplateId} not found.");
            return;
        }
        if (empty($template->template_id)) {
            Log::warning("SendDatasourceStageChangeSmsJob: SMS template #{$template->id} has no provider Template ID configured.");
            return;
        }

        $phones = $contact->phones()->whereNull('company_id')->pluck('phone')->filter()->unique()->values()->all();
        if (empty($phones)) {
            Log::warning("SendDatasourceStageChangeSmsJob: No phones for Contact #{$this->contactId}.");
            return;
        }

        $sms = new SmsService($this->authKey, $this->senderId);

        $crmData   = $this->buildCrmData($contact);
        $variables = $sms->buildVariablesFromMessage($template->message ?? '', $crmData);

        foreach ($phones as $phone) {
            $sms->sendFlow($sms->normalizePhone($phone), $template->template_id, $variables);
        }
    }

    private function buildCrmData(Contact $contact): array
    {
        $email = $contact->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $contact->phones()->whereNull('company_id')->value('phone') ?? '';
        $stage = $contact->datasourceStage;

        return [
            // Lead fields don't apply to a datasource contact
            'lead_title'      => '',
            'lead_value'      => '',
            'lead_status'     => '',
            'lead_priority'   => '',
            'lead_source'     => '',
            'pipeline_name'   => $stage?->pipeline?->name ?? '',
            'stage_name'      => $stage?->name ?? '',
            'assigned_to'     => '',
            'created_at'      => optional($contact->created_at)->format('d M Y') ?? '',

            // Contact
            'contact_name'    => $contact->name ?? '',
            'contact_phone'   => $phone,
            'contact_email'   => $email,
            'contact_address' => $contact->address ?? '',
            'contact_city'    => $contact->city ?? '',
            'contact_taluka'  => $contact->taluka ?? '',
            'contact_district'=> $contact->district ?? '',
            'contact_state'   => $contact->state ?? '',
            'contact_country' => $contact->country ?? '',
            'contact_zip'     => $contact->zip_code ?? '',
            'contact_pan'     => $contact->pan_no ?? '',
            'contact_source'  => $contact->source?->name ?? '',
        ];
    }
}
