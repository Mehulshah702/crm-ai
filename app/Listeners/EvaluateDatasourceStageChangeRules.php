<?php

namespace App\Listeners;

use App\Events\ContactDatasourceStageChanged;
use App\Models\StageChangeRule;
use App\Models\DataSourceStage;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Log;

class EvaluateDatasourceStageChangeRules
{
    public function handle(ContactDatasourceStageChanged $event): void
    {
        $contact = $event->contact;

        if (!$contact->datasource_stage_id) {
            return;
        }

        $dsStage = DataSourceStage::find($contact->datasource_stage_id);
        if (!$dsStage) {
            return;
        }

        $dsPipelineId = $dsStage->datasource_pipeline_id;
        $adminId = $contact->admin_id;

        Log::info("EvaluateDatasourceStageChangeRules: Contact #{$contact->id} | DSPipeline: {$dsPipelineId} | DSStage: {$contact->datasource_stage_id}");

        $rules = StageChangeRule::with('steps')
            ->where('status', 'active')
            ->where('admin_id', $adminId)
            ->where('trigger_pipeline_type', 'datasource')
            ->where('trigger_pipeline_id', $dsPipelineId)
            ->get();

        Log::info("EvaluateDatasourceStageChangeRules: Found {$rules->count()} active rule(s) for datasource pipeline #{$dsPipelineId}.");

        foreach ($rules as $rule) {
            $conditionMet = ($rule->trigger_stage_id == $contact->datasource_stage_id);

            Log::info("EvaluateDatasourceStageChangeRules: Rule \"{$rule->name}\" (ID:{$rule->id}) | trigger_stage_id={$rule->trigger_stage_id} vs contact.datasource_stage_id={$contact->datasource_stage_id} | conditionMet=" . ($conditionMet ? 'YES' : 'NO'));

            if (!$conditionMet) {
                continue;
            }

            $logs = [];
            $cumulativeDelayMinutes = 0;

            foreach ($rule->steps as $step) {
                $stepDelayMinutes = 0;
                if ($step->delay_unit !== 'instant' && $step->delay_value > 0) {
                    $stepDelayMinutes = match ($step->delay_unit) {
                        'minutes' => $step->delay_value,
                        'hours'   => $step->delay_value * 60,
                        'days'    => $step->delay_value * 60 * 24,
                        default   => 0,
                    };
                }

                $cumulativeDelayMinutes += $stepDelayMinutes;

                if ($step->action_type === 'email' && $rule->action_send_email && $step->email_template_id) {
                    if ($cumulativeDelayMinutes > 0) {
                        \App\Jobs\SendDatasourceStageChangeEmailJob::dispatch($contact->id, $step->email_template_id)
                            ->delay(now()->addMinutes($cumulativeDelayMinutes));
                        $logs[] = "Scheduled email template #{$step->email_template_id} after {$cumulativeDelayMinutes} minutes";
                    } else {
                        \App\Jobs\SendDatasourceStageChangeEmailJob::dispatchSync($contact->id, $step->email_template_id);
                        $logs[] = "Sent instant email template #{$step->email_template_id}";
                    }
                }

                if ($step->action_type === 'whatsapp' && $rule->action_whatsapp_api && $step->whatsapp_template_id) {
                    $whatsappAccount = WhatsAppAccount::where('admin_id', $adminId)
                        ->where('is_active', true)
                        ->first();

                    if (!$whatsappAccount) {
                        Log::warning("EvaluateDatasourceStageChangeRules: No active WhatsApp account found for admin {$adminId}");
                        $logs[] = "Skipped WhatsApp - no active account configured";
                    } else {
                        if ($cumulativeDelayMinutes > 0) {
                            \App\Jobs\SendDatasourceStageChangeWhatsappJob::dispatch(
                                $contact->id,
                                $step->whatsapp_template_id,
                                $step->id,
                                $whatsappAccount->auth_key,
                                $whatsappAccount->integrated_number
                            )->delay(now()->addMinutes($cumulativeDelayMinutes));
                            $logs[] = "Scheduled WhatsApp template #{$step->whatsapp_template_id} after {$cumulativeDelayMinutes} minutes";
                        } else {
                            \App\Jobs\SendDatasourceStageChangeWhatsappJob::dispatchSync(
                                $contact->id,
                                $step->whatsapp_template_id,
                                $step->id,
                                $whatsappAccount->auth_key,
                                $whatsappAccount->integrated_number
                            );
                            $logs[] = "Sent instant WhatsApp template #{$step->whatsapp_template_id}";
                        }
                    }
                }

                if ($step->action_type === 'sms' && $rule->action_sms && $step->sms_template_id) {
                    $smsTemplate = \App\Models\SmsTemplate::find($step->sms_template_id);

                    if (!$smsTemplate) {
                        Log::error("EvaluateDatasourceStageChangeRules: SMS template #{$step->sms_template_id} not found.");
                        $logs[] = "Skipped SMS - template #{$step->sms_template_id} not found";
                    } else {
                        $smsProvider = \App\Models\SmsProvider::where('admin_id', $adminId)
                            ->where('name', $smsTemplate->provider)
                            ->where('is_active', true)
                            ->first();

                        if (!$smsProvider || empty($smsProvider->api_secret)) {
                            Log::warning("EvaluateDatasourceStageChangeRules: No active SMS provider \"{$smsTemplate->provider}\" with credentials for admin {$adminId}");
                            $logs[] = "Skipped SMS - provider \"{$smsTemplate->provider}\" not configured";
                        } else {
                            if ($cumulativeDelayMinutes > 0) {
                                \App\Jobs\SendDatasourceStageChangeSmsJob::dispatch(
                                    $contact->id,
                                    $step->sms_template_id,
                                    $step->id,
                                    $smsProvider->api_secret,
                                    $smsProvider->sender_id ?? ''
                                )->delay(now()->addMinutes($cumulativeDelayMinutes));
                                $logs[] = "Scheduled SMS template #{$step->sms_template_id} after {$cumulativeDelayMinutes} minutes";
                            } else {
                                \App\Jobs\SendDatasourceStageChangeSmsJob::dispatchSync(
                                    $contact->id,
                                    $step->sms_template_id,
                                    $step->id,
                                    $smsProvider->api_secret,
                                    $smsProvider->sender_id ?? ''
                                );
                                $logs[] = "Sent instant SMS template #{$step->sms_template_id}";
                            }
                        }
                    }
                }
            }

            if ($rule->action_delete_contact) {
                $contact->delete();
                $logs[] = "Contact deleted.";
            }

            if (!empty($logs)) {
                Log::info("EvaluateDatasourceStageChangeRules: Rule \"{$rule->name}\" actions: " . implode(', ', $logs));
            }
        }
    }
}
