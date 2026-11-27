<?php

namespace App\BulkGate\Changes;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Services\Webhooks\WebhookPayload;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * call.logged — one event per phone call, whichever app reported it:
 *
 *  - Telecaller and Callyzer both file a call as a call card (a lead_histories row whose
 *    meta has call_duration). Telecaller reuses Callyzer's card for the same call, so
 *    observing the card's creation gives one event per call. subject_id = the card id.
 *  - The Setu Pro app writes setu_calls rows; Calls::log() calls setuCall() for a new
 *    row. subject_id = the setu_calls id.
 */
class CallChanges
{
    /** LeadHistory observer. */
    public function created(LeadHistory $history): void
    {
        if (Observers::off()) {
            return;
        }
        $meta = is_array($history->meta) ? $history->meta : (json_decode((string) $history->meta, true) ?: []);
        if (! array_key_exists('call_duration', $meta) || ! $history->lead_id) {
            return;
        }
        $leadId = (int) $history->lead_id;
        $source = ($meta['source'] ?? null) === 'telecaller' ? 'telecaller' : (isset($meta['callyzer_id']) ? 'callyzer' : 'call_card');
        $direction = strtolower((string) ($meta['direction'] ?? $meta['call_type'] ?? ''));

        ChangeLog::record(Observers::leadCompany($leadId), 'call.logged', 'call', (int) $history->id, $leadId, fn () => [
            'call' => [
                'id' => (int) $history->id,
                'source' => $source,
                'external_id' => $meta['callyzer_id'] ?? null,
                'telecaller_call_id' => isset($meta['telecaller_call_id']) ? (int) $meta['telecaller_call_id'] : null,
                'lead_id' => $leadId,
                'lead_history_id' => (int) $history->id,
                'direction' => self::direction($direction),
                'status' => $meta['call_status'] ?? ((int) $meta['call_duration'] > 0 ? 'answered' : 'missed'),
                'result' => $history->action,
                'phone' => $meta['customer_number'] ?? null,
                'customer_name' => $meta['customer_name'] ?? null,
                'agent' => $history->user_id ? WebhookPayload::userRef((int) $history->user_id) : null,
                'agent_number' => $meta['agent_number'] ?? null,
                'started_at' => optional($history->created_at)->toIso8601String(),
                'duration_sec' => (int) $meta['call_duration'],
                'recording_url' => $meta['recording_url'] ?? null,
                'description' => $history->description,
            ],
            'lead' => self::lead($leadId),
        ]);
    }

    /** Call right after a NEW setu_calls row is inserted (Setu Pro app). */
    public static function setuCall(int $callId): void
    {
        if (Observers::off()) {
            return;
        }
        $c = DB::table('setu_calls')->where('id', $callId)->first();
        if (! $c || ! empty($c->is_test)) {
            return;
        }
        $leadId = $c->lead_id ? (int) $c->lead_id : null;

        ChangeLog::record((int) $c->admin_id, 'call.logged', 'call', (int) $c->id, $leadId, fn () => [
            'call' => [
                'id' => (int) $c->id,
                'source' => 'setu_pro',
                'external_id' => $c->external_id,
                'lead_id' => $leadId,
                'direction' => self::direction((string) $c->direction),
                'status' => $c->status,
                'phone' => $c->phone,
                'agent' => $c->user_id ? WebhookPayload::userRef((int) $c->user_id) : null,
                'started_at' => $c->started_at ? Carbon::parse($c->started_at)->toIso8601String() : null,
                'duration_sec' => (int) $c->duration_sec,
                'created_lead' => (bool) $c->created_lead,
            ],
            'lead' => $leadId ? self::lead($leadId) : null,
        ]);
    }

    /** inbound | outbound | null, from the many spellings the call apps use. */
    private static function direction(string $d): ?string
    {
        return match (true) {
            in_array($d, ['in', 'incoming', 'inbound', 'missed', 'incoming_missed'], true) => 'inbound',
            in_array($d, ['out', 'outgoing', 'outbound'], true) => 'outbound',
            default => null,
        };
    }

    private static function lead(int $leadId): ?array
    {
        $lead = Lead::withoutGlobalScopes()->with('contact')->find($leadId);

        return $lead ? WebhookPayload::leadSummary($lead) : null;
    }
}
