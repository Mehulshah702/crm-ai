<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadHistory;
use Illuminate\Support\Facades\DB;

/**
 * The per-lead AI switch (leads.ai_enabled, the "AI" toggle in the lead panel).
 *
 * When it is off, nothing AI-driven acts on the lead:
 *  - WhatsApp reply automations in AI mode skip it (WhatsappReplyAutomationService, SendWhatsappReplyJob);
 *  - Setu AI does not analyse its calls, answer "Ask AI" about it, draft replies, suggest actions
 *    or nudge about it (App\SetuPro\Services\*);
 *  - MCP-connected AI agents are refused when they message or change it (McpToolRegistry::call),
 *    and see ai_enabled: false when they read it.
 * Keyword Salesbots and fixed follow-up schedules are not AI and keep running.
 */
class LeadAi
{
    /** MCP tools that message or change a single lead. */
    public const MCP_LEAD_WRITE_TOOLS = [
        'create_lead_note', 'update_lead_note', 'update_lead', 'transfer_lead_stage',
        'whatsapp_send_session_reply', 'walite_send_to_lead', 'walite_send_message',
        'create_lead_followups', 'update_lead_followups', 'create_reminder', 'update_reminder',
        'create_lead_order', 'create_lead_report', 'submit_followup_report', 'submit_call_report',
        'update_lead_timeline_entry', 'walite_link_chat_to_lead',
    ];

    /** MCP tools that act on several leads (lead_ids). */
    public const MCP_MULTI_LEAD_TOOLS = ['change_leads_pipeline', 'bulk_update_leads', 'walite_run_salesbot'];

    private static array $memo = [];

    public static function enabled(?int $leadId): bool
    {
        if (! $leadId) {
            return true;
        }
        if (! array_key_exists($leadId, self::$memo)) {
            if (count(self::$memo) > 1000) {
                self::$memo = [];
            }
            $v = DB::table('leads')->where('id', $leadId)->value('ai_enabled');
            self::$memo[$leadId] = $v === null ? true : (bool) $v;
        }

        return self::$memo[$leadId];
    }

    /** @param int[] $leadIds @return int[] the ones with AI switched off */
    public static function disabledAmong(array $leadIds): array
    {
        $leadIds = array_values(array_filter(array_map('intval', $leadIds)));
        if (! $leadIds) {
            return [];
        }

        return DB::table('leads')->whereIn('id', $leadIds)->where('ai_enabled', false)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function set(Lead $lead, bool $on, ?int $userId = null): Lead
    {
        // A model created in this request has not loaded the column's default (on).
        $current = $lead->ai_enabled ?? DB::table('leads')->where('id', $lead->id)->value('ai_enabled') ?? true;
        if ((bool) $current === $on) {
            return $lead;
        }
        $lead->forceFill(['ai_enabled' => $on, 'ai_changed_at' => now(), 'ai_changed_by' => $userId])->saveQuietly();
        self::$memo[$lead->id] = $on;

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => $userId,
            'action' => 'ai_toggled',
            'description' => $on ? 'AI switched ON for this lead' : 'AI switched OFF for this lead',
            'meta' => ['ai_enabled' => $on],
        ]);

        return $lead;
    }

    public static function forget(?int $leadId = null): void
    {
        if ($leadId) {
            unset(self::$memo[$leadId]);
        } else {
            self::$memo = [];
        }
    }

    /**
     * MCP gate: refuse a tool that would message or change a lead whose AI is off.
     * Returns the refusal message, or null when the call may go ahead.
     */
    public static function mcpRefusal(string $tool, array $args): ?string
    {
        $ids = [];
        if (in_array($tool, self::MCP_LEAD_WRITE_TOOLS, true)) {
            if (! empty($args['lead_id'])) {
                $ids[] = (int) $args['lead_id'];
            } elseif ($tool === 'walite_send_message' && ! empty($args['chat_id'])) {
                $ids[] = (int) DB::table('walite_chats')->where('id', (int) $args['chat_id'])->value('lead_id');
            }
        } elseif (in_array($tool, self::MCP_MULTI_LEAD_TOOLS, true)) {
            $ids = array_map('intval', (array) ($args['lead_ids'] ?? []));
        } else {
            return null;
        }

        $off = self::disabledAmong($ids);
        if (! $off) {
            return null;
        }

        return 'AI is switched OFF for lead'.(count($off) > 1 ? 's #' : ' #').implode(', #', $off)
            .' (a person turned it off in the lead panel). Do not message or change '.(count($off) > 1 ? 'these leads' : 'this lead')
            .'; leave it to the team, or ask them to switch AI back on (set_lead_ai).';
    }
}
