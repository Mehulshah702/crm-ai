<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\User;
use App\SetuPro\Services\Pro;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The per-lead AI switch (leads.ai_enabled, the "AI" toggle in the lead panel).
 *
 * Off means read-only AI: it may read the lead, summarise it, answer questions about it and update the CRM,
 * but it never writes to or messages the customer by itself.
 *  - WhatsApp reply automations in AI mode skip the lead (WhatsappReplyAutomationService, SendWhatsappReplyJob);
 *  - Setu AI answers and summarises, but suggests no actions and drafts no replies (App\SetuPro\*);
 *  - the Messenger tab (SMS through Setu-SMS): the AI draft button is refused and the AI auto-reply skips the lead (App\SetuSms\SmsAiDraft, SmsAutoReply);
 *  - MCP-connected AI agents may read the lead and change it in the CRM, but sending, editing or deleting a
 *    WhatsApp message (or sending an SMS) to it needs text a person dictated (human_confirmed), they cannot delete the lead,
 *    and they cannot switch AI back on (McpToolRegistry::call, LeadAiTools).
 * Keyword Salesbots and fixed follow-up schedules are not AI and keep running.
 * Every refused AI action is written to the lead's timeline (logBlocked).
 */
class LeadAi
{
    /** MCP tools that send, edit or delete a WhatsApp message (or send an SMS, send_lead_sms) to one lead / chat / number. */
    public const MCP_MESSAGE_TOOLS = [
        'whatsapp_send_session_reply', 'walite_send_to_lead', 'walite_send_message',
        'walite_edit_message', 'walite_delete_message', 'send_lead_sms',
    ];

    /** MCP tools that message several leads at once (lead_ids). */
    public const MCP_MULTI_LEAD_TOOLS = ['walite_run_salesbot'];

    /** The argument a person-authored send must carry; added to those tools' schemas by the registry. */
    public const CONFIRM_ARG = 'human_confirmed';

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
     * MCP gate. Returns the refusal message, or null when the call may go ahead.
     *
     * For a lead whose AI is off:
     *  - sending, editing or deleting a WhatsApp message to it is refused unless the call carries
     *    human_confirmed (a person dictated the text or asked for the action); the server cannot tell who
     *    wrote a text, so this is the agent's statement, and the use of it is written to the timeline;
     *  - deleting the lead (or its contact) is always refused: a person does that in the CRM.
     * Everything else (reading, notes, summaries, follow-ups, stage and field changes, orders, reports) is allowed.
     */
    public static function mcpRefusal(string $tool, array $args, ?User $admin = null, bool $humanConfirmed = false): ?string
    {
        $adminId = $admin ? (int) ($admin->admin_id ?? $admin->id) : null;

        $deletes = in_array($tool, ['delete_lead', 'delete_contact'], true)
            || ($tool === 'bulk_update_leads' && ($args['action'] ?? '') === 'delete');
        $messages = in_array($tool, self::MCP_MESSAGE_TOOLS, true) || in_array($tool, self::MCP_MULTI_LEAD_TOOLS, true);
        if (! $deletes && ! $messages) {
            return null;
        }

        $off = self::disabledAmong(self::targetLeadIds($tool, $args, $adminId));
        if (! $off) {
            return null;
        }
        $which = (count($off) > 1 ? 'leads #' : 'lead #').implode(', #', $off);

        if ($deletes) {
            self::logBlocked($off, "AI blocked: an AI agent tried to delete this lead ({$tool}); AI is off", ['tool' => $tool]);

            return "AI is switched OFF for {$which} (a person turned it off in the lead panel), so an AI agent may not delete it. "
                .'A person can delete it in the CRM.';
        }

        if ($humanConfirmed) {
            self::logBlocked($off, "AI is off: a message action ({$tool}) went through MCP; the agent stated a person supplied the text", ['tool' => $tool], 0, 'ai_off_person_message', $admin?->id);

            return null;
        }

        self::logBlocked($off, "AI blocked: {$tool} refused because AI is off for this lead", ['tool' => $tool]);

        return "AI is switched OFF for {$which} (a person turned it off in the lead panel), so you may not write or send customer messages there yourself. "
            .'You may still read it, summarise it and update the CRM. If a person (the admin or an employee) dictated the exact message text, '
            .'call this tool again with the same arguments plus human_confirmed: true. Never set it for text you composed or an action you chose yourself.';
    }

    /**
     * Write "AI was blocked" (or another AI note) on each lead's timeline.
     * $dedupeMinutes > 0: at most one line per lead and text in that time, so a customer writing
     * ten messages does not add ten identical lines.
     *
     * @param int|int[] $leadIds
     */
    public static function logBlocked($leadIds, string $what, array $meta = [], int $dedupeMinutes = 0, string $action = 'ai_blocked', ?int $userId = null): void
    {
        foreach ((array) $leadIds as $leadId) {
            $leadId = (int) $leadId;
            if (! $leadId) {
                continue;
            }
            try {
                if ($dedupeMinutes > 0 && ! Cache::add('lead-ai-note:'.$leadId.':'.md5($what), 1, now()->addMinutes($dedupeMinutes))) {
                    continue;
                }
                LeadHistory::create([
                    'lead_id' => $leadId,
                    'user_id' => $userId,
                    'action' => $action,
                    'description' => $what,
                    'meta' => $meta + ['ai_enabled' => false],
                ]);
            } catch (\Throwable $e) {
                // A timeline note must never stop the refusal itself.
                Log::warning('LeadAi: could not write the timeline note: '.$e->getMessage());
            }
        }
    }

    /** The leads an MCP call would reach. @return int[] */
    private static function targetLeadIds(string $tool, array $args, ?int $adminId): array
    {
        $ids = [];
        switch ($tool) {
            case 'delete_lead':
            case 'walite_send_to_lead':
            case 'send_lead_sms':
            case 'whatsapp_send_session_reply':
                if (! empty($args['lead_id'])) {
                    $ids[] = (int) $args['lead_id'];
                }
                if ($tool === 'whatsapp_send_session_reply' && ! empty($args['phone'])) {
                    $ids = array_merge($ids, self::leadIdsByPhone($adminId, (string) $args['phone']));
                }
                break;
            case 'walite_send_message':
                if (! empty($args['chat_id'])) {
                    $ids[] = (int) DB::table('walite_chats')->where('id', (int) $args['chat_id'])->value('lead_id');
                } elseif (! empty($args['phone'])) {
                    $ids = self::leadIdsByPhone($adminId, (string) $args['phone']);
                }
                break;
            case 'walite_edit_message':
            case 'walite_delete_message':
                $ids[] = (int) DB::table('walite_messages')->join('walite_chats', 'walite_chats.id', '=', 'walite_messages.chat_id')
                    ->where('walite_messages.id', (int) ($args['message_id'] ?? 0))->value('walite_chats.lead_id');
                break;
            case 'delete_contact':
                $ids = DB::table('leads')->where('contact_id', (int) ($args['contact_id'] ?? 0))->whereNull('deleted_at')->pluck('id')->all();
                break;
            case 'bulk_update_leads':
            case 'walite_run_salesbot':
                $ids = (array) ($args['lead_ids'] ?? []);
                break;
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** Leads of this workspace that a phone number belongs to: through a WhatsApp chat, or the contact's saved numbers. @return int[] */
    private static function leadIdsByPhone(?int $adminId, string $phone): array
    {
        $key = Pro::phoneKey($phone);
        if (! $adminId || ! $key) {
            return [];
        }

        $ids = DB::table('walite_chats')->join('walite_accounts', 'walite_accounts.id', '=', 'walite_chats.account_id')
            ->where('walite_accounts.admin_id', $adminId)->whereNotNull('walite_chats.lead_id')
            ->where(fn ($q) => $q->where('walite_chats.phone_key', $key)->orWhere('walite_chats.phone', 'like', '%'.$key))
            ->pluck('walite_chats.lead_id')->all();

        $contactIds = DB::table('contact_company_phones')->join('contacts', 'contacts.id', '=', 'contact_company_phones.contact_id')
            ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
            ->whereRaw(Pro::phoneSql('contact_company_phones.phone').' = ?', [$key])
            ->limit(50)->pluck('contacts.id')->all();
        if ($contactIds) {
            $ids = array_merge($ids, DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')
                ->whereIn('contact_id', $contactIds)->pluck('id')->all());
        }

        return array_map('intval', $ids);
    }
}
