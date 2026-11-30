<?php

namespace App\Listeners;

use App\Events\LeadStageChanged;
use App\Models\StageChangeRule;
use App\Models\PiplelineStages;
use App\Models\Pipeline;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\LeadReminder;
use App\Models\Contact;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Log;

class EvaluateStageChangeRules
{
    /**
     * Rules that have already acted on a lead during the current chain of
     * stage changes, keyed "leadId:ruleId".
     *
     * A rule that moves a lead fires LeadStageChanged again, and this listener
     * runs again inside that dispatch. Without this, the same rule would see
     * the lead in its new stage, call its condition unmet and run its
     * fallback: "INITIAL CONTACT -> move to DATABASE, otherwise -> move to
     * CNR" landed every lead in CNR. Two rules moving a lead between each
     * other recursed until the request died. Each rule now acts on a lead at
     * most once per chain.
     *
     * Static because Laravel builds a fresh listener for every dispatch; the
     * depth counter clears it once the outermost dispatch has finished.
     */
    private static array $firedInChain = [];

    private static int $chainDepth = 0;

    protected function resolveTargetForLead(Lead $lead, int $targetPipelineId, int $targetStageId): array
    {
        $targetPipeline = Pipeline::find($targetPipelineId);
        if (! $targetPipeline) {
            return [$targetPipelineId, $targetStageId];
        }

        if (! $targetPipeline->is_master) {
            return [$targetPipelineId, $targetStageId];
        }

        if ((int) $lead->pipeline_id === (int) $targetPipelineId) {
            return [$targetPipelineId, $targetStageId];
        }

        $childStage = PiplelineStages::where('pipeline_id', $lead->pipeline_id)
            ->where('master_stage_id', $targetStageId)
            ->first();

        if ($childStage) {
            return [(int) $lead->pipeline_id, (int) $childStage->id];
        }

        return [$targetPipelineId, $targetStageId];
    }

    public function handle(LeadStageChanged $event): void
    {
        self::$chainDepth++;

        try {
            $this->evaluate($event->lead);
        } finally {
            if (--self::$chainDepth === 0) {
                self::$firedInChain = [];
            }
        }
    }

    private function evaluate(Lead $lead): void
    {
        Log::info("EvaluateStageChangeRules: Listener triggered for Lead #{$lead->id}");

        $adminId = $lead->admin_id;

        // The stage this event is about. A rule earlier in the loop may move
        // the lead on, but every rule here still answers "the lead entered
        // this stage", not wherever the lead has got to since.
        $enteredStageId = $lead->stage_id;
        $matchStageId = $lead->stage_id;
        $currentStage = PiplelineStages::find($lead->stage_id);
        if ($currentStage && $currentStage->master_stage_id) {
            $matchStageId = $currentStage->master_stage_id;
        }

        Log::info("EvaluateStageChangeRules: Lead #{$lead->id} | PipelineID: {$lead->pipeline_id} | StageID: {$lead->stage_id} | MatchStageID: {$matchStageId}");

        // Fetch active rules that apply to this pipeline (or all pipelines if trigger_pipeline_id is null)
        $rules = StageChangeRule::with('steps')
            ->where('status', 'active')
            ->where('admin_id', $adminId)
            ->where(function ($query) use ($lead) {
                $query->where('trigger_pipeline_id', $lead->pipeline_id)
                      ->orWhereNull('trigger_pipeline_id')
                      ->orWhereIn('trigger_pipeline_id', function ($subQuery) use ($lead) {
                          $subQuery->select('id')->from('pipelines')->where('is_master', true);
                      });
            })
            ->get();

        Log::info("EvaluateStageChangeRules: Found {$rules->count()} active rule(s) for pipeline trigger.");

        foreach ($rules as $rule) {
            // Check if the master pipeline rule is valid for this lead's child pipeline
            if ($rule->trigger_pipeline_id && $rule->trigger_pipeline_id != $lead->pipeline_id) {
                $triggerPipeline = Pipeline::find($rule->trigger_pipeline_id);
                if (!$triggerPipeline || !$triggerPipeline->is_master) {
                    continue;
                }
            }

            $chainKey = "{$lead->id}:{$rule->id}";
            if (isset(self::$firedInChain[$chainKey])) {
                Log::info("EvaluateStageChangeRules: Rule ID:{$rule->id} already acted on Lead #{$lead->id} in this chain of stage changes; skipped");
                continue;
            }

            Log::info("EvaluateStageChangeRules: Applying Rule \"{$rule->name}\" (ID:{$rule->id})");

            $conditionMet = ($rule->trigger_stage_id == $enteredStageId || $rule->trigger_stage_id == $matchStageId);
            Log::info("EvaluateStageChangeRules: Rule ID:{$rule->id} condition | rule.trigger_stage_id={$rule->trigger_stage_id} vs stage_id={$enteredStageId} / matchStageId={$matchStageId} | steps={$rule->steps->count()} | action_send_email=" . ($rule->action_send_email ? '1' : '0') . " | conditionMet=" . ($conditionMet ? 'YES' : 'NO'));

            if ($conditionMet) {
                // Before anything below can fire a nested LeadStageChanged.
                self::$firedInChain[$chainKey] = true;

                $updates = [];
                $logs = [];
                $stageChanged = false;

                // 1. Move Pipeline/Stage
                if ($rule->action_move_lead && $rule->action_move_pipeline_id && $rule->action_move_stage_id) {
                    [$targetPipelineId, $targetStageId] = $this->resolveTargetForLead(
                        $lead,
                        $rule->action_move_pipeline_id,
                        $rule->action_move_stage_id
                    );

                    if ($lead->pipeline_id != $targetPipelineId || $lead->stage_id != $targetStageId) {
                        $updates['pipeline_id'] = $targetPipelineId;
                        $updates['stage_id'] = $targetStageId;
                        $logs[] = "Moved to Pipeline #{$targetPipelineId} / Stage #{$targetStageId}";
                        $stageChanged = true;
                    }
                }

                // 2. Label Change
                if ($rule->action_label_change && $rule->action_label_id) {
                    $lead->tags()->syncWithoutDetaching([$rule->action_label_id]);
                    $logs[] = "Label added (Tag ID: {$rule->action_label_id})";
                }

                // 3. Transfer to User
                if ($rule->action_transfer_user && $rule->action_user_id) {
                    $updates['assigned_to'] = $rule->action_user_id;
                    $logs[] = "Transferred to User #{$rule->action_user_id}";
                }

                // 4. Priority Change
                if ($rule->action_priority_change) {
                    if ($rule->action_priority) {
                        $updates['priority'] = $rule->action_priority;
                        $logs[] = "Priority set to: {$rule->action_priority}";
                    } elseif ($rule->action_priority_shift) {
                        $oldPriority = $lead->priority;
                        if ($lead->shiftPriority($rule->action_priority_shift)) {
                            $logs[] = "Priority shifted {$rule->action_priority_shift} from {$oldPriority} to: {$lead->priority}";
                        }
                    }
                }

                // 5. Process Sequential Action Steps (Email, WhatsApp, SMS, Courier, etc.)
                // These steps support various action_types, making it extensible for future integrations.
                $cumulativeDelayMinutes = 0;

                foreach ($rule->steps as $step) {
                    $stepDelayMinutes = 0;
                    if ($step->delay_unit !== 'instant' && $step->delay_value > 0) {
                        $stepDelayMinutes = match($step->delay_unit) {
                            'minutes' => $step->delay_value,
                            'hours'   => $step->delay_value * 60,
                            'days'    => $step->delay_value * 60 * 24,
                            default   => 0,
                        };
                    }

                    // Accumulate the delay sequentially so each step waits for the previous one
                    $cumulativeDelayMinutes += $stepDelayMinutes;

                    switch ($step->action_type) {
                        case 'email':
                            if ($rule->action_send_email && $step->email_template_id) {
                                if ($cumulativeDelayMinutes > 0) {
                                    \App\Jobs\SendStageChangeEmailJob::dispatch($lead->id, $step->email_template_id)->delay(now()->addMinutes($cumulativeDelayMinutes));
                                    $logs[] = "Scheduled email template #{$step->email_template_id} to be sent after {$cumulativeDelayMinutes} total minutes";
                                } else {
                                    \App\Jobs\SendStageChangeEmailJob::dispatchSync($lead->id, $step->email_template_id);
                                    $logs[] = "Dispatched instant email template #{$step->email_template_id}";
                                }
                            }
                            break;

                        case 'whatsapp':
                            if ($rule->action_whatsapp_api && $step->whatsapp_template_id) {
                                $whatsappAccount = WhatsAppAccount::where('admin_id', $adminId)
                                    ->where('is_active', true)
                                    ->first();

                                if (!$whatsappAccount) {
                                    Log::warning("EvaluateStageChangeRules: No active WhatsApp account found for admin {$adminId}");
                                    $logs[] = "Skipped WhatsApp - no active account configured";
                                } else {
                                    if ($cumulativeDelayMinutes > 0) {
                                        \App\Jobs\SendStageChangeWhatsappJob::dispatch(
                                            $lead->id,
                                            $step->whatsapp_template_id,
                                            $step->id,
                                            $whatsappAccount->auth_key,
                                            $whatsappAccount->integrated_number
                                        )->delay(now()->addMinutes($cumulativeDelayMinutes));
                                        $logs[] = "Scheduled WhatsApp template #{$step->whatsapp_template_id} after {$cumulativeDelayMinutes} total minutes";
                                    } else {
                                        \App\Jobs\SendStageChangeWhatsappJob::dispatchSync($lead->id, $step->whatsapp_template_id, $step->id,
                                            $whatsappAccount->auth_key,
                                            $whatsappAccount->integrated_number
                                        );
                                        $logs[] = "Dispatched instant WhatsApp template #{$step->whatsapp_template_id}";
                                    }
                                }
                            }
                            break;

                        case 'sms':
                            if ($rule->action_sms && $step->sms_template_id) {
                                $smsTemplate = \App\Models\SmsTemplate::find($step->sms_template_id);

                                if (!$smsTemplate) {
                                    Log::error("EvaluateStageChangeRules: SMS template #{$step->sms_template_id} not found.");
                                    $logs[] = "Skipped SMS - template #{$step->sms_template_id} not found";
                                    break;
                                }

                                // Setu-SMS (docs/setu-sms.md): sent from the lead's employee's own phone, not through MSG91
                                if (\App\SetuSms\SetuSms::isProvider($smsTemplate->provider)) {
                                    $logs[] = \App\SetuSms\SetuSms::fromRule($lead, $smsTemplate, (int) $rule->id, (int) $step->id, (int) $cumulativeDelayMinutes);
                                    break;
                                }

                                $smsProvider = \App\Models\SmsProvider::where('admin_id', $adminId)
                                    ->where('name', $smsTemplate->provider)
                                    ->where('is_active', true)
                                    ->first();

                                if (!$smsProvider || empty($smsProvider->api_secret)) {
                                    Log::warning("EvaluateStageChangeRules: No active SMS provider \"{$smsTemplate->provider}\" with credentials for admin {$adminId}");
                                    $logs[] = "Skipped SMS - provider \"{$smsTemplate->provider}\" not configured";
                                    break;
                                }

                                if ($cumulativeDelayMinutes > 0) {
                                    \App\Jobs\SendStageChangeSmsJob::dispatch(
                                        $lead->id,
                                        $step->sms_template_id,
                                        $step->id,
                                        $smsProvider->api_secret,
                                        $smsProvider->sender_id ?? ''
                                    )->delay(now()->addMinutes($cumulativeDelayMinutes));
                                    $logs[] = "Scheduled SMS template #{$step->sms_template_id} after {$cumulativeDelayMinutes} total minutes";
                                } else {
                                    \App\Jobs\SendStageChangeSmsJob::dispatchSync(
                                        $lead->id,
                                        $step->sms_template_id,
                                        $step->id,
                                        $smsProvider->api_secret,
                                        $smsProvider->sender_id ?? ''
                                    );
                                    $logs[] = "Dispatched instant SMS template #{$step->sms_template_id}";
                                }
                            }
                            break;

                        // Add more action types here as they are built...
                    }
                }

                // 6. Reminder (Today)
                if ($rule->action_reminder) {
                    $reminderDetails = !empty($rule->reminder_details)
                        ? $rule->reminder_details
                        : "Auto Reminder from Stage Rule: {$rule->name}";

                    LeadReminder::create([
                        'lead_id' => $lead->id,
                        'pipeline_id' => $lead->pipeline_id,
                        'created_by' => $lead->assigned_to,
                        'remind_at' => now(),
                        'details' => $reminderDetails,
                        'status' => 'pending'
                    ]);
                    $logs[] = "Reminder created for today with custom details.";
                }

                // 7. Delete Contact
                if ($rule->action_delete_contact && $lead->contact_id) {
                    Contact::find($lead->contact_id)?->delete();
                    $logs[] = "Associated contact deleted.";
                }

                if (! empty($updates)) {
                    $lead->update($updates);

                    if ($stageChanged) {
                        event(new LeadStageChanged($lead));
                    }
                }

                if (! empty($logs)) {
                    LeadHistory::create([
                        'lead_id' => $lead->id,
                        'user_id' => $lead->assigned_to,
                        'action' => 'Stage Rule Triggered',
                        'description' => "Stage Change Rule \"{$rule->name}\" condition met.\nActions:\n" . implode("\n", $logs),
                    ]);
                }
            } else {
                // Fallback Logic (Condition Not Met)
                if ($rule->action_false_type === 'move' && $rule->action_false_pipeline_id && $rule->action_false_stage_id) {
                    [$targetPipelineId, $targetStageId] = $this->resolveTargetForLead(
                        $lead,
                        $rule->action_false_pipeline_id,
                        $rule->action_false_stage_id
                    );

                    if ($lead->pipeline_id != $targetPipelineId || $lead->stage_id != $targetStageId) {
                        self::$firedInChain[$chainKey] = true;

                        $lead->update([
                            'pipeline_id' => $targetPipelineId,
                            'stage_id' => $targetStageId,
                        ]);

                        LeadHistory::create([
                            'lead_id' => $lead->id,
                            'user_id' => $lead->assigned_to,
                            'action' => 'Stage Rule Fallback',
                            'description' => "Stage Change Rule \"{$rule->name}\" condition not met. Action: Moved to Pipeline #{$targetPipelineId} / Stage #{$targetStageId}",
                        ]);

                        event(new LeadStageChanged($lead));
                    }
                } elseif ($rule->action_false_type === 'notify') {
                    self::$firedInChain[$chainKey] = true;

                    LeadHistory::create([
                        'lead_id' => $lead->id,
                        'user_id' => $lead->assigned_to,
                        'action' => 'Stage Rule Fallback',
                        'description' => "Stage Change Rule \"{$rule->name}\" condition not met. Action: Notify user (Not implemented)",
                    ]);
                }
                // 'skip' does nothing
            }
        }
    }
}
