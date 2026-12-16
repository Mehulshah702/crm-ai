<?php

namespace App\Telecaller\Services;

use App\Models\Lead;
use App\Models\User;
use App\Telecaller\Models\TelecallerCall;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * The calls a Telecaller phone answered by itself ("night calls"): the query behind the Night calls page and the MCP tool,
 * and one row as both show it (what the caller said, the recording, the lead).
 */
class NightCalls
{
    /** Night calls of a workspace started between two days (both included), newest first. $viewer limits it to the leads that person may see. */
    public static function query(int $adminId, Carbon $from, Carbon $to, ?User $viewer = null): Builder
    {
        $q = TelecallerCall::where('admin_id', $adminId)->where('answered_by', 'ai')
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderByDesc('started_at')->orderByDesc('id');

        if ($viewer && (int) $viewer->id !== $adminId) {
            $q->whereIn('lead_id', Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo($viewer)->select('id'));
        }

        return $q;
    }

    /** @return array<int, Lead> by id */
    public static function leadsFor(iterable $rows): array
    {
        $ids = collect($rows)->pluck('lead_id')->filter()->unique()->values();

        return $ids->isEmpty() ? [] : Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->with('contact:id,name')
            ->whereIn('id', $ids)->get(['id', 'title', 'pipeline_id', 'contact_id', 'assigned_to'])->keyBy('id')->all();
    }

    public static function present(TelecallerCall $row, ?Lead $lead): array
    {
        $p = (array) $row->payload;
        $night = is_array($p['night_ai'] ?? null) ? $p['night_ai'] : [];
        $message = is_array($night['message'] ?? null) ? $night['message'] : null;
        $captured = $message && ! empty($message['message_captured']);

        $name = trim((string) ($message['caller_name'] ?? '')) ?: trim((string) ($lead?->contact?->name ?? ''));
        $said = match (true) {
            $message === null => ! empty($night['has_recording']) ? 'The recording is being read.' : 'No recording of the call was found.',
            ! $captured => 'The caller left no message.',
            default => trim((string) ($message['summary'] ?? '')) ?: trim((string) ($message['need'] ?? '')),
        };

        return [
            'call_id' => (int) $row->telecaller_call_id,
            'at' => $row->started_at?->toIso8601String(),
            'number' => (string) ($p['customer']['number_raw'] ?? $p['customer']['number'] ?? $row->customer_number),
            'caller_name' => $name !== '' && strcasecmp($name, 'unknown') !== 0 ? $name : null,
            'lead_id' => $lead?->id,
            'lead_title' => $lead?->title,
            'lead_url' => $lead && $lead->pipeline_id ? route('admin.pipelines.index', ['pipeline_id' => $lead->pipeline_id, 'lead_id' => $lead->id]) : null,
            'outcome' => $night['outcome_label'] ?? null,
            'message_captured' => $captured,
            'said' => $said,
            'town' => $captured ? ($message['town'] ?? null) : null,
            'need' => $captured ? ($message['need'] ?? null) : null,
            'best_time' => $captured ? ($message['best_time'] ?? null) : null,
            'urgent' => $captured && ($message['urgency'] ?? 'normal') === 'high',
            'recording_url' => $p['recording']['audio_url'] ?? null,
            'recording_page' => $p['recording']['url'] ?? null,
        ];
    }
}
