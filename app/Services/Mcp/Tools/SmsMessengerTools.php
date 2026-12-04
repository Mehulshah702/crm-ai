<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;

/**
 * The lead panel's Messenger tab (SMS through Setu-SMS) for AI agents: read the conversation, send an SMS from the lead's employee's phone.
 * Both go through the same signed calls the tab uses, so Setu-SMS applies its own rules (the person's SMS role, STOP, which phone sends it).
 * send_lead_sms is a message to a customer, so it is one of LeadAi::MCP_MESSAGE_TOOLS: for a lead whose AI switch is OFF it is refused unless
 * the call carries human_confirmed (a person dictated the text), exactly like the WhatsApp send tools.
 */
class SmsMessengerTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $id  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $obj = fn (array $props, array $required = []) => array_filter(['type' => 'object', 'properties' => $props, 'required' => $required, 'additionalProperties' => false], fn ($v) => $v !== []);
        $lead = $id('From list_leads, search_pipeline_leads or find_contact.');

        return [
            'list_lead_sms_messages' => [
                'description' => "A lead's SMS conversation (the panel's Messenger tab, sent from the employees' own phones through Setu-SMS): the most recent messages, oldest first, with who wrote each one (source: manual = a person, phone = typed on the phone itself, ai = the AI auto-reply, stage_rule, bulk) and its delivery status. Also says whether the customer texted STOP (opted_out: automatic SMS are then refused, and a person should not text them either unless it is necessary) and when a person last wrote to them.",
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'limit'   => $id('How many of the latest messages, default 20, max 50.'),
                    'phone'   => $str('Optional: the number to check opted_out for. Default: any number saved on the lead.'),
                ], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->messages($admin, $args),
            ],
            'send_lead_sms' => [
                'description' => "Send an SMS to a lead's customer from the lead's employee's phone (as the Messenger tab does). Give the text, or a Setu-SMS template (template_id from list_setusms_templates): SetuCRM fills its ##placeholders## in for this lead and number. Goes out from a real SIM and costs the employee's airtime, so send only what is useful and keep it short (plain text, up to 1600 characters). The same text sent twice in one minute is sent once. Use list_lead_sms_messages first: a customer who texted STOP is not texted unless a person explicitly confirms (confirm_opted_out). To text a number that is not on a lead use send_sms_to_number.",
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'text'    => $str('The SMS text. Give this or template_id.'),
                    'template_id' => $id('A Setu-SMS template (list_setusms_templates), filled in for this lead. Give this or text.'),
                    'phone'   => $str('Optional: one of the numbers saved on the lead. Default: the number the customer last used, else the first.'),
                    'confirm_opted_out' => ['type' => 'boolean', 'description' => 'Only after a person has explicitly said to text a customer who sent STOP anyway. Without it an SMS to such a customer is refused.'],
                ], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->send($admin, $args),
            ],
        ];
    }

    private function lead(User $admin, array $args): Lead
    {
        return Lead::where('admin_id', $this->adminIdOf($admin))->find((int) ($args['lead_id'] ?? 0))
            ?? throw new McpToolException('lead_id '.($args['lead_id'] ?? '').' was not found for this tenant. Use list_leads or search_pipeline_leads.');
    }

    public function messages(User $admin, array $args): array
    {
        $lead = $this->lead($admin, $args);
        [$ok, $r] = SetuSms::conversation($lead, max(1, min(50, (int) ($args['limit'] ?? 20))), ! empty($args['phone']) ? (string) $args['phone'] : null);
        if (! $ok) {
            throw new McpToolException((string) ($r['message'] ?? 'Setu-SMS could not be reached.'));
        }

        return [
            'lead_id'           => $lead->id,
            'numbers'           => $r['numbers'] ?? [],
            'opted_out'         => (bool) ($r['opted_out'] ?? false),
            'last_human_out_at' => $r['last_human_out_at'] ?? null,
            'messages'          => array_map(fn ($m) => ['id' => $m['id'], 'direction' => $m['direction'] === 'in' ? 'received' : 'sent', 'text' => $m['body'], 'at' => $m['time'],
                'source' => $m['source'], 'status' => $m['status']], (array) ($r['messages'] ?? [])),
        ];
    }

    public function send(User $admin, array $args): array
    {
        $lead = $this->lead($admin, $args);
        $phone = ! empty($args['phone']) ? (string) $args['phone'] : null;
        $text = trim((string) ($args['text'] ?? ''));
        $templateId = null;
        if ($text !== '' && ! empty($args['template_id'])) {
            throw new McpToolException('Give text or template_id, not both.');
        }
        if (! empty($args['template_id'])) {
            // a Setu-SMS template (never an MSG91 one), filled in for this lead and the number being texted
            $template = SetuSmsTemplate::where('admin_id', $this->adminIdOf($admin))->find((int) $args['template_id'])
                ?? throw new McpToolException('template_id '.$args['template_id'].' is not a Setu-SMS template of this tenant. Use list_setusms_templates.');
            $templateId = (int) $template->id;
            $text = SetuSms::renderTemplate($lead, $template, $phone);
            if ($text === '') {
                throw new McpToolException("Template \"{$template->name}\" comes out empty for this lead (every placeholder in it has no value). Pick another or send text.");
            }
        }
        if ($text === '' || mb_strlen($text) > 1600) {
            throw new McpToolException('text is required (or give a template_id) and the SMS may be at most 1600 characters.');
        }
        $ref = 'mcp:'.$lead->id.':'.sha1($text).':'.now()->format('YmdHi');
        [$ok, $r] = SetuSms::leadSend($admin, $lead, $text, $ref, $phone, $templateId, ! empty($args['confirm_opted_out']));
        if (! $ok) {
            if (($r['code'] ?? null) === 'opted_out_confirm') {
                throw new McpToolException('This customer texted STOP earlier, so the SMS was NOT sent. Ask the person whether to text them anyway; only if they clearly say yes, call send_lead_sms again with confirm_opted_out true.');
            }
            throw new McpToolException((string) ($r['message'] ?? 'Setu-SMS refused the SMS.'));
        }
        LeadHistory::create(['lead_id' => $lead->id, 'user_id' => $admin->id, 'action' => 'sms_queued_mcp', 'description' => 'SMS queued via MCP (AI agent): '.mb_strimwidth($text, 0, 160, '…')]);

        return ['queued' => true, 'duplicate' => (bool) ($r['duplicate'] ?? false), 'sms_id' => $r['message']['id'] ?? null, 'status' => $r['message']['status'] ?? null,
            'to' => $r['message']['number'] ?? null, 'warning' => $r['warning'] ?? null];
    }
}
