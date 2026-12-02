<?php

namespace App\SetuSms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a lead's SMS conversation (Setu-SMS' tables, same database) adds to the places that describe a lead: the Summary tab, the AI Lead Card, Setu AI and the
 * MCP tools. READ ONLY, and only the chats linked to the lead. Messages that never left (failed) and the history the phone imported are left out, since the
 * customer never got / this is not part of the conversation. Everything returns "nothing" when Setu-SMS' tables are not on this database (the link was never installed).
 */
class SmsFacts
{
    private static ?bool $tables = null;

    public static function available(): bool
    {
        return self::$tables ??= Schema::hasTable('sms_messages') && Schema::hasTable('sms_threads');
    }

    /** Forget whether Setu-SMS' tables exist (tests create them part-way). */
    public static function forget(): void
    {
        self::$tables = null;
    }

    private static function base(int $leadId)
    {
        return DB::table('sms_messages as m')->join('sms_threads as t', 't.id', '=', 'm.thread_id')->where('t.lead_id', $leadId)->where('m.is_history', 0)->where('m.status', '!=', 'failed');
    }

    /** @return array{received: int, sent: int, last: ?array{direction: string, text: string, at: string, by: string}}|null null when there is no SMS conversation */
    public static function stats(int $leadId): ?array
    {
        if (! self::available()) {
            return null;
        }
        $received = (clone self::base($leadId))->where('m.direction', 'in')->count();
        $sent = (clone self::base($leadId))->where('m.direction', 'out')->whereIn('m.status', ['sent', 'delivered'])->count();
        if (! $received && ! $sent) {
            return null;
        }
        $last = self::base($leadId)->orderByRaw('COALESCE(m.sent_at, m.created_at) DESC')->orderByDesc('m.id')->first(['m.direction', 'm.body', 'm.source', 'm.sent_by_user_id', 'm.sent_at', 'm.created_at']);

        return ['received' => $received, 'sent' => $sent, 'last' => $last ? [
            'direction' => $last->direction === 'in' ? 'received' : 'sent',
            'text' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $last->body)), 0, 200, '…'),
            'at' => \Illuminate\Support\Carbon::parse($last->sent_at ?: $last->created_at)->toIso8601String(),
            'by' => $last->direction === 'in' ? 'customer' : self::who($last->source, $last->sent_by_user_id),
        ] : null];
    }

    /**
     * The conversation as dated lines for an AI's reading: [time, text], newest $limit. The caller sorts and trims them into its own timeline.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function lines(int $leadId, int $limit = 40): array
    {
        if (! self::available()) {
            return [];
        }
        $out = [];
        $rows = self::base($leadId)->orderByRaw('COALESCE(m.sent_at, m.created_at) DESC')->orderByDesc('m.id')->limit($limit)->get(['m.direction', 'm.body', 'm.status', 'm.source', 'm.sent_by_user_id', 'm.sent_at', 'm.created_at']);
        foreach ($rows as $m) {
            $who = $m->direction === 'in' ? 'SMS from customer' : 'SMS from us ('.self::who($m->source, $m->sent_by_user_id).')'.(in_array($m->status, ['queued', 'sending'], true) ? ' [not delivered to the phone yet]' : '');
            $out[] = [(string) ($m->sent_at ?: $m->created_at), $who.': '.trim((string) $m->body)];
        }

        return $out;
    }

    /** Who wrote an outgoing SMS, in words. */
    public static function who(?string $source, $userId): string
    {
        return match ($source) {
            'ai' => 'AI auto-reply',
            'stage_rule' => 'stage rule',
            'bulk' => 'campaign',
            default => $userId ? (string) (DB::table('users')->where('id', $userId)->value('name') ?? 'a person') : 'typed on the employee\'s phone',
        };
    }
}
