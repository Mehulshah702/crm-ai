<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\WhatsappReplyAutomationController;
use App\Models\User;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappReplyAutomation;
use App\Models\WhatsappReplyAutomationLog;
use App\Models\WhatsappReplyMessage;
use App\Models\WhatsappReplyRule;
use App\Models\WhatsappReplyRuleStep;
use App\Models\WhatsAppAccount;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * WhatsApp rules = Reply Automations: "we sent template X — here is how we
 * answer whatever the customer replies". Validation and the branch/step sync
 * are the web controller's own, so a rule saved here behaves exactly like one
 * built in the UI.
 */
class WhatsappRuleTools
{
    use ActsAsAdmin;

    private const SCALARS = [
        'name', 'status', 'trigger_template_id', 'pipeline_type', 'pipeline_id', 'match_mode',
        'ai_instructions', 'fallback_action', 'fallback_template_id', 'fallback_message_id',
        'fallback_header_media_url', 'fallback_header_media_name',
        'cooldown_minutes', 'max_replies_per_contact',
    ];

    private const JSONISH = ['stage_ids', 'fallback_variable_mappings', 'reply_rules'];

    public function list(User $admin, array $args): array
    {
        $rules = WhatsappReplyAutomation::with('triggerTemplate')->withCount('rules')
            ->where('admin_id', $this->adminIdOf($admin))
            ->when(!empty($args['status']), fn ($q) => $q->where('status', $args['status']))
            ->latest('id')->get();

        return ['rules' => $rules->map(fn (WhatsappReplyAutomation $a) => [
            'id'               => $a->id,
            'name'             => $a->name,
            'status'           => $a->status,
            'match_mode'       => $a->match_mode,
            'trigger_template' => $a->triggerTemplate?->name ?? 'any reply',
            'branches'         => $a->rules_count,
            'scope'            => $a->scopedPipelineName(),
        ])->values()];
    }

    public function get(User $admin, array $args): array
    {
        return $this->row($this->owned($admin, $args));
    }

    public function create(User $admin, array $args): array
    {
        $input = $args + ['status' => 'draft'];

        $automation = $this->actingAs($admin, function () use ($admin, $input) {
            $controller = app(WhatsappReplyAutomationController::class);
            $request    = $this->request($input);

            $this->check($admin, $controller, $request);

            return DB::transaction(function () use ($admin, $controller, $request) {
                $automation = WhatsappReplyAutomation::create(
                    $this->invoke($controller, 'automationAttributes', $request)
                    + ['admin_id' => $this->adminIdOf($admin), 'channel' => 'whatsapp']
                );
                $this->invoke($controller, 'syncRules', $automation, $request->reply_rules);

                return $automation;
            });
        });

        return $this->row($automation->fresh());
    }

    public function update(User $admin, array $args): array
    {
        $automation = $this->owned($admin, $args);

        $provided = array_intersect_key($args, array_flip([...self::SCALARS, ...self::JSONISH]));
        if (empty($provided)) {
            throw new McpToolException('Nothing to update — pass at least one rule field.');
        }

        // Partial update: start from what is stored, overlay what was sent.
        // reply_rules, when sent, replaces the whole branch list.
        $input = $provided + $this->toInput($automation);

        $this->actingAs($admin, function () use ($admin, $input, $automation) {
            $controller = app(WhatsappReplyAutomationController::class);
            $request    = $this->request($input);

            $this->check($admin, $controller, $request);

            DB::transaction(function () use ($controller, $request, $automation) {
                $automation->update($this->invoke($controller, 'automationAttributes', $request));
                $this->invoke($controller, 'syncRules', $automation, $request->reply_rules);
            });
        });

        return $this->row($automation->fresh());
    }

    public function delete(User $admin, array $args): array
    {
        $automation = $this->owned($admin, $args);

        DB::transaction(function () use ($automation) {
            WhatsappReplyRuleStep::whereIn('whatsapp_reply_rule_id', $automation->rules()->pluck('id'))->delete();
            $automation->rules()->delete();
            // Logs survive: they record what was sent to real customers.
            $automation->logs()->update(['whatsapp_reply_automation_id' => null]);
            $automation->delete();
        });

        return ['deleted_rule_id' => $automation->id, 'name' => $automation->name];
    }

    public function listMessages(User $admin): array
    {
        return ['messages' => WhatsappReplyMessage::where('admin_id', $this->adminIdOf($admin))
            ->forChannel()->orderBy('name')->get()
            ->map(fn (WhatsappReplyMessage $m) => [
                'id'         => $m->id,
                'name'       => $m->name,
                'preview'    => $m->preview(),
                'is_default' => (bool) $m->is_default,
                'media_type' => $m->media_type,
            ])->values()];
    }

    /** Library message a rule branch can answer with (referenced as reply_message). */
    public function createMessage(User $admin, array $args): array
    {
        $data = $this->validMessage($args);

        $message = WhatsappReplyMessage::create([
            'admin_id' => $this->adminIdOf($admin),
            'channel'  => WhatsappReplyMessage::CHANNEL_WHATSAPP,
            'name'     => $data['name'],
            'body'     => trim((string) ($data['body'] ?? '')),
            'ai_hint'  => $data['ai_hint'] ?? null,
        ] + $this->mediaFields($data));

        return $this->messageRow($message);
    }

    public function getMessage(User $admin, array $args): array
    {
        $message = $this->ownedMessage($admin, $args);

        return $this->messageRow($message) + ['used_by' => $message->usedBy()];
    }

    /**
     * Edit a library message. Every rule pointing at it sends the new wording
     * from then on — the reason the library exists. Partial: unsent fields keep
     * their stored value, the same overlay the web form gets by re-posting them.
     */
    public function updateMessage(User $admin, array $args): array
    {
        $message = $this->ownedMessage($admin, $args);

        $fields = ['name', 'body', 'ai_hint', 'media_type', 'media_url', 'media_name'];
        if (!array_intersect_key($args, array_flip($fields))) {
            throw new McpToolException('Nothing to update — pass at least one of name, body, ai_hint, media_url.');
        }

        // Clearing the attachment means clearing its URL; type and name follow it.
        $data = $this->validMessage(array_intersect_key($args, array_flip($fields)) + $message->only($fields));

        $message->update([
            'name'    => $data['name'],
            'body'    => trim((string) ($data['body'] ?? '')),
            'ai_hint' => $data['ai_hint'] ?? null,
        ] + $this->mediaFields($data));

        return $this->messageRow($message->fresh());
    }

    /** Refused while a rule still answers with it, exactly as on the library page. */
    public function deleteMessage(User $admin, array $args): array
    {
        $message = $this->ownedMessage($admin, $args);

        if ($uses = $message->usedBy()) {
            $where = collect($uses)->map(fn ($u) => "\"{$u['automation_name']}\" ({$u['via']})")->unique()->implode(', ');
            throw new McpToolException("\"{$message->name}\" is still used by {$where}. Point those answers at another message first (update_whatsapp_rule).");
        }

        $message->delete();

        return ['deleted_message_id' => $message->id, 'name' => $message->name];
    }

    /**
     * The tenant's default reply: what an AI-mode rule sends when it cannot
     * place a reply. One per tenant, so setting it moves it off any other.
     */
    public function setDefaultMessage(User $admin, array $args): array
    {
        $message = $this->ownedMessage($admin, $args);

        if (!array_key_exists('is_default', $args) || !is_bool($args['is_default'])) {
            throw new McpToolException('is_default must be true (make this the default reply) or false (clear it).');
        }

        $args['is_default'] ? $message->makeDefault() : $message->update(['is_default' => false]);

        return $this->messageRow($message->fresh());
    }

    /**
     * A WhatsApp template's "use this when" note, read by the AI reply mode.
     * Local to SetuCRM — a template resync from MSG91 leaves it in place.
     */
    public function updateTemplateNote(User $admin, array $args): array
    {
        $id       = (int) ($args['template_id'] ?? 0);
        $template = WhatsappApiTemplate::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("WhatsApp template {$id} was not found for this tenant. Use list_templates (channel whatsapp).");

        $data = Validator::make($args, ['ai_hint' => 'present|nullable|string|max:500'])->validate();
        $template->update(['ai_hint' => trim((string) $data['ai_hint']) ?: null]);

        return ['template_id' => $template->id, 'name' => $template->name, 'ai_hint' => $template->ai_hint];
    }

    /** The Reply Automation logs page: what each inbound reply got back, newest first. */
    public function listLogs(User $admin, array $args): array
    {
        $status = $args['status'] ?? null;
        if ($status !== null && !in_array($status, ['sent', 'queued', 'skipped', 'failed'], true)) {
            throw new McpToolException('status must be sent, queued, skipped or failed.');
        }

        $limit = max(1, min(100, (int) ($args['limit'] ?? 50)));
        $page  = max(1, (int) ($args['page'] ?? 1));

        $query = WhatsappReplyAutomationLog::with(['automation:id,name', 'rule:id,label', 'step:id,sort_order'])
            ->where('admin_id', $this->adminIdOf($admin))
            ->when(!empty($args['rule_id']), fn ($q) => $q->where('whatsapp_reply_automation_id', (int) $args['rule_id']))
            ->when(!empty($args['lead_id']), fn ($q) => $q->where('lead_id', (int) $args['lead_id']))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id');

        $total = (clone $query)->count();

        return [
            'total' => $total,
            'page'  => $page,
            'logs'  => $query->forPage($page, $limit)->get()->map(fn (WhatsappReplyAutomationLog $l) => [
                'id'           => $l->id,
                'at'           => $l->created_at?->toDateTimeString(),
                'rule'         => ['id' => $l->whatsapp_reply_automation_id, 'name' => $l->automation?->name],
                'branch'       => $l->rule?->label,
                'follow_up'    => $l->step ? $l->step->sort_order + 1 : null,
                'lead_id'      => $l->lead_id,
                'phone'        => $l->phone,
                'inbound_body' => $l->inbound_body,
                'matched_by'   => $l->matched_by,
                'action_type'  => $l->action_type,
                'status'       => $l->status,
                'reason'       => $l->reason,
                'error'        => $l->error,
                'sent_at'      => $l->sent_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    private function ownedMessage(User $admin, array $args): WhatsappReplyMessage
    {
        $id = (int) ($args['message_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('message_id is required. Use list_whatsapp_reply_messages.');
        }

        return WhatsappReplyMessage::with(['rules.automation', 'steps.rule.automation', 'fallbackFor'])
            ->where('admin_id', $this->adminIdOf($admin))->forChannel()->find($id)
            ?? throw new McpToolException("WhatsApp library message {$id} was not found for this tenant.");
    }

    /** The library page's own rules: a message needs text or an attachment. */
    private function validMessage(array $input): array
    {
        return Validator::make($input, [
            'name'       => 'required|string|max:255',
            'body'       => ['required_without:media_url', 'nullable', 'string', 'max:4000'],
            'ai_hint'    => 'nullable|string|max:500',
            'media_type' => 'nullable|in:image,document',
            'media_url'  => 'nullable|url|max:2048',
            'media_name' => 'nullable|string|max:255',
        ], [
            'body.required_without' => 'Write the message (body) or attach a file (media_url).',
            'media_url.url'         => 'media_url must be a full public link, starting with https://.',
        ])->validate();
    }

    private function mediaFields(array $data): array
    {
        return $this->invoke(app(WhatsappReplyAutomationController::class), 'mediaFieldsFromArray', $data);
    }

    private function messageRow(WhatsappReplyMessage $m): array
    {
        return [
            'id'         => $m->id,
            'name'       => $m->name,
            'body'       => $m->body,
            'ai_hint'    => $m->ai_hint,
            'is_default' => (bool) $m->is_default,
            'media_type' => $m->media_type,
            'media_url'  => $m->media_url,
            'media_name' => $m->media_name,
        ];
    }

    private function owned(User $admin, array $args): WhatsappReplyAutomation
    {
        $id = (int) ($args['rule_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('rule_id is required. Use list_whatsapp_rules.');
        }

        return WhatsappReplyAutomation::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("WhatsApp rule {$id} was not found for this tenant.");
    }

    private function check(User $admin, WhatsappReplyAutomationController $controller, Request $request): void
    {
        if (!WhatsAppAccount::where('admin_id', $this->adminIdOf($admin))->where('is_active', true)->exists()) {
            throw new McpToolException('No active WhatsApp account is configured for this tenant, so reply rules cannot be saved.');
        }

        // Tenant checks on the template/pipeline/message ids live in here.
        $this->invoke($controller, 'validateRequest', $request);
    }

    /** The controller expects JSON strings for its nested fields. */
    private function request(array $input): Request
    {
        $payload = $input;
        foreach (self::JSONISH as $key) {
            if (array_key_exists($key, $input) && is_array($input[$key])) {
                $payload[$key] = json_encode($input[$key]);
            }
        }

        return new Request($payload);
    }

    /** A stored automation back in the shape create takes. */
    private function toInput(WhatsappReplyAutomation $a): array
    {
        $a->load('rules.steps');

        $content = fn ($x) => [
            'action_type'       => $x->action_type,
            'reply_template'    => $x->reply_template_id,
            'reply_message'     => $x->reply_message_id,
            'variable_mappings' => $x->variable_mappings,
            'header_media_url'  => $x->header_media_url,
            'header_media_name' => $x->header_media_name,
            'delay_unit'        => $x->delay_unit,
            'delay_value'       => $x->delay_value,
        ];

        return $a->only(self::SCALARS) + [
            'stage_ids'                  => $a->stage_ids,
            'fallback_variable_mappings' => $a->fallback_variable_mappings,
            'reply_rules'                => $a->rules->map(fn (WhatsappReplyRule $r) => $content($r) + [
                'label'      => $r->label,
                'ai_hint'    => $r->ai_hint,
                'match_type' => $r->match_type,
                'keywords'   => $r->keywords,
                'is_active'  => $r->is_active,
                'steps'      => $r->steps->map(fn ($s) => $content($s))->values()->all(),
            ])->values()->all(),
        ];
    }

    private function row(WhatsappReplyAutomation $a): array
    {
        return ['id' => $a->id] + $this->toInput($a);
    }
}
