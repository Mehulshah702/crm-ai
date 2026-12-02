<?php

namespace App\Services\Mcp\Tools;

use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Services\BuiltInRules;
use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;

/**
 * The per-company switches for the built-in auto follow-up rules (app/CallFollowups/Services/BuiltInRules.php),
 * all OFF by default. Manual follow-ups and rules written by hand are not affected by these switches.
 */
class BuiltinFollowupRuleTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $flag = fn (string $d) => ['type' => 'boolean', 'description' => $d];

        return [
            'get_builtin_followup_rules' => [
                'description' => "The company's built-in auto follow-up rules and whether each is switched on (all off by default): builtin_new_lead_whatsapp (\"Built-in: new lead - WhatsApp\": a WhatsApp follow-up with the built-in thank-you message for every new lead), builtin_new_lead_call (\"Built-in: new lead - call\": a call follow-up for every new lead), builtin_call_not_answered_retry (\"Built-in: call not answered - retry\": book another call 2 hours after an unanswered one, 3 calls in all). Manual follow-ups are never affected.",
                'schema'      => ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
                'handler'     => fn (User $admin, array $args) => $this->show($this->adminIdOf($admin)),
            ],
            'update_builtin_followup_rules' => [
                'description' => "Switch the company's built-in auto follow-up rules on or off. Send only the switches to change; the others keep their value. Takes effect at once: a switched-off rule books nothing more (follow-ups it already booked stay as they are), a switched-on rule works on leads from now on and older open leads are caught up gradually. Manual follow-ups and rules written by hand are not touched.",
                'schema'      => [
                    'type'                 => 'object',
                    'properties'           => [
                        'builtin_new_lead_whatsapp'       => $flag('"Built-in: new lead - WhatsApp".'),
                        'builtin_new_lead_call'           => $flag('"Built-in: new lead - call".'),
                        'builtin_call_not_answered_retry' => $flag('"Built-in: call not answered - retry".'),
                    ],
                    'additionalProperties' => false,
                ],
                'handler'     => fn (User $admin, array $args) => $this->update($this->adminIdOf($admin), $args),
            ],
        ];
    }

    private function update(int $adminId, array $args): array
    {
        $changes = [];
        foreach (array_keys(BuiltInRules::SETTINGS) as $key) {
            if (! array_key_exists($key, $args) || $args[$key] === null) {
                continue;
            }
            if (! is_bool($args[$key])) {
                throw new McpToolException("{$key} must be true or false.");
            }
            $changes[$key] = $args[$key];
        }
        if (! $changes) {
            throw new McpToolException('Send at least one of: '.implode(', ', array_keys(BuiltInRules::SETTINGS)).'.');
        }
        BuiltInRules::update($adminId, $changes);

        return ['updated' => array_keys($changes)] + $this->show($adminId);
    }

    private function show(int $adminId): array
    {
        $switches = BuiltInRules::switchesFor([$adminId])[$adminId];
        $rows = CallFollowupRule::where('admin_id', $adminId)->where('is_system', true)->get()
            ->keyBy(fn (CallFollowupRule $r) => BuiltInRules::settingFor($r));

        $rules = [];
        foreach (BuiltInRules::SETTINGS as $key => $name) {
            $def = BuiltInRules::definitionFor($key);
            $rules[] = [
                'setting' => $key,
                'name'    => $name,
                'enabled' => $switches[$key],
                'trigger' => $def['trigger'],
                'channel' => $def['channel'],
                'rule_id' => $rows[$key]->id ?? null,
            ];
        }

        return ['admin_id' => $adminId, 'rules' => $rules] + $switches;
    }
}
