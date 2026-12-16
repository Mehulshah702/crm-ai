<?php

namespace App\Telecaller\Services;

use App\CallFollowups\Telecaller\Pusher;
use App\Events\LeadStageChanged;
use App\Models\CallReport;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use App\Telecaller\Models\TelecallerCall;
use App\Telecaller\Models\TelecallerLink;
use App\Telecaller\Models\TelecallerSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Files one Telecaller event in its SetuCRM workspace (docs/telecaller-sync.md):
 *
 * - a call becomes a call card in the lead's history (lead_histories, the same actions the Callyzer
 *   webhook writes), its result and notes a call report, and the recording, AI summary and
 *   transcript go with it;
 * - a Telecaller lead becomes (or updates) the SetuCRM lead with that phone number;
 * - notes become lead notes, scheduled calls and follow-up dates become follow-ups;
 * - call results and lead statuses move the lead to a stage, by the workspace's rules.
 *
 * A number with no lead gets a new contact and lead in the caller's pipeline. Every record is
 * upserted by its Telecaller id, so a repeated or later event updates the same entry.
 */
class Receiver
{
    private const CALL_ACTIONS = ['call_answered', 'call_missed', 'incoming_missed'];

    private User $admin;
    private TelecallerSetting $settings;
    private array $changes;
    private array $notes = [];
    private ?int $leadId = null;

    public function __construct(private array $envelope)
    {
        $this->changes = (array) ($envelope['changes'] ?? []);
    }

    /** @return array{status: string, message: string, lead_id: ?int, admin_id: ?int} */
    public function handle(): array
    {
        $event = (string) ($this->envelope['event'] ?? '');
        if ($event === 'ping') {
            return ['status' => 'processed', 'message' => $this->ping(), 'lead_id' => null, 'admin_id' => null];
        }

        $data = (array) ($this->envelope['data'] ?? []);
        $agent = $data['call']['agent'] ?? $data['lead']['assigned_to'] ?? $data['task']['assigned_to'] ?? null;
        $customer = $data['call']['customer']['number'] ?? $data['lead']['phone'] ?? $data['task']['number'] ?? null;
        $admin = Workspace::admin($this->envelope['company'] ?? null, $agent, $customer);
        if (! $admin) {
            $company = $this->envelope['company']['name'] ?? 'This Telecaller company';
            $email = $this->envelope['company']['setucrm_admin_email'] ?? null;
            $key = Workspace::phoneKey($customer);
            $several = $key ? Workspace::workspacesWithNumber($key)->count() : 0;
            throw new Refusal($email
                ? "No SetuCRM account has the email {$email}. Fix {$company}'s SetuCRM admin email in Telecaller, then retry."
                : "{$company} has no SetuCRM admin email in Telecaller, the caller's phone is not a SetuCRM user, and "
                    .($several > 1 ? "{$several} SetuCRM accounts have the number {$key}" : 'no SetuCRM account has the number '.($key ?? '?'))
                    .'. Set the company\'s SetuCRM admin email on Companies → Edit in Telecaller, then retry.');
        }
        $this->admin = $admin;
        $this->settings = TelecallerSetting::forAdmin($admin->id);
        if (! $this->settings->enabled) {
            throw new Refusal('Telecaller sync is paused in SetuCRM (Integrations → Telecaller sync).', 409);
        }

        // Bulk gate: catch-up events go to the bulk lane when bulk_lane.telecaller is on.
        if ($queued = \App\BulkGate\Bulk\Routed\TelecallerEvents::maybeQueue((int) $admin->id, $this->envelope)) {
            return $queued;
        }

        // Bulk gate: origin telecaller_sync; catch-up (older) events share one bulk batch.
        $status = \App\BulkGate\Bulk\TelecallerBatch::run((int) $admin->id, $this->envelope, fn () => DB::transaction(fn () => match ($event) {
            'call.created', 'call.updated' => $this->call($data, $event === 'call.created'),
            'call.deleted' => $this->callDeleted($data),
            'lead.created', 'lead.updated' => $this->lead($data, $event === 'lead.created'),
            'lead.deleted' => $this->leadDeleted($data),
            'lead.note_added' => $this->noteAdded($data),
            'task.created', 'task.updated', 'task.deleted' => $this->task($data, $event === 'task.deleted'),
            'night.not_ready' => $this->nightNotReady($data),
            default => throw new Refusal("Unknown event \"{$event}\"."),
        }));

        return ['status' => $status, 'message' => implode(' ', $this->notes), 'lead_id' => $this->leadId, 'admin_id' => $admin->id];
    }

    // ------------------------------------------------------------------------------------- ping

    private function ping(): string
    {
        $lines = collect($this->envelope['data']['companies'] ?? [])->map(function ($company) {
            $admin = Workspace::admin($company);
            $email = $company['setucrm_admin_email'] ?? null;

            return ($company['name'] ?? '?').' → '.($admin ? $admin->email.' (ok)' : ($email ? $email.' (no such SetuCRM account)' : 'no SetuCRM admin email set'));
        });

        return 'SetuCRM is connected. '.($lines->isEmpty() ? 'No companies listed.' : $lines->implode('; ').'.');
    }

    // ------------------------------------------------------------------------------------ calls

    private function call(array $data, bool $created): string
    {
        $c = $data['call'] ?? null;
        if (! is_array($c) || empty($c['id'])) {
            throw new Refusal('The event has no call.');
        }
        $key = Workspace::phoneKey($c['customer']['number'] ?? null);
        if (! $key) {
            return $this->ignored('Call #'.$c['id'].' has no usable customer number, so it was not filed.');
        }

        $row = TelecallerCall::where('telecaller_call_id', $c['id'])->first();
        $remoteUpdated = $this->time($c['updated_at'] ?? null);
        if ($row && $row->remote_updated_at && $remoteUpdated && $remoteUpdated->lt($row->remote_updated_at)) {
            $this->leadId = $row->lead_id;

            return $this->ignored('Older than the copy of call #'.$c['id'].' SetuCRM already has.');
        }

        $agent = Workspace::user($this->admin->id, $c['agent'] ?? null);
        $tcLead = is_array($c['lead'] ?? null) ? $c['lead'] : null;

        // The call's existing card (from an earlier event, or from the Callyzer webhook), else the lead.
        $history = $row?->lead_history_id ? LeadHistory::find($row->lead_history_id) : null;
        $lead = $history ? Lead::find($history->lead_id) : null;
        $lead ??= $this->linkedLead($tcLead['id'] ?? null) ?? $this->findLead($key);
        $history ??= $lead ? LeadHistory::where('lead_id', $lead->id)->whereIn('action', self::CALL_ACTIONS)
            ->where('meta->callyzer_id', $c['callyzer_id'] ?? ('tc-'.$c['id']))->first() : null;

        $newLead = false;
        if (! $lead) {
            $owner = $agent ?? Workspace::user($this->admin->id, $tcLead['assigned_to'] ?? null);
            $lead = $this->createLead($key, $tcLead['name'] ?? ($c['customer']['name'] ?? null), $owner, 'a call with '.($c['agent']['name'] ?? 'Telecaller'));
            $newLead = true;
        }
        if ($tcLead) {
            $this->link('lead', $tcLead['id'], $lead, $tcLead['updated_at'] ?? null);
        }
        $this->nameFromCall($lead, $tcLead['name'] ?? ($c['customer']['name'] ?? null));

        $startedAt = $this->time($c['started_at'] ?? null) ?? now();
        [$action, $description] = $this->callAction($c);
        $byAi = ($c['answered_by'] ?? null) === 'ai';
        $history ??= new LeadHistory();
        $history->fill([
            'lead_id' => $lead->id,
            // A call the phone answered by itself is nobody's answered call: the team's call counts are not credited.
            'user_id' => $byAi ? null : $agent?->id,
            'action' => $action,
            'description' => $description,
            'meta' => $this->callMeta($c, $key),
        ]);
        $history->created_at = $startedAt;     // the card sits where the call happened in the timeline
        $history->save();

        $reportId = $this->callReport($c, $history, $lead, $agent, $row?->call_report_id);

        $firstTime = ! $row;
        TelecallerCall::updateOrCreate(['telecaller_call_id' => $c['id']], [
            'admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'lead_history_id' => $history->id, 'call_report_id' => $reportId,
            'customer_number' => $key, 'started_at' => $startedAt, 'remote_updated_at' => $remoteUpdated, 'payload' => $c,
            'answered_by' => $byAi ? 'ai' : null,   // the Night calls page lists these
        ]);

        $this->leadId = $lead->id;
        $this->notes[] = 'Call #'.$c['id'].($firstTime ? ' filed' : ' updated').' on lead #'.$lead->id.($newLead ? ' (new lead)' : '').'.';

        // Night answering: tag, note with what the caller said, and the first-priority morning follow-up.
        if ($byAi) {
            array_push($this->notes, ...(new NightCall($this->admin))->file($c, $lead, $agent, $startedAt));
        }

        // Results move the lead once: when the call first arrives, and when its result changes.
        if ($firstTime || $created || in_array('outcome', $this->changes, true)) {
            $outcome = $c['outcome']['key'] ?? null;
            // Nobody on the team spoke to a night caller, so it is not an "answered" call for the stage rules: only its own rule applies.
            $triggers = $byAi ? ['night_ai'] : array_filter([$outcome ? 'outcome:'.$outcome : null, ($c['status'] ?? '') === 'answered' ? 'call:answered' : 'call:not_answered']);
            $this->move($lead, $triggers, $agent, 'call '.($c['outcome']['label'] ?? $this->statusLabel($c)), $startedAt);
        }

        // The text to the caller goes last: everything above is filed, and a text that cannot be sent never undoes it.
        if ($byAi) {
            try {
                $night = is_array($c['night_ai'] ?? null) ? $c['night_ai'] : [];
                $text = (new NightText($this->admin))->send($c, $lead, $night, is_array($night['message'] ?? null) ? $night['message'] : null, $this->envelope['company']['name'] ?? null);
                if ($text) {
                    $this->notes[] = $text;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Night AI text failed: '.$e->getMessage());
                $this->notes[] = 'Night text failed: '.mb_substr($e->getMessage(), 0, 150);
            }
        }

        return 'processed';
    }

    /**
     * Telecaller's 18:30 check: phones switched on for night answering that are not ready. A bell alert for the workspace
     * admin, once per day per set of phones (see NightAlerts).
     */
    private function nightNotReady(array $data): string
    {
        $this->notes[] = NightAlerts::notReady((int) $this->admin->id, (array) ($data['devices'] ?? []));

        return 'processed';
    }

    private function callDeleted(array $data): string
    {
        $c = $data['call'] ?? [];
        $row = ! empty($c['id']) ? TelecallerCall::where('telecaller_call_id', $c['id'])->first() : null;
        $history = $row?->lead_history_id ? LeadHistory::find($row->lead_history_id) : null;
        $history ??= ! empty($c['callyzer_id'])
            ? LeadHistory::whereIn('action', self::CALL_ACTIONS)->where('meta->callyzer_id', $c['callyzer_id'])
                ->whereIn('lead_id', Lead::withTrashed()->where('admin_id', $this->admin->id)->select('id'))->first()
            : null;

        if (! $history && ! $row) {
            return $this->ignored('Call #'.($c['id'] ?? '?').' is not in SetuCRM.');
        }
        $this->leadId = $history?->lead_id ?? $row?->lead_id;
        if ($history) {
            CallReport::where('lead_history_id', $history->id)->delete();
            $history->delete();
        }
        $row?->delete();
        $this->notes[] = 'Call #'.($c['id'] ?? '?').' removed from lead #'.$this->leadId.' (the caller marked the number personal).';

        return 'processed';
    }

    /** The same history actions and wording as the Callyzer webhook, so every call screen shows it. */
    private function callAction(array $c): array
    {
        $answered = ($c['status'] ?? '') === 'answered' && (int) ($c['duration_sec'] ?? 0) > 0;
        $type = strtolower((string) ($c['callyzer_type'] ?? $c['direction'] ?? ''));
        $prefix = ($c['source'] ?? 'sim') === 'whatsapp' ? 'WhatsApp ' : '';
        $duration = $c['duration_text'] ?? gmdate('i:s', (int) ($c['duration_sec'] ?? 0));

        if (($c['answered_by'] ?? null) === 'ai') {
            return ['call_answered', "Incoming call: Answered by the Night AI greeting (Duration: {$duration})"];
        }

        return match (true) {
            $type === 'outgoing' && $answered => ['call_answered', "{$prefix}Outgoing call: Answered (Duration: {$duration})"],
            $type === 'outgoing' => ['call_missed', "{$prefix}Outgoing call: Not answered"],
            $type === 'incoming' && $answered => ['call_answered', "{$prefix}Incoming call: Answered (Duration: {$duration})"],
            $type === 'incoming' => ['incoming_missed', "{$prefix}Incoming call: Missed by employee"],
            $type === 'rejected' => ['incoming_missed', "{$prefix}Incoming call: Rejected"],
            $type === 'missed' => ['incoming_missed', "{$prefix}Incoming call: Missed"],
            $answered => ['call_answered', "{$prefix}Call: Answered (Duration: {$duration})"],
            default => ['incoming_missed', "{$prefix}Call: Not answered"],
        };
    }

    /** Everything the call card shows. The transcript stays in telecaller_calls (opened on demand). */
    private function callMeta(array $c, string $key): array
    {
        $summary = is_array($c['summary'] ?? null) ? $c['summary'] : null;
        $hasTranscript = $summary && ! empty($summary['transcript']);
        if ($summary) {
            unset($summary['transcript'], $summary['text'], $summary['model']);
        }

        return array_filter([
            'source' => 'telecaller',
            'call_source' => $c['source'] ?? 'sim',
            'call_type' => strtolower((string) ($c['callyzer_type'] ?? $c['direction'] ?? '')),
            'direction' => $c['direction'] ?? null,
            'call_status' => $c['status'] ?? null,
            'call_duration' => (int) ($c['duration_sec'] ?? 0),
            'agent_number' => $c['agent']['phone'] ?? null,
            'agent_name' => $c['agent']['name'] ?? null,
            'customer_number' => $key,
            'customer_name' => $c['customer']['name'] ?? null,
            'timestamp' => trim(($c['date'] ?? '').' '.($c['time'] ?? '')),
            'answered_by' => ($c['answered_by'] ?? null) === 'ai' ? 'ai' : null,
            'night_ai_outcome' => $c['night_ai']['outcome_label'] ?? null,
            'telecaller_call_id' => (int) $c['id'],
            'callyzer_id' => $c['callyzer_id'] ?? 'tc-'.$c['id'],
            'recording_url' => $c['recording']['url'] ?? null,
            'audio_url' => $c['recording']['audio_url'] ?? null,
            'outcome' => $c['outcome'] ?? null,
            'notes' => $c['notes'] ?? null,
            'summary' => $summary,
            'has_transcript' => $hasTranscript ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * The call's result and notes as its call report. A report someone filed by hand in SetuCRM
     * is never overwritten.
     */
    private function callReport(array $c, LeadHistory $history, Lead $lead, ?User $agent, ?int $ourReportId): ?int
    {
        $existing = CallReport::where('lead_history_id', $history->id)->first();
        if ($existing && $existing->id !== $ourReportId) {
            return $ourReportId;
        }
        $label = $c['outcome']['label'] ?? null;
        if (! $label) {
            $existing?->delete();

            return null;
        }
        $report = $existing ?? new CallReport(['lead_history_id' => $history->id]);
        $report->fill(['lead_id' => $lead->id, 'outcome_type' => $label, 'notes' => $c['notes'] ?? null, 'created_by' => $agent?->id]);
        $report->save();

        return $report->id;
    }

    private function statusLabel(array $c): string
    {
        return ['answered' => 'answered', 'missed' => 'missed', 'rejected' => 'rejected'][$c['status'] ?? ''] ?? 'not answered';
    }

    // ------------------------------------------------------------------------------------ leads

    private function lead(array $data, bool $created): string
    {
        $l = $data['lead'] ?? null;
        if (! is_array($l) || empty($l['id'])) {
            throw new Refusal('The event has no lead.');
        }
        $link = TelecallerLink::lookup('lead', $l['id']);
        $remoteUpdated = $this->time($l['updated_at'] ?? null);
        if ($link && $link->remote_updated_at && $remoteUpdated && $remoteUpdated->lt($link->remote_updated_at)) {
            $this->leadId = $link->lead_id;

            return $this->ignored('Older than the copy of Telecaller lead #'.$l['id'].' SetuCRM already has.');
        }

        $owner = Workspace::user($this->admin->id, $l['assigned_to'] ?? null);
        $lead = $this->linkedLead($l['id']) ?? $this->leadForSetuId($l['setucrm_lead_id'] ?? null);
        $key = Workspace::phoneKey($l['phone'] ?? null);
        $lead ??= $key ? $this->findLead($key) : null;
        $newLead = false;
        if (! $lead) {
            if (! $key) {
                return $this->ignored('Telecaller lead #'.$l['id'].' has no phone number, so it was not filed.');
            }
            $lead = $this->createLead($key, $l['name'] ?? null, $owner, 'Telecaller');
            $newLead = true;
        }
        $this->link('lead', $l['id'], $lead, $l['updated_at'] ?? null);
        $this->leadId = $lead->id;
        $all = $created || $newLead;
        $this->notes[] = 'Telecaller lead #'.$l['id'].($newLead ? ' created as' : ' filed on').' lead #'.$lead->id.'.';

        $this->leadDetails($lead, $l, $all || in_array('details', $this->changes, true));

        if ($owner && ($all || in_array('assigned_to', $this->changes, true)) && (int) $lead->assigned_to !== (int) $owner->id) {
            $lead->update(['assigned_to' => $owner->id]);
            $this->history($lead, 'reassigned', 'Lead reassigned to '.$owner->name.' in Telecaller', ['to' => $owner->id], $owner);
            $this->notes[] = 'Assigned to '.$owner->name.'.';
        }

        if (($all || in_array('status', $this->changes, true)) && ! empty($l['status']['key'])) {
            $this->move($lead, ['status:'.$l['status']['key']], $owner, 'status '.($l['status']['label'] ?? $l['status']['key']), $remoteUpdated ?? now());
        }
        if ($all || in_array('follow_up', $this->changes, true)) {
            $this->leadFollowUp($lead->fresh(), $l, $owner);
        }
        if ($all || in_array('notes', $this->changes, true)) {
            $this->leadNotes($lead, $l, $owner);
        }

        return 'processed';
    }

    private function leadDeleted(array $data): string
    {
        $l = $data['lead'] ?? [];
        $lead = $this->linkedLead($l['id'] ?? null);
        if (! $lead) {
            return $this->ignored('Telecaller lead #'.($l['id'] ?? '?').' is not in SetuCRM.');
        }
        $this->leadId = $lead->id;
        $this->history($lead, 'telecaller_activity', 'Deleted in Telecaller (the SetuCRM lead is kept)', ['telecaller_lead_id' => $l['id']]);
        TelecallerLink::where('kind', 'lead')->where('external_id', $l['id'])->delete();
        $this->notes[] = 'Telecaller deleted its lead #'.$l['id'].'; lead #'.$lead->id.' is kept.';

        return 'processed';
    }

    /** Name, city, email and company from Telecaller. A name typed in SetuCRM is only replaced when Telecaller's changed. */
    private function leadDetails(Lead $lead, array $l, bool $apply): void
    {
        $contact = $lead->contact;
        if (! $contact) {
            return;
        }
        $name = $this->clean($l['name'] ?? null);
        if ($name && $name !== $contact->name && ($apply || $this->isPlaceholder($contact->name))) {
            $oldName = $contact->name;
            $contact->update(['name' => $name]);
            if ($this->isPlaceholder($lead->title) || $lead->title === $oldName) {
                $lead->update(['title' => $name]);
            }
        }
        if ($apply && ($city = $this->clean($l['city'] ?? null)) && $city !== $contact->city) {
            $contact->update(['city' => $city]);
        }
        if (($email = $this->clean($l['email'] ?? null)) && filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! ContactCompanyEmail::where('contact_id', $contact->id)->where('email', $email)->exists()) {
            ContactCompanyEmail::create(['contact_id' => $contact->id, 'email' => $email, 'type' => 'Personal']);
        }
        if (($company = $this->clean($l['company'] ?? null)) && ! ContactCompany::where('contact_id', $contact->id)->where('name', $company)->exists()) {
            ContactCompany::create(['contact_id' => $contact->id, 'name' => $company, 'city' => $this->clean($l['city'] ?? null)]);
        }
    }

    /** The lead's next follow-up date in Telecaller as one follow-up; cleared date → cancelled. */
    private function leadFollowUp(Lead $lead, array $l, ?User $owner): void
    {
        // Follow-ups are managed by the AI only for now (config/features.php → FOLLOWUPS_AI_ONLY).
        if (! \App\Support\AiContext::followupChangesAllowed()) {
            return;
        }
        $due = $this->time($l['next_follow_up_at'] ?? null);
        $link = TelecallerLink::lookup('lead_followup', $l['id']);
        $followup = $link?->followup_id ? Followup::find($link->followup_id) : null;

        if (! $due) {
            if ($followup && in_array($followup->status, ['pending', 'in_progress', 'missed'], true)) {
                $followup->update(['status' => 'cancelled']);
            }

            return;
        }
        $followup ??= new Followup(['lead_id' => $lead->id, 'created_by' => $owner?->id, 'source' => Followup::SOURCE_TELECALLER]);
        $followup->fill([
            'stage_id' => $lead->stage_id, 'type' => 'call', 'followup_date' => $due,
            'title' => 'Follow up: '.($this->clean($l['name'] ?? null) ?? $lead->title),
            'description' => 'Follow-up date set in Telecaller.',
            'status' => $this->openStatus($due),
        ]);
        $followup->save();
        $this->link('lead_followup', $l['id'], $lead, $l['updated_at'] ?? null, ['followup_id' => $followup->id]);
        $this->notes[] = 'Follow-up on '.$due->format('d M, h:i A').'.';
    }

    /** The lead's notes field in Telecaller as one lead note, kept up to date. */
    private function leadNotes(Lead $lead, array $l, ?User $owner): void
    {
        $text = $this->clean($l['notes'] ?? null);
        $link = TelecallerLink::lookup('lead_note', $l['id']);
        $note = $link?->note_id ? Notes::find($link->note_id) : null;
        if (! $text) {
            return;
        }
        $body = 'Telecaller lead notes: '.$text;
        if ($note) {
            if ($note->note !== $body) {
                $note->update(['note' => $body]);
                LeadHistory::where('lead_id', $note->lead_id)->where('action', 'note_added')->where('meta->note_id', $note->id)->update(['description' => $body]);
            }

            return;
        }
        $note = Notes::create(['lead_id' => $lead->id, 'pipeline_id' => $lead->pipeline_id, 'created_by' => $owner?->id, 'note' => $body]);
        $this->history($lead, 'note_added', $body, ['note_id' => $note->id, 'source' => 'telecaller'], $owner);
        $this->link('lead_note', $l['id'], $lead, $l['updated_at'] ?? null, ['note_id' => $note->id]);
    }

    private function noteAdded(array $data): string
    {
        $n = $data['note'] ?? null;
        if (! is_array($n) || empty($n['id'])) {
            throw new Refusal('The event has no note.');
        }
        if (TelecallerLink::lookup('note', $n['id'])) {
            return $this->ignored('Note #'.$n['id'].' is already in SetuCRM.');
        }
        $lead = $this->leadFromTelecallerLead($data['lead'] ?? null);
        if (! $lead) {
            return $this->ignored('The note\'s lead has no phone number, so it was not filed.');
        }
        $author = Workspace::user($this->admin->id, $n['author'] ?? null);
        $body = ($n['author']['name'] ?? 'Telecaller').': '.trim((string) ($n['body'] ?? ''));
        $note = Notes::create(['lead_id' => $lead->id, 'pipeline_id' => $lead->pipeline_id, 'created_by' => $author?->id, 'note' => $body]);
        $this->history($lead, 'note_added', $body, ['note_id' => $note->id, 'source' => 'telecaller'], $author, $this->time($n['created_at'] ?? null));
        $this->link('note', $n['id'], $lead, $n['created_at'] ?? null, ['note_id' => $note->id]);
        $this->leadId = $lead->id;
        $this->notes[] = 'Note added to lead #'.$lead->id.'.';

        return 'processed';
    }

    // ------------------------------------------------------------------------------------ tasks

    /** A scheduled call → one follow-up of type "call": pending, completed or cancelled. */
    private function task(array $data, bool $deleted): string
    {
        $t = $data['task'] ?? null;
        if (! is_array($t) || empty($t['id'])) {
            throw new Refusal('The event has no scheduled call.');
        }
        // Follow-ups are managed by the AI only for now (config/features.php → FOLLOWUPS_AI_ONLY).
        if (! \App\Support\AiContext::followupChangesAllowed()) {
            return $this->ignored('Scheduled call #'.$t['id'].' ignored: follow-ups are managed by AI only in SetuCRM for now.');
        }
        // A call follow-up that SetuCRM sent to Telecaller (app/CallFollowups): a change made there to it,
        // not a new scheduled call.
        if (($t['source'] ?? null) === 'setucrm' && ! empty($t['external_id'])) {
            return $this->pushedFollowup($t, $deleted);
        }
        $link = TelecallerLink::lookup('task', $t['id']);
        $followup = $link?->followup_id ? Followup::find($link->followup_id) : null;
        $status = $deleted ? 'cancelled' : ($t['status']['key'] ?? 'pending');

        if (! $followup && $status === 'cancelled') {
            return $this->ignored('Scheduled call #'.$t['id'].' was cancelled before it reached SetuCRM.');
        }
        $remoteUpdated = $this->time($t['updated_at'] ?? null);
        if ($link && $link->remote_updated_at && $remoteUpdated && $remoteUpdated->lt($link->remote_updated_at)) {
            return $this->ignored('Older than the copy of scheduled call #'.$t['id'].' SetuCRM already has.');
        }

        $lead = $followup ? Lead::find($followup->lead_id) : null;
        $lead ??= $this->linkedLead($t['lead_id'] ?? null);
        $lead ??= is_array($t['lead'] ?? null) ? $this->leadFromTelecallerLead($t['lead']) : null;
        if (! $lead) {
            $key = Workspace::phoneKey($t['number'] ?? null);
            if (! $key) {
                return $this->ignored('Scheduled call #'.$t['id'].' has no usable number.');
            }
            $owner = Workspace::user($this->admin->id, $t['assigned_to'] ?? null);
            $lead = $this->findLead($key) ?? $this->createLead($key, $t['name'] ?? null, $owner, 'a scheduled call');
        }

        $due = $this->time($t['due_at'] ?? null) ?? now();
        $creator = Workspace::user($this->admin->id, $t['created_by'] ?? null) ?? Workspace::user($this->admin->id, $t['assigned_to'] ?? null);
        $assignee = $t['assigned_to']['name'] ?? null;
        $followup ??= new Followup(['lead_id' => $lead->id, 'created_by' => $creator?->id, 'source' => Followup::SOURCE_TELECALLER]);
        $followup->fill([
            'stage_id' => $followup->stage_id ?: $lead->stage_id,
            'type' => 'call',
            'followup_date' => $due,
            'title' => 'Call '.($this->clean($t['name'] ?? null) ?? $t['number'] ?? $lead->title).($assignee ? ' ('.$assignee.')' : ''),
            'description' => $this->clean($t['note'] ?? null),
            'status' => match ($status) {
                'done' => 'completed',
                'cancelled' => 'cancelled',
                default => $this->openStatus($due),
            },
            'completed_at' => $status === 'done' ? ($this->time($t['completed_at'] ?? null) ?? now()) : null,
        ]);
        $followup->save();
        $this->link('task', $t['id'], $lead, $t['updated_at'] ?? null, ['followup_id' => $followup->id]);
        $this->leadId = $lead->id;
        $this->notes[] = 'Scheduled call #'.$t['id'].' → follow-up #'.$followup->id.' ('.$followup->status.') on lead #'.$lead->id.'.';

        return 'processed';
    }

    /**
     * Telecaller changed a call follow-up that SetuCRM sent it: done, cancelled, reopened, a new time or
     * a different representative. The follow-up keeps its title, priority and reason; whichever side
     * changed it last wins, so an older Telecaller event does not undo a newer SetuCRM change. The
     * change is not pushed straight back to Telecaller.
     */
    private function pushedFollowup(array $t, bool $deleted): string
    {
        $followup = Followup::find((int) $t['external_id']);
        $lead = $followup ? Lead::withoutGlobalScopes()->withTrashed()->where('admin_id', $this->admin->id)->find($followup->lead_id) : null;
        if (! $followup || ! $lead) {
            return $this->ignored('Follow-up #'.$t['external_id'].' is not in this SetuCRM workspace.');
        }
        $remoteUpdated = $this->time($t['updated_at'] ?? null);
        if ($remoteUpdated && $followup->updated_at && $remoteUpdated->lt($followup->updated_at)) {
            $this->leadId = $lead->id;

            return $this->ignored('Older than the change SetuCRM made to follow-up #'.$followup->id.'.');
        }

        $status = $deleted ? 'cancelled' : ($t['status']['key'] ?? 'pending');
        $due = $this->time($t['due_at'] ?? null);
        $who = Workspace::user($this->admin->id, $t['assigned_to'] ?? null);
        $changes = [];

        if ($due && ! $due->equalTo($followup->followup_date)) {
            $changes['followup_date'] = $due;
        }
        $open = in_array($followup->status, Followup::OPEN, true);
        if ($status === 'done' && $followup->status !== 'completed') {
            $changes += ['status' => 'completed', 'completed_at' => $this->time($t['completed_at'] ?? null) ?? now()];
        } elseif ($status === 'cancelled' && ($open || $followup->status === 'missed')) {
            $changes['status'] = 'cancelled';
        } elseif ($status === 'pending' && ! $open) {
            $changes += ['status' => $this->openStatus($due ?? Carbon::parse($followup->followup_date)), 'completed_at' => null];
        } elseif ($status === 'pending' && isset($changes['followup_date'])) {
            $changes['status'] = $this->openStatus($due);
        }
        // Only a representative Telecaller can name moves it. "Nobody" there may just mean SetuCRM's
        // person has no Telecaller account, so it never clears the assignee.
        $current = (int) ($followup->assigned_to ?: $lead->assigned_to);
        if ($who && (int) $who->id !== $current) {
            $changes += ['assigned_to' => $who->id, 'assigned_by' => 'manager', 'assign_reason' => 'Reassigned to '.$who->name.' in Telecaller.'];
        }

        if ($changes) {
            Pusher::muted(function () use ($followup, $changes, $lead, $who, $status) {
                $followup->update($changes);
                if (isset($changes['assigned_to']) && ! $lead->assigned_to && \App\CallFollowups\Models\CallFollowupSetting::forAdmin((int) $this->admin->id)->move_lead) {
                    $lead->forceFill(['assigned_to' => $changes['assigned_to']])->save();
                }
                if (($changes['status'] ?? null) === 'completed') {
                    $whatsapp = $followup->type === 'whatsapp';
                    FollowupReport::create([
                        'followup_id' => $followup->id, 'lead_id' => $followup->lead_id, 'outcome_type' => 'Completed in Telecaller',
                        'channel' => $whatsapp ? 'whatsapp' : 'call', 'source' => FollowupReport::SOURCE_FOLLOWUP,
                        'report_note' => $whatsapp ? 'Marked as sent in the Telecaller app.' : 'Marked done in the Telecaller app.',
                        'reported_at' => now(), 'created_by' => $who?->id,
                    ]);
                }
            });
        }
        $this->leadId = $lead->id;
        $this->notes[] = $changes
            ? 'Follow-up #'.$followup->id.' changed in Telecaller ('.implode(', ', array_keys($changes)).').'
            : 'Follow-up #'.$followup->id.' already matches Telecaller.';

        return $changes ? 'processed' : 'ignored';
    }

    // ------------------------------------------------------------------------- leads and stages

    private function linkedLead($telecallerLeadId): ?Lead
    {
        $link = TelecallerLink::lookup('lead', $telecallerLeadId);

        return $link && (int) $link->admin_id === (int) $this->admin->id && $link->lead_id ? Lead::find($link->lead_id) : null;
    }

    private function leadForSetuId($setuLeadId): ?Lead
    {
        return is_numeric($setuLeadId) ? Lead::where('admin_id', $this->admin->id)->find((int) $setuLeadId) : null;
    }

    /** For notes and tasks: the lead's SetuCRM copy, or a new one with just its name and number. */
    private function leadFromTelecallerLead(?array $l): ?Lead
    {
        if (! $l) {
            return null;
        }
        $lead = $this->linkedLead($l['id'] ?? null) ?? $this->leadForSetuId($l['setucrm_lead_id'] ?? null);
        $key = Workspace::phoneKey($l['phone'] ?? null);
        $lead ??= $key ? $this->findLead($key) : null;
        if (! $lead && $key) {
            $lead = $this->createLead($key, $l['name'] ?? null, Workspace::user($this->admin->id, $l['assigned_to'] ?? null), 'Telecaller');
        }
        if ($lead && ! empty($l['id'])) {
            $this->link('lead', $l['id'], $lead, null);
        }

        return $lead;
    }

    /** The newest open lead of the workspace's contact with this number (as the Callyzer webhook finds it). */
    private function findLead(string $key): ?Lead
    {
        $contactIds = $this->contactIdsFor($key);

        return $contactIds->isEmpty() ? null : Lead::where('admin_id', $this->admin->id)->whereIn('contact_id', $contactIds)
            ->orderByRaw("status = 'open' DESC")->orderByDesc('updated_at')->first();
    }

    private function contactIdsFor(string $key)
    {
        return ContactCompanyPhone::whereNull('company_id')->whereNotNull('contact_id')
            ->whereRaw(Workspace::digitsSql('phone').' LIKE ?', ['%'.$key])
            ->whereHas('contact', fn ($q) => $q->where('admin_id', $this->admin->id))
            ->limit(50)->pluck('contact_id');
    }

    /**
     * A new lead for a number SetuCRM doesn't have yet: the workspace's chosen pipeline, else the
     * caller's own pipeline, else the master pipeline; at the chosen first stage, given to the caller.
     */
    private function createLead(string $key, ?string $name, ?User $owner, string $from): Lead
    {
        $pipeline = $this->pipelineFor($owner);
        if (! $pipeline) {
            throw new Refusal('The SetuCRM workspace '.$this->admin->email.' has no pipeline to put new leads in. Create one, then retry.');
        }
        $stageId = $this->stageInPipeline($this->settings->new_lead_stage_id, $pipeline->id)
            ?? PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->orderBy('id')->value('id');
        if (! $stageId) {
            throw new Refusal('Pipeline "'.$pipeline->name.'" has no stages. Add one, then retry.');
        }
        $assignee = $owner?->id ?? $this->settings->default_assignee_id
            ?? DB::table('pipeline_responsibles')->where('pipeline_id', $pipeline->id)->orderBy('id')->value('responsible_id')
            ?? $this->admin->id;

        $label = $this->clean($name);
        $label = $label && strtolower($label) !== 'unknown' ? $label : '+91 '.$key;
        $sourceId = Source::firstOrCreate(['admin_id' => $this->admin->id, 'name' => 'Telecaller'], ['created_by' => $this->admin->id])->id;

        $contactId = $this->contactIdsFor($key)->first();
        if ($contactId && ($known = Contact::whereKey($contactId)->value('name')) && ! $this->isPlaceholder($known) && strtolower($label) === '+91 '.$key) {
            $label = $known;     // a contact SetuCRM already knows by name, without an open lead yet
        }
        if (! $contactId) {
            $contact = Contact::create(['name' => mb_substr($label, 0, 250), 'admin_id' => $this->admin->id, 'created_by' => $owner?->id ?? $this->admin->id, 'source_id' => $sourceId]);
            ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+91'.$key, 'type' => 'Personal']);
            $contactId = $contact->id;
        }

        [$lead, $created] = \App\Services\LeadDuplicateGuard::createOrExisting([
            'contact_id' => $contactId, 'source_id' => $sourceId, 'title' => mb_substr($label, 0, 250),
            'pipeline_id' => $pipeline->id, 'stage_id' => $stageId, 'assigned_to' => $assignee,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);
        if (! $created) {
            return $lead;   // the number / email is already a lead in this project
        }
        $this->history($lead, 'created', 'Lead created from Telecaller ('.$from.')', ['source' => 'telecaller'], $owner);

        return $lead;
    }

    private function pipelineFor(?User $owner): ?Pipeline
    {
        $mine = fn () => Pipeline::where('admin_id', $this->admin->id);

        if ($this->settings->pipeline_id && ($p = $mine()->find($this->settings->pipeline_id))) {
            return $p;
        }
        if ($owner) {
            $id = DB::table('pipeline_responsibles')->where('responsible_id', $owner->id)->orderBy('id')->pluck('pipeline_id');
            if ($id->isNotEmpty() && ($p = $mine()->whereIn('id', $id)->orderBy('id')->first())) {
                return $p;
            }
        }

        return $mine()->orderByDesc('is_master')->orderBy('id')->first();
    }

    /**
     * Moves the lead by the first trigger that has a rule. A rule's stage is matched to the same
     * stage in the lead's own pipeline. "Only forward" rules never move a lead back.
     */
    private function move(Lead $lead, array $triggers, ?User $by, string $why, Carbon $happenedAt): void
    {
        foreach ($triggers as $trigger) {
            $rule = $this->settings->rule($trigger);
            if (! $rule) {
                continue;
            }
            $target = $this->stageInPipeline($rule['stage_id'], $lead->pipeline_id);
            if (! $target) {
                $this->notes[] = 'No stage in this lead\'s pipeline matches the rule for '.$trigger.'.';

                return;
            }
            if ((int) $target === (int) $lead->stage_id) {
                return;
            }
            $from = PiplelineStages::find($lead->stage_id);
            $to = PiplelineStages::find($target);
            if ($rule['forward_only'] && $from && $to && (int) $to->position < (int) $from->position) {
                $this->notes[] = 'Stays in "'.$from->name.'": the rule for '.$trigger.' only moves leads forward.';

                return;
            }

            $lead->update(['stage_id' => $target]);
            $this->history($lead, 'stage_changed', 'Moved to "'.$to->name.'" by Telecaller ('.$why.')', [
                'from' => $from?->id, 'from_name' => $from?->name, 'to' => $target, 'source' => 'telecaller', 'trigger' => $trigger,
            ], $by);
            $this->notes[] = 'Moved from "'.($from->name ?? '—').'" to "'.$to->name.'".';

            // Stage automations (WhatsApp, SMS, follow-ups) only for recent activity, not for older records sent later.
            if ($happenedAt->gte(now()->subHours((int) config('telecaller.automation_window_hours', 24)))) {
                // A stage change cancels the lead's open follow-ups; the ones from Telecaller are still open there, so they stay.
                $open = Followup::where('lead_id', $lead->id)->whereIn('status', ['pending', 'in_progress'])
                    ->whereIn('id', TelecallerLink::where('lead_id', $lead->id)->whereNotNull('followup_id')->select('followup_id'))
                    ->pluck('status', 'id');
                event(new LeadStageChanged($lead->fresh()));
                foreach ($open as $id => $status) {
                    Followup::whereKey($id)->where('status', 'cancelled')->update(['status' => $status, 'stage_id' => $target]);
                }
            }

            return;
        }
    }

    /** The given stage, or the stage with the same master stage, inside this pipeline. */
    private function stageInPipeline(?int $stageId, ?int $pipelineId): ?int
    {
        if (! $stageId || ! $pipelineId) {
            return null;
        }
        $stage = PiplelineStages::find($stageId);
        if (! $stage) {
            return null;
        }
        if ((int) $stage->pipeline_id === (int) $pipelineId) {
            return $stage->id;
        }
        $masterId = $stage->master_stage_id ?? $stage->id;

        return PiplelineStages::where('pipeline_id', $pipelineId)
            ->where(fn ($q) => $q->where('master_stage_id', $masterId)->orWhere('id', $masterId))
            ->value('id')
            ?? PiplelineStages::where('pipeline_id', $pipelineId)->whereRaw('LOWER(name) = ?', [mb_strtolower($stage->name)])->value('id');
    }

    /** A call's lead with only a number as its name gets the customer's name once Telecaller knows it. */
    private function nameFromCall(Lead $lead, ?string $name): void
    {
        $name = $this->clean($name);
        if (! $name || strtolower($name) === 'unknown') {
            return;
        }
        $contact = $lead->contact;
        if ($contact && $this->isPlaceholder($contact->name)) {
            $contact->update(['name' => $name]);
        }
        if ($this->isPlaceholder($lead->title)) {
            $lead->update(['title' => $name]);
        }
    }

    // ---------------------------------------------------------------------------------- helpers

    private function history(Lead $lead, string $action, string $description, array $meta = [], ?User $by = null, ?Carbon $at = null): LeadHistory
    {
        $h = new LeadHistory(['lead_id' => $lead->id, 'user_id' => $by?->id, 'action' => $action, 'description' => $description, 'meta' => $meta ?: null]);
        if ($at) {
            $h->created_at = $at;
        }
        $h->save();

        return $h;
    }

    private function link(string $kind, $externalId, Lead $lead, $remoteUpdatedAt, array $extra = []): void
    {
        if (! $externalId) {
            return;
        }
        TelecallerLink::updateOrCreate(['kind' => $kind, 'external_id' => (int) $externalId], array_filter([
            'admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'remote_updated_at' => $this->time($remoteUpdatedAt),
        ], fn ($v) => $v !== null) + $extra);
    }

    private function openStatus(Carbon $due): string
    {
        return $due->isToday() ? 'in_progress' : 'pending';
    }

    private function ignored(string $message): string
    {
        $this->notes[] = $message;

        return 'ignored';
    }

    private function time($value): ?Carbon
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function clean($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** "Unknown", an empty name or just a phone number: a name nobody chose. */
    private function isPlaceholder(?string $name): bool
    {
        $name = trim((string) $name);

        return $name === '' || strtolower($name) === 'unknown' || preg_match('/^[\d\s+()\-.]+$/', $name) === 1;
    }
}
