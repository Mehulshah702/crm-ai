<?php

namespace App\Listeners;

use App\Events\FollowupCompleted;
use App\Events\LeadStageChanged;
use App\Events\ReportSubmitted;
use App\Models\ContactCompanyEmail;
use App\Models\EmailMarketingTemplate;
use App\Models\FollowupReport;
use App\Models\FormulaRule;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class EvaluateFormulaRules implements ShouldQueue
{
    public $tries = 3;
    public $backoff = 10;
    /**
     * Resolve a rule's action target (pipeline + stage) so a lead living
     * inside a sub-pipeline is not pushed onto the master pipeline.
     *
     * Rules are configured against the master pipeline. When applied to a
     * lead in a child pipeline we map the master stage to its corresponding
     * child stage (linked via master_stage_id) inside the lead's own
     * pipeline. If no mapping exists, fall back to the original target.
     */
    protected function resolveTargetForLead(Lead $lead, int $targetPipelineId, int $targetStageId): array
    {
        $targetPipeline = Pipeline::find($targetPipelineId);
        if (! $targetPipeline) {
            return [$targetPipelineId, $targetStageId];
        }

        // Only remap when the configured target is the master pipeline.
        if (! $targetPipeline->is_master) {
            return [$targetPipelineId, $targetStageId];
        }

        // Lead is already on the master pipeline – nothing to remap.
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

    /**
     * Handle the event.
     *
     * Fired both when a followup is completed and when a report is logged
     * directly on the lead — a report reaching the rule's threshold should
     * trigger it no matter which of the two produced the row.
     *
     * @param  FollowupCompleted|ReportSubmitted  $event
     */
    public function handle($event): void
    {
        if ($event instanceof FollowupCompleted) {
            $leadId = $event->followup->lead_id;
            $origin = "Followup #{$event->followup->id}";
        } elseif ($event instanceof ReportSubmitted) {
            $leadId = $event->report->lead_id;
            $origin = "Report #{$event->report->id}";
        } else {
            Log::warning('EvaluateFormulaRules: Unsupported event ' . get_class($event) . '. Aborting.');
            return;
        }

        Log::info("EvaluateFormulaRules: Listener triggered for {$origin}, Lead #{$leadId}, OutcomeType: " . ($event->outcome ?? 'null'));

        $lead = Lead::find($leadId);

        if (! $lead) {
            Log::warning("EvaluateFormulaRules: Lead #{$leadId} not found. Aborting.");
            return;
        }

        $adminId = $lead->admin_id;

        $matchStageId = $lead->stage_id;
        $currentStage = PiplelineStages::find($lead->stage_id);
        if ($currentStage && $currentStage->master_stage_id) {
            $matchStageId = $currentStage->master_stage_id;
        }

        Log::info("EvaluateFormulaRules: Lead #{$lead->id} | AdminID: {$adminId} | StageID: {$lead->stage_id} | MatchStageID: {$matchStageId}");

        $rules = FormulaRule::where('status', 'active')
            ->where('admin_id', $adminId)
            ->where('trigger_stage_id', $matchStageId)
            ->get();

        Log::info("EvaluateFormulaRules: Found {$rules->count()} active rule(s) matching trigger_stage_id={$matchStageId} for admin_id={$adminId}");

        foreach ($rules as $rule) {
            $count = FollowupReport::where('lead_id', $lead->id)
                ->where('outcome_type', $rule->condition_followup_type)
                ->count();

            Log::info("EvaluateFormulaRules: Rule \"{$rule->name}\" (ID:{$rule->id}) | condition_followup_type={$rule->condition_followup_type} | condition_count={$rule->condition_count} | actual_count={$count}");

            if ($count >= $rule->condition_count) {
                $updates = [];
                $logs = [];
                $stageChanged = false;

                // 1. Move Pipeline/Stage
                if ($rule->action_true_pipeline_id && $rule->action_true_stage_id) {
                    [$targetPipelineId, $targetStageId] = $this->resolveTargetForLead(
                        $lead,
                        $rule->action_true_pipeline_id,
                        $rule->action_true_stage_id
                    );

                    $updates['pipeline_id'] = $targetPipelineId;
                    $updates['stage_id'] = $targetStageId;
                    $logs[] = "Moved to Pipeline #{$targetPipelineId} / Stage #{$targetStageId}";
                    $stageChanged = true;
                }

                // 2. Label Change
                if ($rule->action_true_label_id) {
                    $lead->tags()->syncWithoutDetaching([$rule->action_true_label_id]);
                    $logs[] = "Label added (Tag ID: {$rule->action_true_label_id})";
                }

                // 3. Transfer to User
                if ($rule->action_true_user_id) {
                    $updates['assigned_to'] = $rule->action_true_user_id;
                    $logs[] = "Transferred to User #{$rule->action_true_user_id}";
                }

                // 4. Priority Change
                if ($rule->action_true_priority) {
                    $updates['priority'] = $rule->action_true_priority;
                    $logs[] = "Priority set to: {$rule->action_true_priority}";
                } elseif ($rule->action_true_priority_shift) {
                    $oldPriority = $lead->priority;
                    if ($lead->shiftPriority($rule->action_true_priority_shift)) {
                        $logs[] = "Priority shifted {$rule->action_true_priority_shift} from {$oldPriority} to: {$lead->priority}";
                    }
                }

                // 5. Send Email via Marketing Template
                if ($rule->action_true_email_marketing_template_id) {
                    if (! $lead->contact_id) {
                        Log::warning("Email API not called: Lead #{$lead->id} has no contact associated.");
                        $logs[] = 'Email API not called: Lead has no contact ID';
                    } else {
                        $template = EmailMarketingTemplate::with('connectWebsite')->find($rule->action_true_email_marketing_template_id);
                        if ($template) {
                            if ($template->external_id) {
                                $emails = ContactCompanyEmail::where('contact_id', $lead->contact_id)
                                    ->pluck('email')
                                    ->filter()
                                    ->unique()
                                    ->values()
                                    ->all();

                                if (empty($emails)) {
                                    Log::warning("Email API not called: No email addresses found for Contact #{$lead->contact_id}.");
                                    $logs[] = 'Email API not called: No emails found for contact';
                                } else {
                                    $baseUrl = '';
                                    if ($template->connectWebsite && $template->connectWebsite->url) {
                                        $fullUrl = $template->connectWebsite->url;
                                        if (str_contains($fullUrl, '/api')) {
                                            $baseUrl = explode('/api', $fullUrl)[0];
                                        } else {
                                            $baseUrl = rtrim($fullUrl, '/');
                                        }
                                    }

                                    foreach ($emails as $emailAddress) {
                                        Log::info("Email API initiating: Target: {$emailAddress}, Template External ID: {$template->external_id}");

                                        try {
                                            $payload = json_encode([
                                                'template_id' => $template->external_id,
                                                'email' => $emailAddress,
                                            ]);

                                            $parts = parse_url($baseUrl . '/api/send-template');
                                            $scheme = $parts['scheme'] ?? 'http';
                                            $host = $parts['host'];
                                            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
                                            $path = $parts['path'] ?? '/';
                                            $remote = ($scheme === 'https' ? 'ssl://' : '') . $host . ':' . $port;

                                            // Setup stream context to bypass SSL validation (crucial for local/ngrok environments)
                                            $context = stream_context_create([
                                                'ssl' => [
                                                    'verify_peer' => false,
                                                    'verify_peer_name' => false,
                                                    'allow_self_signed' => true,
                                                ],
                                            ]);

                                            $fp = @stream_socket_client($remote, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
                                            if ($fp) {
                                                $req = "POST {$path} HTTP/1.1\r\n";
                                                $req .= "Host: {$host}\r\n";
                                                $req .= "Content-Type: application/json\r\n";
                                                $req .= 'Content-Length: ' . strlen($payload) . "\r\n";
                                                $req .= "Connection: Close\r\n\r\n";
                                                $req .= $payload;

                                                stream_set_blocking($fp, true);
                                                stream_set_timeout($fp, 5);
                                                fwrite($fp, $req);

                                                $response = '';
                                                while (! feof($fp)) {
                                                    $response .= fread($fp, 512);
                                                    $info = stream_get_meta_data($fp);
                                                    if ($info['timed_out']) {
                                                        break;
                                                    }
                                                }
                                                fclose($fp);

                                                Log::info("Email API request sent to {$baseUrl}{$path} for {$emailAddress}. Response (truncated): " . substr($response, 0, 300));
                                                $logs[] = "Email API called successfully for {$emailAddress}";
                                            } else {
                                                Log::error("Email API socket connection failed to {$baseUrl}{$path} for {$emailAddress}: {$errstr} (Code: {$errno})");
                                                $logs[] = "Email API call failed for {$emailAddress}: connection error: {$errstr} ({$errno})";
                                            }
                                        } catch (\Exception $e) {
                                            Log::error("Email API call failed for {$emailAddress} due to exception: " . $e->getMessage(), [
                                                'exception' => $e,
                                            ]);
                                            $logs[] = "Email API call failed for {$emailAddress}: {$e->getMessage()}";
                                        }
                                    }
                                }
                            } else {
                                Log::warning("Email API not called: Template #{$template->id} has no external_id configured.");
                                $logs[] = 'Email API not called: Template has no external ID';
                            }
                        } else {
                            Log::error("Email API not called: Email marketing template ID {$rule->action_true_email_marketing_template_id} not found.");
                            $logs[] = 'Email API not called: Template not found';
                        }
                    }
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
                        'user_id' => auth()->id() ?? $lead->assigned_to,
                        'action' => 'Automation Triggered',
                        'description' => "Formula Rule \"{$rule->name}\" triggered ({$count} occurrences).\nActions:\n" . implode("\n", $logs),
                    ]);
                }

                // Rule matched, break the loop
                break;
            } else {
                // Fallback Logic (Condition Not Met)
                if ($rule->action_false_type === 'move' && $rule->action_false_pipeline_id && $rule->action_false_stage_id) {
                    [$targetPipelineId, $targetStageId] = $this->resolveTargetForLead(
                        $lead,
                        $rule->action_false_pipeline_id,
                        $rule->action_false_stage_id
                    );

                    // Check if already in target stage to avoid loops or redundant updates
                    if ($lead->pipeline_id != $targetPipelineId || $lead->stage_id != $targetStageId) {
                        $lead->update([
                            'pipeline_id' => $targetPipelineId,
                            'stage_id' => $targetStageId,
                        ]);

                        LeadHistory::create([
                            'lead_id' => $lead->id,
                            'user_id' => auth()->id() ?? $lead->assigned_to,
                            'action' => 'Automation Fallback',
                            'description' => "Formula Rule \"{$rule->name}\" condition not met. Action: Moved to Pipeline #{$targetPipelineId} / Stage #{$targetStageId}",
                        ]);

                        event(new LeadStageChanged($lead));
                    }
                } elseif ($rule->action_false_type === 'notify') {
                    // Implement notification logic if required
                    LeadHistory::create([
                        'lead_id' => $lead->id,
                        'user_id' => auth()->id() ?? $lead->assigned_to,
                        'action' => 'Automation Fallback',
                        'description' => "Formula Rule \"{$rule->name}\" condition not met. Action: Notify user (Not implemented)",
                    ]);
                }
                // 'skip' does nothing
            }
        }
    }
}
