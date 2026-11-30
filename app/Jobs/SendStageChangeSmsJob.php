<?php

namespace App\Jobs;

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

class SendStageChangeSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 10;

    public int $leadId;
    public int $smsTemplateId;
    public int $stepId;
    public string $authKey;
    public string $senderId;

    public function __construct(int $leadId, int $smsTemplateId, int $stepId, string $authKey = '', string $senderId = '')
    {
        $this->leadId        = $leadId;
        $this->smsTemplateId = $smsTemplateId;
        $this->stepId        = $stepId;
        $this->authKey       = $authKey ?: config('services.msg91.authkey', '');
        $this->senderId      = $senderId ?: config('services.msg91.sms_sender', '');
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $lead = Lead::with(['contact', 'assignee', 'source', 'stage', 'pipeline'])->find($this->leadId);
        if (!$lead) {
            Log::warning("SendStageChangeSmsJob: Lead #{$this->leadId} not found.");
            return;
        }
        if (!$lead->contact_id) {
            Log::warning("SendStageChangeSmsJob: Lead #{$this->leadId} has no contact.");
            return;
        }

        $template = SmsTemplate::find($this->smsTemplateId);
        if (!$template) {
            Log::error("SendStageChangeSmsJob: SMS template #{$this->smsTemplateId} not found.");
            return;
        }
        if (empty($template->template_id)) {
            Log::warning("SendStageChangeSmsJob: SMS template #{$template->id} has no provider Template ID configured.");
            return;
        }

        $phones = $lead->contact->phones()->whereNull('company_id')->pluck('phone')->filter()->unique()->values()->all();
        if (empty($phones)) {
            Log::warning("SendStageChangeSmsJob: No phones for Contact #{$lead->contact_id}.");
            return;
        }

        $sms = new SmsService($this->authKey, $this->senderId);

        $crmData   = $this->buildCrmData($lead);
        $variables = $sms->buildVariablesFromMessage($template->message ?? '', $crmData);

        $successCount = 0;

        foreach ($phones as $phone) {
            $result = $sms->sendFlow($sms->normalizePhone($phone), $template->template_id, $variables);
            if ($result['ok'] ?? false) {
                $successCount++;
            }
        }

        if ($successCount > 0) {
            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $lead->assigned_to,
                'action'      => 'SMS Sent (Stage Rule)',
                'description' => "Successfully dispatched SMS template \"{$template->name}\" to {$successCount} number(s).",
            ]);
        }
    }

    /**
     * Build the CRM data map keyed by the variable keys used in SMS templates
     * (see SmsTemplateController::leadVariables() / contactVariables()).
     */
    public static function buildCrmData(Lead $lead): array
    {
        $contact = $lead->contact;
        $email   = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone   = $contact?->phones()->whereNull('company_id')->value('phone') ?? '';

        return [
            // Lead
            'lead_title'      => $lead->title ?? '',
            'lead_value'      => $lead->value ?? '',
            'lead_status'     => $lead->status ?? '',
            'lead_priority'   => $lead->priority ?? '',
            'lead_source'     => $lead->source?->name ?? '',
            'pipeline_name'   => $lead->pipeline?->name ?? '',
            'stage_name'      => $lead->stage?->name ?? '',
            'assigned_to'     => $lead->assignee?->name ?? '',
            'created_at'      => optional($lead->created_at)->format('d M Y') ?? '',

            // Contact
            'contact_name'    => $contact?->name ?? '',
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
