<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The newest thing that happened on each lead, for the board cards:
 * a timeline entry (stage move, call, follow-up, Data Source submission …),
 * a note, or a WhatsApp message in or out. One grouped query per source.
 */
class LastAction
{
    /** @return array<int, array{text: string, who: ?string, kind: string, at: string, ago: string}> */
    public static function for(array $leadIds): array
    {
        $leadIds = array_values(array_filter(array_map('intval', $leadIds)));
        if (! $leadIds) {
            return [];
        }

        $found = [];   // lead_id => [Carbon at, kind, text, user_id]
        $keep = function (int $leadId, $at, string $kind, string $text, $userId) use (&$found) {
            if (! $at || trim($text) === '') {
                return;
            }
            $at = Carbon::parse($at);
            if (! isset($found[$leadId]) || $at->gt($found[$leadId][0])) {
                $found[$leadId] = [$at, $kind, $text, $userId ? (int) $userId : null];
            }
        };

        $latest = fn (string $table, string $col = 'lead_id') => DB::table($table)->whereIn($col, $leadIds)->groupBy($col)->selectRaw('MAX(id)');

        try {
            foreach (DB::table('lead_histories')->whereIn('id', $latest('lead_histories'))->get(['lead_id', 'action', 'description', 'user_id', 'created_at']) as $h) {
                $keep((int) $h->lead_id, $h->created_at, (string) $h->action, (string) $h->description, $h->user_id);
            }
        } catch (\Throwable $e) {
        }

        try {
            foreach (DB::table('notes')->whereIn('id', $latest('notes'))->get(['lead_id', 'note', 'created_by', 'created_at']) as $n) {
                $keep((int) $n->lead_id, $n->created_at, 'note', 'Note: ' . $n->note, $n->created_by);
            }
        } catch (\Throwable $e) {
        }

        try {
            $ids = DB::table('whatsapp_messages')->whereIn('lead_id', $leadIds)->groupBy('lead_id')->selectRaw('MAX(id)');
            foreach (DB::table('whatsapp_messages')->whereIn('id', $ids)->get(['lead_id', 'direction', 'body', 'template_name', 'created_at']) as $m) {
                $body = trim((string) $m->body) !== '' ? $m->body : ($m->template_name ? 'template ' . $m->template_name : 'message');
                $keep((int) $m->lead_id, $m->created_at, 'whatsapp', ($m->direction === 'inbound' ? 'WhatsApp reply: ' : 'WhatsApp sent: ') . $body, null);
            }
        } catch (\Throwable $e) {
        }

        try {
            $ids = DB::table('walite_messages as m')->join('walite_chats as c', 'c.id', '=', 'm.chat_id')
                ->whereIn('c.lead_id', $leadIds)->where('m.is_history', false)->groupBy('c.lead_id')->selectRaw('MAX(m.id)');
            $rows = DB::table('walite_messages as m')->join('walite_chats as c', 'c.id', '=', 'm.chat_id')->whereIn('m.id', $ids)
                ->get(['c.lead_id', 'm.from_me', 'm.type', 'm.body', 'm.media_name', 'm.sent_by_user_id', 'm.sent_at', 'm.created_at']);
            $icons = ['image' => 'Photo', 'video' => 'Video', 'audio' => 'Voice note', 'document' => 'Document', 'sticker' => 'Sticker'];
            foreach ($rows as $m) {
                $body = trim((string) $m->body) !== '' ? $m->body : ($m->media_name ?: ($icons[$m->type] ?? 'message'));
                $keep((int) $m->lead_id, $m->sent_at ?: $m->created_at, 'whatsapp', ($m->from_me ? 'WhatsApp sent: ' : 'WhatsApp reply: ') . $body, $m->from_me ? $m->sent_by_user_id : null);
            }
        } catch (\Throwable $e) {
        }

        $userIds = array_filter(array_column($found, 3));
        $names = $userIds ? DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id') : collect();

        $out = [];
        foreach ($found as $leadId => [$at, $kind, $text, $userId]) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text))));
            $out[$leadId] = [
                'text' => mb_strimwidth($text, 0, 140, '…'),
                'who'  => $userId ? ($names[$userId] ?? null) : null,
                'kind' => $kind,
                'at'   => $at->toIso8601String(),
                'ago'  => $at->min(now())->diffForHumans(null, true, true),
            ];
        }

        return $out;
    }
}
