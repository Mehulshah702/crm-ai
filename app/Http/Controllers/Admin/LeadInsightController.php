<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallReport;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\LeadOrder;
use App\Models\LeadReminder;
use App\Models\Notes;
use App\Models\WhatsappMessage;
use App\SetuGroups\Services\Shares;
use App\Support\AiLeadCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only views of a lead for the lead panel's extra tabs:
 * "AI Lead Card", "Summary" and "Call Record".
 */
class LeadInsightController extends Controller
{
    private const CALL_ACTIONS = ['call_answered', 'call_missed', 'incoming_missed'];

    /** PATCH /leads/{lead}/ai — the lead panel's AI on/off toggle. */
    public function setAi(\Illuminate\Http\Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);
        abort_unless(auth()->user()->can('lead.edit'), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);

        \App\Services\LeadAi::set($lead, (bool) $data['enabled'], auth()->id());

        return response()->json([
            'success' => true,
            'ai_enabled' => (bool) $lead->fresh()->ai_enabled,
            'message' => $data['enabled'] ? 'AI switched on for this lead.' : 'AI switched off for this lead.',
        ]);
    }

    /** GET /leads/{lead}/ai-card — the newest AI Lead Card, parsed. */
    public function aiCard(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        $note = AiLeadCard::latestFor($lead->id);
        if (! $note) {
            return response()->json(['success' => true, 'card' => null]);
        }

        return response()->json([
            'success' => true,
            'card' => [
                'id' => $note->id,
                'text' => $note->note,
                'parsed' => AiLeadCard::parse($note->note),
                'created_at' => optional($note->created_at)->toIso8601String(),
                'updated_at' => optional($note->updated_at)->toIso8601String(),
                'versions' => Notes::where('lead_id', $lead->id)->where('note', 'like', AiLeadCard::PREFIX.'%')->count(),
            ],
        ]);
    }

    /** POST /leads/{lead}/ai-card — write a new AI Lead Card by hand. */
    public function storeAiCard(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');

        $text = $this->cardText($request);

        $note = Notes::create([
            'lead_id' => $lead->id,
            'pipeline_id' => $lead->pipeline_id,
            'created_by' => auth()->id(),
            'note' => $text,
        ]);

        // Same timeline row a note gets; the panel hides it because of the prefix.
        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'note_added',
            'description' => $text,
            'meta' => ['note_id' => $note->id],
        ]);

        return response()->json(['success' => true, 'id' => $note->id]);
    }

    /** PUT /leads/{lead}/ai-card/{note} — edit a card. */
    public function updateAiCard(Request $request, Lead $lead, Notes $note): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');
        $this->assertCardOf($lead, $note);

        $text = $this->cardText($request);
        $note->update(['note' => $text]);

        LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'note_added')
            ->where('meta->note_id', $note->id)
            ->update(['description' => $text]);

        return response()->json(['success' => true]);
    }

    /** DELETE /leads/{lead}/ai-card/{note} — delete a card (the previous version, if any, shows again). */
    public function destroyAiCard(Lead $lead, Notes $note): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');
        $this->assertCardOf($lead, $note);

        LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'note_added')
            ->where('meta->note_id', $note->id)
            ->delete();
        $note->delete();

        return response()->json(['success' => true]);
    }

    private const SUMMARY_PREFIX = '[LEAD SUMMARY]';

    private function summaryNote(int $leadId): ?Notes
    {
        return Notes::where('lead_id', $leadId)->where('note', 'like', self::SUMMARY_PREFIX.'%')
            ->orderByDesc('updated_at')->orderByDesc('id')->first();
    }

    /** POST /leads/{lead}/summary-note — write the lead's own summary. */
    public function storeSummaryNote(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');
        $text = $this->summaryText($request);

        $note = Notes::create([
            'lead_id' => $lead->id, 'pipeline_id' => $lead->pipeline_id,
            'created_by' => auth()->id(), 'note' => $text,
        ]);
        LeadHistory::create([
            'lead_id' => $lead->id, 'user_id' => auth()->id(), 'action' => 'note_added',
            'description' => $text, 'meta' => ['note_id' => $note->id],
        ]);

        return response()->json(['success' => true, 'id' => $note->id]);
    }

    /** PUT /leads/{lead}/summary-note/{note} */
    public function updateSummaryNote(Request $request, Lead $lead, Notes $note): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');
        $this->assertSummaryOf($lead, $note);
        $text = $this->summaryText($request);

        $note->update(['note' => $text]);
        LeadHistory::where('lead_id', $lead->id)->where('action', 'note_added')
            ->where('meta->note_id', $note->id)->update(['description' => $text]);

        return response()->json(['success' => true]);
    }

    /** DELETE /leads/{lead}/summary-note/{note} */
    public function destroySummaryNote(Lead $lead, Notes $note): JsonResponse
    {
        $this->authorizeLead($lead, 'lead.edit');
        $this->assertSummaryOf($lead, $note);

        LeadHistory::where('lead_id', $lead->id)->where('action', 'note_added')
            ->where('meta->note_id', $note->id)->delete();
        $note->delete();

        return response()->json(['success' => true]);
    }

    private function summaryText(Request $request): string
    {
        $request->validate(['text' => 'required|string|max:20000']);
        $text = trim($request->input('text'));

        return str_starts_with($text, self::SUMMARY_PREFIX) ? $text : self::SUMMARY_PREFIX."\n".$text;
    }

    private function assertSummaryOf(Lead $lead, Notes $note): void
    {
        abort_unless((int) $note->lead_id === (int) $lead->id && str_starts_with(ltrim($note->note), self::SUMMARY_PREFIX), 404);
    }

    /** Validated card text, always carrying the "[AI LEAD CARD]" prefix. */
    private function cardText(Request $request): string
    {
        $request->validate(['text' => 'required|string|max:20000']);

        $text = trim($request->input('text'));
        if (! AiLeadCard::isCard($text)) {
            $text = AiLeadCard::PREFIX."\n".$text;
        }

        return $text;
    }

    private function assertCardOf(Lead $lead, Notes $note): void
    {
        abort_unless((int) $note->lead_id === (int) $lead->id && AiLeadCard::isCard($note->note), 404);
    }

    /**
     * GET /leads/{lead}/call-records — every call on the lead (Telecaller,
     * Callyzer, manual call logs), newest first, each with its call report,
     * AI summary and — for Telecaller calls — the full transcript inline.
     */
    public function callRecords(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        $logs = LeadHistory::where('lead_id', $lead->id)
            ->whereIn('action', self::CALL_ACTIONS)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $reports = CallReport::whereIn('lead_history_id', $logs->pluck('id'))->get()->keyBy('lead_history_id');

        $transcripts = collect();
        if (Schema::hasTable('telecaller_calls')) {
            $transcripts = DB::table('telecaller_calls')
                ->whereIn('lead_history_id', $logs->pluck('id'))
                ->get(['lead_history_id', 'payload'])
                ->mapWithKeys(function ($row) {
                    $payload = json_decode((string) $row->payload, true) ?: [];
                    $summary = $payload['summary'] ?? [];

                    return [$row->lead_history_id => [
                        'transcript' => $summary['transcript'] ?? null,
                        'summary_text' => $summary['text'] ?? null,
                        'language' => $summary['language'] ?? null,
                    ]];
                });
        }

        $records = $logs->map(function (LeadHistory $log) use ($reports, $transcripts) {
            $report = $reports->get($log->id);
            $extra = $transcripts->get($log->id, []);

            return [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'user' => $log->user ? $log->user->name : 'System',
                'meta' => $log->meta,
                'created_at' => $log->created_at->diffForHumans(),
                'created_at_full' => $log->created_at->toIso8601String(),
                'call_report' => $report ? ['outcome_type' => $report->outcome_type, 'notes' => $report->notes] : null,
                'transcript' => $extra['transcript'] ?? null,
                'summary_text' => $extra['summary_text'] ?? null,
                'language' => $extra['language'] ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'records' => $records,
            'counts' => [
                'total' => $records->count(),
                'answered' => $records->where('action', 'call_answered')->count(),
                'missed' => $records->where('action', '!=', 'call_answered')->count(),
            ],
        ]);
    }

    /** GET /leads/{lead}/summary — one-screen overview of the lead. */
    public function summary(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        $lead->load(['contact.phones', 'contact.emails', 'stage', 'assignee', 'source', 'tags']);
        $pipeline = $lead->pipeline()->withoutGlobalScopes()->first();
        $contact = $lead->contact;
        $now = now();

        // Stage — when the lead entered the current one.
        $lastStageMove = LeadHistory::where('lead_id', $lead->id)->where('action', 'stage_changed')->latest('id')->first();
        $inStageSince = $lastStageMove ? $lastStageMove->created_at : $lead->created_at;

        // Calls.
        $calls = LeadHistory::where('lead_id', $lead->id)->whereIn('action', self::CALL_ACTIONS)->orderByDesc('created_at')->get(['id', 'action', 'meta', 'created_at']);
        $answered = $calls->where('action', 'call_answered');
        $lastCall = $calls->first();
        $lastAnswered = $answered->first();
        $talkSeconds = $answered->sum(fn ($c) => (int) ($c->meta['call_duration'] ?? 0));
        $lastCallAi = null;
        foreach ($answered as $c) {
            $s = $c->meta['summary'] ?? null;
            if (is_array($s) && ($s['status'] ?? null) === 'done' && ! empty($s['overview'])) {
                $lastCallAi = ['overview' => $s['overview'], 'sentiment' => $s['sentiment'] ?? null, 'at' => $c->created_at->toIso8601String()];
                break;
            }
        }

        // Notes (the AI card is not a note for this purpose).
        $notesQuery = Notes::where('lead_id', $lead->id)->where('note', 'not like', AiLeadCard::PREFIX.'%')->where('note', 'not like', self::SUMMARY_PREFIX.'%');
        $notesCount = (clone $notesQuery)->count();
        $lastNote = (clone $notesQuery)->latest('id')->first();

        // WhatsApp (Cloud API) and WhatsApp Lite.
        $wa = WhatsappMessage::where('lead_id', $lead->id);
        $waIn = (clone $wa)->where('direction', 'inbound')->count();
        $waOut = (clone $wa)->where('direction', '!=', 'inbound')->count();
        $waLast = (clone $wa)->latest('id')->first(['direction', 'body', 'template_name', 'created_at']);

        $liteIn = $liteOut = 0;
        $liteLast = null;
        if (Schema::hasTable('walite_messages') && Schema::hasTable('walite_chats')) {
            $lite = DB::table('walite_messages as m')->join('walite_chats as c', 'c.id', '=', 'm.chat_id')->where('c.lead_id', $lead->id);
            $liteIn = (clone $lite)->where('m.from_me', 0)->count();
            $liteOut = (clone $lite)->where('m.from_me', 1)->count();
            $liteLast = (clone $lite)->orderByDesc('m.id')->first(['m.from_me', 'm.body', 'm.type', 'm.created_at']);
        }

        // Follow-ups.
        $followups = Followup::where('lead_id', $lead->id);
        $openFollowups = (clone $followups)->whereIn('status', ['pending', 'in_progress'])->count();
        $missedFollowups = (clone $followups)->where('status', 'missed')->count();
        $doneFollowups = (clone $followups)->where('status', 'completed')->count();
        $nextFollowup = (clone $followups)->whereIn('status', ['pending', 'in_progress'])->orderBy('followup_date')->first(['type', 'title', 'followup_date', 'priority']);

        // Reminders, orders.
        $openReminders = LeadReminder::where('lead_id', $lead->id)->where('status', '!=', 'done')->count();
        $nextReminder = LeadReminder::where('lead_id', $lead->id)->where('status', '!=', 'done')->orderBy('remind_at')->first(['remind_at', 'details']);
        $orders = LeadOrder::where('lead_id', $lead->id);
        $orderCount = (clone $orders)->count();
        $orderTotal = (float) (clone $orders)->sum('order_value');
        $lastOrder = (clone $orders)->latest('date')->first(['date', 'order_value']);

        $lastActivity = LeadHistory::where('lead_id', $lead->id)->latest('created_at')->first(['action', 'description', 'created_at']);

        // The AI card's judgement, when one exists.
        $judgement = null;
        if ($card = AiLeadCard::latestFor($lead->id)) {
            $f = AiLeadCard::parse($card->note)['fields'];
            $judgement = array_filter([
                'Wants' => $f['wants'] ?? null,
                'Concerns' => $f['concerns'] ?? null,
                'Next step' => $f['next step'] ?? null,
                'Temperature' => $f['temperature'] ?? null,
                'Discussed' => $f['discussed'] ?? null,
            ], fn ($v) => AiLeadCard::filled($v));
        }

        $age = $lead->created_at->diffInDays($now);
        $stageDays = $inStageSince->diffInDays($now);

        // A short narrative built from the facts above.
        $sentences = [];
        $sentences[] = sprintf(
            '%s has been a lead for %s and is %s in %s › %s (for %s).',
            $contact->name ?? $lead->title,
            $age === 0 ? 'less than a day' : $age.' day'.($age === 1 ? '' : 's'),
            $lead->status === 'open' ? 'open' : strtoupper($lead->status),
            $pipeline->name ?? '-',
            $lead->stage->name ?? '-',
            $stageDays === 0 ? 'today' : $stageDays.' day'.($stageDays === 1 ? '' : 's')
        );
        if ($calls->count()) {
            $sentences[] = sprintf(
                '%d call%s so far: %d answered, %d not answered%s.',
                $calls->count(), $calls->count() === 1 ? '' : 's', $answered->count(), $calls->count() - $answered->count(),
                $talkSeconds ? ', '.$this->duration($talkSeconds).' talk time' : ''
            );
        } else {
            $sentences[] = 'No calls recorded yet.';
        }
        $msgTotal = $waIn + $waOut + $liteIn + $liteOut;
        $sentences[] = $msgTotal
            ? sprintf('%d WhatsApp message%s (%d received, %d sent).', $msgTotal, $msgTotal === 1 ? '' : 's', $waIn + $liteIn, $waOut + $liteOut)
            : 'No WhatsApp conversation yet.';
        $sms = \App\SetuSms\SmsFacts::stats($lead->id);
        if ($sms) {
            $sentences[] = sprintf('%d SMS (%d received, %d sent).', $sms['received'] + $sms['sent'], $sms['received'], $sms['sent']);
        }
        if ($orderCount) {
            $sentences[] = sprintf('%d order%s worth ₹%s.', $orderCount, $orderCount === 1 ? '' : 's', number_format($orderTotal, 2));
        }
        if ($nextFollowup) {
            $sentences[] = sprintf('Next follow-up: %s on %s.', ucfirst($nextFollowup->type), Carbon::parse($nextFollowup->followup_date)->format('d M Y'));
        } elseif ($lead->status === 'open') {
            $sentences[] = 'No follow-up is scheduled.';
        }
        if ($lastCallAi) {
            $sentences[] = 'Last call: '.$lastCallAi['overview'];
        }

        $iso = fn ($d) => $d ? Carbon::parse($d)->toIso8601String() : null;

        return response()->json([
            'success' => true,
            'summary' => [
                'narrative' => implode(' ', $sentences),
                'lead' => [
                    'id' => $lead->id,
                    'title' => $lead->title,
                    'status' => $lead->status,
                    'priority' => $lead->priority,
                    'value' => $lead->value,
                    'pipeline' => $pipeline->name ?? null,
                    'stage' => $lead->stage->name ?? null,
                    'in_stage_since' => $iso($inStageSince),
                    'assigned_to' => $lead->assignee->name ?? null,
                    'source' => $lead->source->name ?? null,
                    'tags' => $lead->tags->pluck('name')->values(),
                    'created_at' => $iso($lead->created_at),
                    'age_days' => $age,
                ],
                'contact' => [
                    'name' => $contact->name ?? null,
                    'phones' => $contact ? $contact->phones->pluck('phone')->values() : [],
                    'emails' => $contact ? $contact->emails->pluck('email')->values() : [],
                    'location' => $contact ? implode(', ', array_filter([$contact->city, $contact->district, $contact->state, $contact->country])) : null,
                ],
                'calls' => [
                    'total' => $calls->count(),
                    'answered' => $answered->count(),
                    'missed' => $calls->count() - $answered->count(),
                    'talk_time' => $this->duration($talkSeconds),
                    'last_at' => $iso($lastCall?->created_at),
                    'last_answered_at' => $iso($lastAnswered?->created_at),
                    'last_ai' => $lastCallAi,
                ],
                'whatsapp' => [
                    'received' => $waIn + $liteIn,
                    'sent' => $waOut + $liteOut,
                    'last' => $this->lastMessage($waLast, $liteLast),
                ],
                'sms' => $sms,   // Messenger tab (Setu-SMS): counts and the latest SMS, null when there is no conversation
                'followups' => [
                    'open' => $openFollowups,
                    'missed' => $missedFollowups,
                    'completed' => $doneFollowups,
                    'next' => $nextFollowup ? [
                        'type' => $nextFollowup->type, 'title' => $nextFollowup->title,
                        'date' => $iso($nextFollowup->followup_date), 'priority' => $nextFollowup->priority,
                    ] : null,
                ],
                'reminders' => [
                    'open' => $openReminders,
                    'next' => $nextReminder ? ['at' => $iso($nextReminder->remind_at), 'details' => $nextReminder->details] : null,
                ],
                'orders' => [
                    'count' => $orderCount,
                    'total' => round($orderTotal, 2),
                    'last' => $lastOrder ? ['date' => $iso($lastOrder->date), 'value' => (float) $lastOrder->order_value] : null,
                ],
                'notes' => [
                    'count' => $notesCount,
                    'last' => $lastNote ? ['text' => mb_strimwidth($lastNote->note, 0, 400, '…'), 'at' => $iso($lastNote->created_at)] : null,
                ],
                'last_activity' => $lastActivity ? [
                    'action' => $lastActivity->action,
                    'description' => mb_strimwidth((string) $lastActivity->description, 0, 200, '…'),
                    'at' => $iso($lastActivity->created_at),
                ] : null,
                'ai_judgement' => $judgement ?: null,
                'manual' => ($m = $this->summaryNote($lead->id)) ? [
                    'id' => $m->id,
                    'text' => trim(substr(ltrim($m->note), strlen(self::SUMMARY_PREFIX))),
                    'updated_at' => optional($m->updated_at)->toIso8601String(),
                ] : null,
            ],
        ]);
    }

    private function lastMessage($wa, $lite): ?array
    {
        $candidates = [];
        if ($wa) {
            $candidates[] = [
                'direction' => $wa->direction === 'inbound' ? 'received' : 'sent',
                'text' => $wa->body ?: ($wa->template_name ? 'Template: '.$wa->template_name : ''),
                'at' => Carbon::parse($wa->created_at),
            ];
        }
        if ($lite) {
            $candidates[] = [
                'direction' => $lite->from_me ? 'sent' : 'received',
                'text' => $lite->body ?: ucfirst((string) $lite->type),
                'at' => Carbon::parse($lite->created_at),
            ];
        }
        if (! $candidates) {
            return null;
        }
        usort($candidates, fn ($a, $b) => $b['at'] <=> $a['at']);
        $m = $candidates[0];
        $m['text'] = mb_strimwidth((string) $m['text'], 0, 200, '…');
        $m['at'] = $m['at']->toIso8601String();

        return $m;
    }

    private function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0s';
        }
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return trim(($h ? $h.'h ' : '').($m ? $m.'m ' : '').($h ? '' : $s.'s'));
    }

    /** Same rule as the lead panel's other endpoints (LeadController::authorizeLeadAccess). */
    private function authorizeLead(Lead $lead, string $permission = 'lead.view'): void
    {
        $user = auth()->user();
        abort_unless($user && $user->can($permission), 403);

        $adminId = $user->admin_id ?? $user->id;
        abort_unless((int) $lead->admin_id === (int) $adminId, 403);

        $privileged = $user->id === $adminId
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Super Admin', 'Admin', 'Manager']));
        if ($privileged || (int) $lead->assigned_to === (int) $user->id) {
            return;
        }

        $responsible = DB::table('pipeline_responsibles')
            ->where('pipeline_id', $lead->pipeline_id)
            ->where('responsible_id', $user->id)
            ->exists();

        $shared = class_exists(Shares::class)
            && in_array($lead->id, Shares::sharedLeadIds($user));

        abort_unless($responsible || $shared || $lead->openableAsDatasourceBy($user), 403);
    }
}
