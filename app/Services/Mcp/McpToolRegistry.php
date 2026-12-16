<?php

namespace App\Services\Mcp;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\Tools\AccountTools;
use App\Services\Mcp\Tools\AutomationTools;
use App\Services\Mcp\Tools\BulkBatchTools;
use App\Services\Mcp\Tools\BulkTools;
use App\Services\Mcp\Tools\CatalogTools;
use App\Services\Mcp\Tools\ContactAdminTools;
use App\Services\Mcp\Tools\DataSourceTools;
use App\Services\Mcp\Tools\LeadExtraTools;
use App\Services\Mcp\Tools\LeadInsightTools;
use App\Services\Mcp\Tools\LookupTools;
use App\Services\Mcp\Tools\MessagingTools;
use App\Services\Mcp\Tools\PipelineAdminTools;
use App\Services\Mcp\Tools\ProductTools;
use App\Services\Mcp\Tools\WorkspaceTools;
use App\Services\Mcp\Tools\ContactTools;
use App\Services\Mcp\Tools\DeleteTools;
use App\Services\Mcp\Tools\FollowupSetupTools;
use App\Services\Mcp\Tools\FollowupTools;
use App\Services\Mcp\Tools\LeadTools;
use App\Services\Mcp\Tools\PipelineTools;
use App\Services\Mcp\Tools\ReminderTools;
use App\Services\Mcp\Tools\StageChangeRuleTools;
use App\Services\Mcp\Tools\SuperAdminTools;
use App\Services\Mcp\Tools\SubmissionRuleTools;
use App\Services\Mcp\Tools\SetuGroupsTools;
use App\Services\Mcp\Tools\WhatsappLiteAdminTools;
use App\Services\Mcp\Tools\WhatsappLiteAutomationTools;
use App\Services\Mcp\Tools\WhatsappLiteLeadTools;
use App\Services\Mcp\Tools\WhatsappLiteTools;
use App\Services\Mcp\Tools\WhatsappRuleTools;
use App\Services\Mcp\Tools\WhatsappTools;

/**
 * The tool catalogue: what tools/list advertises, and how tools/call
 * dispatches a named call to the class that actually implements it.
 */
class McpToolRegistry
{
    /** Self-describing tool groups (see ToolModule), one per area of the sidebar. */
    private const MODULES = [
        WorkspaceTools::class,
        ProductTools::class,
        LookupTools::class,
        ContactAdminTools::class,
        DataSourceTools::class,
        LeadExtraTools::class,
        LeadInsightTools::class,
        PipelineAdminTools::class,
        AutomationTools::class,
        AccountTools::class,
        MessagingTools::class,
        // Settings → Webhooks: outgoing webhook URLs, events, signing secrets, test / resend
        \App\Services\Mcp\Tools\WebhookTools::class,
        BulkBatchTools::class,
        // WhatsApp Lite (QR-linked numbers): chats and groups, the numbers themselves,
        // leads from new chats, templates / Salesbots / broadcasts, and group sharing
        WhatsappLiteTools::class,
        WhatsappLiteAdminTools::class,
        WhatsappLiteLeadTools::class,
        WhatsappLiteAutomationTools::class,
        SetuGroupsTools::class,
        // The per-lead AI switch
        \App\Services\Mcp\Tools\LeadAiTools::class,
        // The lead panel's Messenger tab: SMS through Setu-SMS (send_lead_sms is guarded by the per-lead AI switch like the WhatsApp sends)
        \App\Services\Mcp\Tools\SmsMessengerTools::class,
        // Setu-SMS run from MCP: its own templates (never MSG91's), texting a bare number, campaigns, the AI-by-SMS switches
        \App\Services\Mcp\Tools\SetuSmsTools::class,
        // The per-company switches for the built-in auto follow-up rules
        \App\Services\Mcp\Tools\BuiltinFollowupRuleTools::class,
        // Night AI: a Telecaller phone answers night calls itself; its settings and the calls it took
        \App\Services\Mcp\Tools\NightAiTools::class,
        // Bulk gate: sync_changes (change log)
        \App\BulkGate\Mcp\ChangeTools::class,
        \App\BulkGate\Mcp\LeadBatchTools::class,
        \App\BulkGate\Mcp\BulkLaneTools::class,
    ];

    /** @var array<string, array{description: string, schema: array, handler: \Closure}>|null */
    private ?array $moduleTools = null;

    public function __construct(
        private CatalogTools $catalog,
        private ContactTools $contacts,
        private LeadTools $leads,
        private WhatsappTools $whatsapp,
        private BulkTools $bulk,
        private DeleteTools $delete,
        private PipelineTools $pipelines,
        private WhatsappRuleTools $whatsappRules,
        private StageChangeRuleTools $stageRules,
        private SubmissionRuleTools $submissionRules,
        private FollowupTools $followups,
        private FollowupSetupTools $followupSetup,
        private ReminderTools $reminders,
    ) {
    }

    public function definitions(bool $isMaster = false): array
    {
        $tools = $this->toolDefinitions();

        if (!$isMaster) {
            return $tools;
        }

        foreach ($tools as &$tool) {
            $tool['inputSchema']['properties'] = (array) $tool['inputSchema']['properties'];
            $tool['inputSchema']['properties']['admin_email'] = [
                'type'        => 'string',
                'description' => 'Which admin account to act as (from list_admins). Required.',
            ];
            $tool['inputSchema']['required'] = array_values(array_unique([...($tool['inputSchema']['required'] ?? []), 'admin_email']));
        }
        unset($tool);

        array_unshift($tools, $this->def(
            'list_admins',
            'List every admin account this connection can act as. Pass one of the emails as admin_email on any other tool.',
            ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false]
        ));

        // The Super Admin panel works across companies, so it takes no admin_email.
        foreach (app(SuperAdminTools::class)->tools() as $name => $tool) {
            $tools[] = $this->def($name, $tool['description'], $tool['schema']);
        }

        return $tools;
    }

    /**
     * The company owners the master token can act as. An employee who was
     * given the Admin role by mistake is not one — acting "as" them would
     * record the work under the wrong person.
     */
    private function companyAdmins()
    {
        return User::role('Admin')->whereNull('admin_id');
    }

    private function toolDefinitions(): array
    {
        $modules = [];
        foreach ($this->moduleTools() as $name => $tool) {
            $modules[] = $this->def($name, $tool['description'], $tool['schema']);
        }

        return array_map(fn (array $tool) => $this->withHumanConfirmed($tool), [...$this->builtInDefinitions(), ...$modules]);
    }

    /**
     * Tools that message a customer take human_confirmed. When AI is switched off for the lead, the call is refused
     * unless a person dictated the text (or asked for the action); see LeadAi::mcpRefusal.
     */
    private function withHumanConfirmed(array $tool): array
    {
        if (! in_array($tool['name'], [...\App\Services\LeadAi::MCP_MESSAGE_TOOLS, ...\App\Services\LeadAi::MCP_MULTI_LEAD_TOOLS], true)) {
            return $tool;
        }

        $properties = (array) ($tool['inputSchema']['properties'] ?? []);
        $properties[\App\Services\LeadAi::CONFIRM_ARG] = [
            'type'        => 'boolean',
            'description' => 'Only matters for a lead whose AI switch is OFF. Set true ONLY when a person (the admin or employee talking to you) dictated this exact message text or explicitly asked for this exact action. Never set it for text you composed or an action you chose yourself. Without it the call is refused for such a lead.',
        ];
        $tool['inputSchema']['properties'] = $properties;
        $tool['description'] .= ' If AI is switched off for the lead (get_lead_ai / ai_enabled: false) you may not write the message yourself: send only text a person gave you, with human_confirmed: true.';

        return $tool;
    }

    /**
     * Every module's tools, keyed by name. A name defined twice would make one
     * of the tools unreachable, so that fails loudly instead.
     */
    private function moduleTools(): array
    {
        if ($this->moduleTools !== null) {
            return $this->moduleTools;
        }

        $tools = [];
        foreach (self::MODULES as $class) {
            foreach (app($class)->tools() as $name => $tool) {
                if (isset($tools[$name])) {
                    throw new \LogicException("MCP tool {$name} is defined by more than one module.");
                }
                $tools[$name] = $tool;
            }
        }

        return $this->moduleTools = $tools;
    }

    private function builtInDefinitions(): array
    {
        return [
            ...$this->leadDefinitions(),
            ...$this->pipelineDefinitions(),
            ...$this->followupDefinitions(),
            ...$this->reminderDefinitions(),
            ...$this->ruleDefinitions(),
            $this->def(
                'list_pipelines',
                'List every sales pipeline and data source for this tenant, with their stages — use this to find the pipeline_id/stage_id values the other tools need.',
                ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false]
            ),
            $this->def(
                'list_templates',
                "List the tenant's SMS, WhatsApp, or email marketing templates, for use with the send_bulk_* tools.",
                [
                    'type' => 'object',
                    'properties' => [
                        'channel' => ['type' => 'string', 'enum' => ['sms', 'whatsapp', 'email'], 'description' => 'Which template list to return.'],
                    ],
                    'required' => ['channel'],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'find_contact',
                'Find an existing contact by phone or email, including their linked leads (for getting a lead_id).',
                [
                    'type' => 'object',
                    'properties' => [
                        'phone' => ['type' => 'string', 'description' => 'Full or partial phone number.'],
                        'email' => ['type' => 'string', 'description' => 'Exact email address.'],
                    ],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'create_contact',
                'Create a new contact.',
                [
                    'type' => 'object',
                    'properties' => [
                        'name'    => ['type' => 'string', 'description' => "Contact's full name."],
                        'phone'   => ['type' => 'string'],
                        'email'   => ['type' => 'string'],
                        'city'    => ['type' => 'string'],
                        'state'   => ['type' => 'string'],
                        'country' => ['type' => 'string'],
                        'note'    => ['type' => 'string', 'description' => 'Optional note to attach to the new contact.'],
                    ],
                    'required' => ['name'],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'create_lead',
                "Create a lead in a pipeline/stage, finding-or-creating the contact by phone/email. As on the web form, a sub-pipeline the assignee isn't responsible for is swapped for one they are. Fires the stage's follow-up ladder and Stage Change rules. For the contact's full profile (address, companies, source…) follow up with update_contact.",
                [
                    'type' => 'object',
                    'properties' => [
                        'title'        => ['type' => 'string', 'description' => 'Lead title / deal name.'],
                        'contact_name' => ['type' => 'string', 'description' => 'Used only when no existing contact matches phone/email.'],
                        'phone'        => ['type' => 'string'],
                        'email'        => ['type' => 'string'],
                        'pipeline_id'  => ['type' => 'integer', 'description' => 'From list_pipelines. Defaults to the master pipeline.'],
                        'stage_id'     => ['type' => 'integer', 'description' => "From list_pipelines. Defaults to that pipeline's first stage."],
                        'value'        => ['type' => 'number'],
                        'priority'     => ['type' => 'string', 'enum' => ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'], 'description' => 'Default medium.'],
                        'tags'         => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tag names (list_tags); unknown names are ignored.'],
                        'assigned_to'  => ['type' => 'integer', 'description' => 'User id, from list_rule_options. Defaults to the admin.'],
                    ],
                    'required' => ['title', 'contact_name'],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'create_lead_note',
                'Add a note to an existing lead, optionally with a file attached from a public link (shown on the lead timeline like a file attached in the panel).',
                [
                    'type' => 'object',
                    'properties' => [
                        'lead_id'   => ['type' => 'integer'],
                        'content'   => ['type' => 'string', 'description' => 'Note text. Optional when file_url is given.'],
                        'file_url'  => ['type' => 'string', 'description' => 'Public https link to a file to attach (any type, 20 MB max).'],
                        'file_name' => ['type' => 'string', 'description' => "Name to store it under. Default: the link's file name."],
                    ],
                    'required' => ['lead_id'],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'whatsapp_send_session_reply',
                "Send a free-form WhatsApp text/image/document to a lead or phone number, only while their 24-hour reply window is open (i.e. they messaged in the last 24h). Outside that window this fails — an approved template is needed to reopen it, which this tool does not send.",
                [
                    'type' => 'object',
                    'properties' => [
                        'lead_id'      => ['type' => 'integer', 'description' => 'Either this or phone is required.'],
                        'phone'        => ['type' => 'string'],
                        'body'         => ['type' => 'string', 'description' => 'Message text (becomes the caption if an attachment is also sent).'],
                        'image_url'    => ['type' => 'string', 'description' => 'Public URL of a JPG/PNG to send.'],
                        'document_url' => ['type' => 'string', 'description' => 'Public URL of a PDF to send.'],
                    ],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'send_bulk_sms',
                'Queue and send a bulk SMS to every contact/lead in the given pipeline stage(s).',
                $this->bulkSchema('sms_template_id')
            ),
            $this->def(
                'send_bulk_whatsapp',
                'Queue and send a bulk WhatsApp template message to every contact/lead in the given pipeline stage(s).',
                $this->bulkSchema('whatsapp_template_id', [
                    'variable_mappings' => ['type' => 'object', 'description' => 'MSG91 variable mapping, e.g. {"body":[{"position":1,"field":"contact.name"}]}.'],
                    'header_media_url'  => ['type' => 'string', 'description' => 'Required only if the template has an image/video/document header.'],
                    'header_media_name' => ['type' => 'string'],
                ])
            ),
            $this->def(
                'send_bulk_email',
                'Queue and send a bulk marketing email to every contact/lead in the given pipeline stage(s).',
                $this->bulkSchema('email_template_id')
            ),
            $this->def(
                'delete_contact',
                "Soft-delete one contact by id, and cascade-delete every lead attached to it. Recoverable (soft-delete), but affects the contact's leads too — use find_contact first if you need to see what will go with it.",
                [
                    'type' => 'object',
                    'properties' => [
                        'contact_id' => ['type' => 'integer'],
                    ],
                    'required' => ['contact_id'],
                    'additionalProperties' => false,
                ]
            ),
            $this->def(
                'delete_contacts',
                'Soft-delete every contact matching a pipeline-stage/datasource audience (same targeting as the send_bulk_* tools), cascading to their leads. Requires confirm:true. Can affect many contacts at once — use find_contact / list_pipelines to check the audience size first.',
                [
                    'type' => 'object',
                    'properties' => [
                        'source_type' => ['type' => 'string', 'enum' => ['sales', 'datasource'], 'description' => 'Sales-pipeline leads, or unconverted data-source contacts.'],
                        'stage_ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_pipelines.'],
                        'filters'     => ['type' => 'object', 'description' => 'Optional narrowing, e.g. {"city":"Pune"}.'],
                        'confirm'     => ['type' => 'boolean', 'description' => 'Must be true. A deliberate speed bump against an accidental mass delete.'],
                    ],
                    'required' => ['source_type', 'stage_ids', 'confirm'],
                    'additionalProperties' => false,
                ]
            ),
        ];
    }

    private function leadDefinitions(): array
    {
        $priorities = ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'];
        $id         = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            $this->def('list_leads', 'Search and page through leads. All filters are optional and combine.', [
                'type' => 'object',
                'properties' => [
                    'search'      => ['type' => 'string', 'description' => 'Matches lead title, contact name, phone or email.'],
                    'pipeline_id' => $id('From list_pipelines.'),
                    'stage_id'    => $id('From list_pipelines.'),
                    'status'      => ['type' => 'string', 'enum' => ['open', 'won', 'lost']],
                    'priority'    => ['type' => 'string', 'enum' => $priorities],
                    'assigned_to' => $id('User id, from list_rule_options.'),
                    'limit'       => $id('Page size, default 25, max 100.'),
                    'page'        => $id('1-based page number.'),
                ],
                'additionalProperties' => false,
            ]),
            $this->def('get_lead', 'Get one lead with its contact, tags, recent notes and recent activity.', [
                'type' => 'object',
                'properties' => ['lead_id' => $id('Lead id.')],
                'required' => ['lead_id'],
                'additionalProperties' => false,
            ]),
            $this->def('update_lead', 'Update a lead. Send only the fields to change. To change its stage use transfer_lead_stage. Setting status won/lost completes the lead\'s open follow-ups; changing assigned_to may move the lead to the new assignee\'s pipeline. The contact\'s own fields (phones, address, companies…) are changed with update_contact.', [
                'type' => 'object',
                'properties' => [
                    'lead_id'     => $id('Lead id.'),
                    'title'       => ['type' => 'string'],
                    'value'       => ['type' => 'number'],
                    'status'      => ['type' => 'string', 'enum' => ['open', 'won', 'lost']],
                    'priority'    => ['type' => 'string', 'enum' => $priorities],
                    'assigned_to' => $id('User id, from list_rule_options.'),
                    'tags'        => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tag names; replaces the lead\'s current tags.'],
                ],
                'required' => ['lead_id'],
                'additionalProperties' => false,
            ]),
            $this->def('transfer_lead_stage', 'Move a lead to another stage (stage ids from list_pipelines). A stage in a different pipeline moves the lead into that pipeline. Fires the same stage-change automation as dragging the card in the UI, including any active Stage Change / Submission rules.', [
                'type' => 'object',
                'properties' => [
                    'lead_id'  => $id('Lead id.'),
                    'stage_id' => $id('Target stage id.'),
                ],
                'required' => ['lead_id', 'stage_id'],
                'additionalProperties' => false,
            ]),
            $this->def('change_leads_pipeline', "Move one or more leads into a pipeline and stage at once (the pipeline list's bulk \"Change Pipeline\"). Optionally reassign them too; sub-pipelines belong to their responsible user (get_pipeline), so pass that user to keep leads with the pipeline's owner. Omit assigned_to to keep each lead's current user. Fires the same stage-change automation as the UI.", [
                'type' => 'object',
                'properties' => [
                    'lead_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Lead ids, from list_leads or find_contact.'],
                    'pipeline_id' => $id('Target pipeline, from list_pipelines.'),
                    'stage_id'    => $id('Target stage; must belong to pipeline_id.'),
                    'assigned_to' => $id('Optional new responsible user, from list_rule_options.'),
                ],
                'required' => ['lead_ids', 'pipeline_id', 'stage_id'],
                'additionalProperties' => false,
            ]),
            $this->def('list_rule_options', 'List the ids the rule tools accept: users, tags, follow-up types (used by submission rules) and lead priorities.', [
                'type' => 'object', 'properties' => (object) [], 'additionalProperties' => false,
            ]),
        ];
    }

    private function pipelineDefinitions(): array
    {
        $id = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            $this->def('get_pipeline', 'Get one pipeline with its stages and responsible users.', [
                'type' => 'object', 'properties' => ['pipeline_id' => $id('From list_pipelines.')],
                'required' => ['pipeline_id'], 'additionalProperties' => false,
            ]),
            $this->def('create_pipeline', "Create a pipeline. By default a sub-pipeline: with no stages it copies the master pipeline's stages, linked to them (or the default stage list when there is no master yet). Pass is_master: true to create the company's master (default) pipeline, only when it has none (list_pipelines shows is_master). A new company starts with no pipelines, so create its master first. The master gets the stages given, or the default stage list (DATABASE, CNR, INITIAL CONTACT, …). It shows every lead, takes no responsibles, and its stage edits (create_stage / update_stage) are mirrored to every sub-pipeline. Then set up stages with set_stage_followups and create_stage_tip.", [
                'type' => 'object',
                'properties' => [
                    'name'         => ['type' => 'string'],
                    'is_master'    => ['type' => 'boolean', 'description' => 'Create the master (default) pipeline. Fails if the company already has one.'],
                    'stages'       => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional stage names, in order; each name must be different. Omit for the master\'s stages (sub-pipeline) or the default stage list (master).'],
                    'responsibles' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Sub-pipelines only. User ids, from list_rule_options.'],
                    'link_existing_pipelines' => ['type' => 'boolean', 'description' => "Master only, default true: link the stages of sub-pipelines that already exist to the new master's stage of the same name, so their leads show on the master board and follow its stage edits. The result lists any stage left unlinked."],
                ],
                'required' => ['name'], 'additionalProperties' => false,
            ]),
            $this->def('update_pipeline', 'Rename a pipeline and/or replace its responsible users (not allowed on the master pipeline).', [
                'type' => 'object',
                'properties' => [
                    'pipeline_id'  => $id('From list_pipelines.'),
                    'name'         => ['type' => 'string'],
                    'responsibles' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Replaces the current set. User ids, from list_rule_options.'],
                ],
                'required' => ['pipeline_id'], 'additionalProperties' => false,
            ]),
            $this->def('create_stage', 'Add a stage to a pipeline. Adding to the master pipeline adds it to every sub-pipeline too.', [
                'type' => 'object',
                'properties' => [
                    'pipeline_id' => $id('From list_pipelines.'),
                    'name'        => ['type' => 'string'],
                    'position'    => $id('0-based position. Omit to add at the end.'),
                ],
                'required' => ['pipeline_id', 'name'], 'additionalProperties' => false,
            ]),
            $this->def('update_stage', 'Rename a stage and/or move it to a new 0-based position. Editing a master-pipeline stage mirrors to every sub-pipeline. To remove a stage use delete_stage.', [
                'type' => 'object',
                'properties' => [
                    'stage_id' => $id('From list_pipelines.'),
                    'name'     => ['type' => 'string'],
                    'position' => $id('New 0-based position.'),
                ],
                'required' => ['stage_id'], 'additionalProperties' => false,
            ]),
        ];
    }

    private function followupDefinitions(): array
    {
        $priorities = ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'];
        $id         = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $type       = ['type' => 'string', 'enum' => ['call', 'whatsapp']];
        $filters    = [
            'type'        => $type + ['description' => 'Only call or only WhatsApp follow-ups.'],
            'pipeline_id' => $id('From list_pipelines.'),
            'assigned_to' => $id("Only leads assigned to this user (list_rule_options)."),
            'lead_id'     => $id('Only this lead.'),
        ];
        $step = [
            'day_offset'  => $id('Days after the lead enters the stage (0 = same day). Must not decrease from one step to the next.'),
            'title'       => ['type' => 'string'],
            'priority'    => ['type' => 'string', 'enum' => $priorities, 'description' => 'Default medium.'],
            'description' => ['type' => 'string', 'description' => 'Description (Template): the message/script for the follow-up. May use {{name}}, {{business_name}}, {{phone}}, {{email}}, {{product_name:ID}}.'],
            'ai_notes'    => ['type' => 'string', 'description' => 'AI Notes: instructions for the AI working this follow-up (how to handle it, what to check). Not sent to the lead. Same variables allowed.'],
            'link'        => ['type' => 'string', 'description' => 'WhatsApp ladders only: a wa.me or shortcut link.'],
        ];
        $stageType = ['type' => 'string', 'enum' => ['call', 'whatsapp'], 'description' => "Which of the stage's two ladders."];

        return [
            $this->def('list_today_followups', "Today's active follow-ups (the ones a report can be submitted on), most urgent first — the navbar follow-up popup. Use type \"whatsapp\" for today's WhatsApp follow-ups; each carries its message description and link.", [
                'type' => 'object',
                'properties' => $filters + [
                    'include_completed' => ['type' => 'boolean', 'description' => 'Also list the ones already reported on today.'],
                ],
                'additionalProperties' => false,
            ]),
            $this->def('list_upcoming_followups', 'Open follow-ups over a date range, grouped by day with a per-day total — the Calendar page. Defaults to the 7 days from today.', [
                'type' => 'object',
                'properties' => $filters + [
                    'from'  => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD. Default today.'],
                    'days'  => $id('How many days, 1–62. Default 7.'),
                    'limit' => $id('Max follow-ups listed across all days, default 200, max 500. Day totals are always complete.'),
                ],
                'additionalProperties' => false,
            ]),
            $this->def('submit_followup_report', "Submit the report on an active follow-up (status in_progress, i.e. due today; see list_today_followups) — the lead panel's \"Complete task\". Closes the follow-up, records the report, logs it on the lead and runs Submission Rules. With next_followup_date it is rescheduled to that date instead of closed. Pending (future), missed, completed or cancelled follow-ups are refused.", [
                'type' => 'object',
                'properties' => [
                    'followup_id'        => $id('From list_today_followups.'),
                    'result'             => ['type' => 'string', 'description' => 'What happened (the report note).'],
                    'outcome_type'       => ['type' => 'string', 'description' => 'A follow-up type name, from list_followup_types (e.g. "Interested").'],
                    'next_followup_date' => ['type' => 'string', 'description' => 'Optional. Schedule the next follow-up: YYYY-MM-DD HH:MM (a bare date means 00:00). Today or later.'],
                    'reported_by'        => $id('Optional user id (list_users / list_rule_options) to file the report as — the team member who did the follow-up. Default: the admin.'),
                ],
                'required' => ['followup_id', 'result', 'outcome_type'],
                'additionalProperties' => false,
            ]),
            $this->def('list_followups', "Follow-ups across all leads, filtered by status, due date, user, pipeline, stage or lead — e.g. one user's open work, everything missed this week, or what was completed yesterday with each report. A follow-up belongs to the user its lead is assigned to. For one lead's full history use list_lead_followups.", [
                'type' => 'object',
                'properties' => $filters + [
                    'status'     => ['type' => 'string', 'enum' => ['open', 'active', 'pending', 'missed', 'completed', 'rescheduled', 'cancelled', 'all'], 'description' => "open (default) = pending + today's; active = due today; missed; completed; rescheduled; cancelled; all."],
                    'stage_id'   => $id("Only leads currently in this stage (list_pipelines)."),
                    'unassigned' => ['type' => 'boolean', 'description' => 'Only leads with no assigned user.'],
                    'from'       => ['type' => 'string', 'description' => 'Due on or after this date, YYYY-MM-DD.'],
                    'to'         => ['type' => 'string', 'description' => 'Due on or before this date, YYYY-MM-DD.'],
                    'limit'      => $id('Default 50, max 200.'),
                    'page'       => $id('1-based page.'),
                ],
                'additionalProperties' => false,
            ]),
            $this->def('followup_summary_by_user', 'Follow-up work per team member for a date range (default today): open follow-ups (call / WhatsApp), missed, and completed on the leads assigned to them, plus how many reports each person filed — busiest first, with totals and an unassigned row. Drill into one person with list_followups assigned_to.', [
                'type' => 'object',
                'properties' => [
                    'from'        => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default today.'],
                    'to'          => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default the same day as from. At most a year.'],
                    'type'        => $type + ['description' => 'Only call or only WhatsApp follow-ups.'],
                    'pipeline_id' => $id('Only leads in this pipeline (list_pipelines).'),
                ],
                'additionalProperties' => false,
            ]),
            $this->def('create_lead_followups', "Schedule one or more one-off follow-ups on a lead at exact dates/times, in addition to its stage's ladder. Due today = active straight away; later dates become active on their day. Like all open follow-ups they are cancelled if the lead changes stage. To give every lead in a stage a ladder, use set_stage_followups instead.", [
                'type' => 'object',
                'properties' => [
                    'lead_id'   => $id('From list_leads or find_contact.'),
                    'followups' => [
                        'type' => 'array',
                        'description' => 'Up to 50.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'type'   => $type,
                                'due_at' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM, today or later.'],
                            ] + array_diff_key($step, ['day_offset' => 1]),
                            'required' => ['type', 'due_at', 'title'],
                        ],
                    ],
                ],
                'required' => ['lead_id', 'followups'],
                'additionalProperties' => false,
            ]),
            $this->def('update_lead_followups', "Edit one or more open follow-ups (pending or today's) in one call: title, Description (Template), AI Notes, priority, call/WhatsApp, WhatsApp link. Each item changes only the fields it carries; if any item is invalid nothing is saved. To move one to another date/time use reschedule_followup; to change a whole stage's ladder use set_stage_followups.", [
                'type' => 'object',
                'properties' => [
                    'followups' => [
                        'type' => 'array',
                        'description' => 'Up to 100.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'followup_id' => $id('From list_lead_followups, list_today_followups or list_upcoming_followups.'),
                                'type'        => $type,
                            ] + array_diff_key($step, ['day_offset' => 1]),
                            'required' => ['followup_id'],
                        ],
                    ],
                ],
                'required' => ['followups'],
                'additionalProperties' => false,
            ]),

            // --- Follow-up types (https://setucrm.com/followup-type)
            $this->def('list_followup_types', 'List the follow-up (report) types — the outcome_type a report is filed under, and what Submission Rules count.', [
                'type' => 'object', 'properties' => (object) [], 'additionalProperties' => false,
            ]),
            $this->def('create_followup_type', 'Add a follow-up (report) type, e.g. "Interested" or "Call Not Picked".', [
                'type' => 'object',
                'properties' => ['name' => ['type' => 'string', 'description' => 'Unique per account.']],
                'required' => ['name'], 'additionalProperties' => false,
            ]),
            $this->def('update_followup_type', 'Rename a follow-up type. Past reports keep the old name; Submission Rules still using it are returned so they can be updated.', [
                'type' => 'object',
                'properties' => ['type_id' => $id('From list_followup_types.'), 'name' => ['type' => 'string']],
                'required' => ['type_id', 'name'], 'additionalProperties' => false,
            ]),
            $this->def('delete_followup_type', 'Delete a follow-up type. Past reports keep its name; Submission Rules still using it are returned.', [
                'type' => 'object',
                'properties' => ['type_id' => $id('From list_followup_types.')],
                'required' => ['type_id'], 'additionalProperties' => false,
            ]),

            // --- Stage ladders
            $this->def('list_followup_templates', 'List the Default Followup Setups (reusable call / WhatsApp ladders) with their steps, for set_stage_followups template_id.', [
                'type' => 'object',
                'properties' => ['type' => $type + ['description' => 'Only call or only WhatsApp setups.']],
                'additionalProperties' => false,
            ]),
            $this->def('get_stage_followups', "Get a stage's call and WhatsApp follow-up ladders. A sub-pipeline stage mirrored from the master shows the master stage's ladders (inherits_from_stage_id).", [
                'type' => 'object',
                'properties' => ['stage_id' => $id('From list_pipelines.')],
                'required' => ['stage_id'], 'additionalProperties' => false,
            ]),
            $this->def('set_stage_followups', "Set a stage's call or WhatsApp follow-up ladder — the pipeline stage menu's Call/WhatsApp Followup. Pass template_id to use a Default Followup Setup, or steps for a custom ladder of several follow-ups (day offset, title, priority, description). Every lead entering the stage gets the ladder; leads already in it are re-laddered per sync_mode. On the master pipeline it also applies to the sub-pipeline copies of the stage. Not allowed on mirrored sub-pipeline stages.", [
                'type' => 'object',
                'properties' => [
                    'stage_id'      => $id('From list_pipelines.'),
                    'followup_type' => $stageType,
                    'template_id'   => $id('A Default Followup Setup of the same type, from list_followup_templates.'),
                    'steps'         => ['type' => 'array', 'description' => 'Custom ladder, up to 50 steps.', 'items' => ['type' => 'object', 'properties' => $step, 'required' => ['day_offset', 'title']]],
                    'template_name' => ['type' => 'string', 'description' => 'Name for a custom ladder. Default "<stage> Call/WhatsApp Followups".'],
                    'lead_limit'    => $id("Stage lead limit. Default: keep the stage's current one (50 if unset)."),
                    'sync_mode'     => ['type' => 'string', 'enum' => ['replace', 'add', 'merge'], 'description' => "For leads already in the stage. replace (default, as the UI): cancel their open follow-ups of this type and rebuild from the ladder. add: keep them, add steps they lack and drop pending ones no longer in the ladder. merge: only add steps they lack."],
                ],
                'required' => ['stage_id', 'followup_type'], 'additionalProperties' => false,
            ]),
            $this->def('create_followup_template', 'Create a Default Followup Setup (sidebar: Call Followup / Whatsapp Followup → Default Followup Setup): a reusable ladder a stage can use via set_stage_followups template_id.', [
                'type' => 'object',
                'properties' => [
                    'type'  => $type + ['description' => 'Call or WhatsApp setup.'],
                    'name'  => ['type' => 'string'],
                    'steps' => ['type' => 'array', 'description' => 'Up to 50 steps.', 'items' => ['type' => 'object', 'properties' => $step, 'required' => ['day_offset', 'title']]],
                ],
                'required' => ['type', 'name', 'steps'], 'additionalProperties' => false,
            ]),
            $this->def('update_followup_template', "Replace a Default Followup Setup's steps (and optionally rename it). Every stage using it is re-laddered for the leads already in it, per sync_mode.", [
                'type' => 'object',
                'properties' => [
                    'type'        => $type,
                    'template_id' => $id('From list_followup_templates.'),
                    'name'        => ['type' => 'string', 'description' => 'Default: keep the current name.'],
                    'steps'       => ['type' => 'array', 'description' => 'The full new ladder, up to 50 steps.', 'items' => ['type' => 'object', 'properties' => $step, 'required' => ['day_offset', 'title']]],
                    'sync_mode'   => ['type' => 'string', 'enum' => ['replace', 'add', 'merge'], 'description' => 'As in set_stage_followups. Default replace.'],
                ],
                'required' => ['type', 'template_id', 'steps'], 'additionalProperties' => false,
            ]),
            $this->def('delete_followup_template', 'Delete a Default Followup Setup. Stages using it lose that ladder and its open follow-ups for their leads are deleted, as on the web page. Requires confirm:true.', [
                'type' => 'object',
                'properties' => [
                    'type'        => $type,
                    'template_id' => $id('From list_followup_templates.'),
                    'confirm'     => ['type' => 'boolean', 'description' => 'Must be true.'],
                ],
                'required' => ['type', 'template_id', 'confirm'], 'additionalProperties' => false,
            ]),
            $this->def('remove_stage_followups',"Detach a stage's call or WhatsApp ladder. Also deletes that type's open follow-ups for every lead in the stage (and its sub-pipeline copies on the master pipeline). Requires confirm:true.", [
                'type' => 'object',
                'properties' => [
                    'stage_id'      => $id('From list_pipelines.'),
                    'followup_type' => $stageType,
                    'confirm'       => ['type' => 'boolean', 'description' => 'Must be true.'],
                ],
                'required' => ['stage_id', 'followup_type', 'confirm'], 'additionalProperties' => false,
            ]),
        ];
    }

    private function reminderDefinitions(): array
    {
        $id = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            $this->def('list_reminders', "List lead reminders, soonest first. Defaults to all pending ones; for today's reminders pass from and to as today's date.", [
                'type' => 'object',
                'properties' => [
                    'status'  => ['type' => 'string', 'enum' => ['pending', 'done', 'all'], 'description' => 'Default pending.'],
                    'lead_id' => $id('Only this lead.'),
                    'from'    => ['type' => 'string', 'description' => 'YYYY-MM-DD, inclusive.'],
                    'to'      => ['type' => 'string', 'description' => 'YYYY-MM-DD, inclusive.'],
                    'limit'   => $id('Default 50, max 200.'),
                ],
                'additionalProperties' => false,
            ]),
            $this->def('create_reminder', "Add a reminder to a lead (the lead composer's Reminder). It shows on the lead's timeline and in the reminders bell on its day.", [
                'type' => 'object',
                'properties' => [
                    'lead_id'   => $id('From list_leads or find_contact.'),
                    'remind_at' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM, today or later.'],
                    'details'   => ['type' => 'string', 'description' => 'What to be reminded of.'],
                ],
                'required' => ['lead_id', 'remind_at'], 'additionalProperties' => false,
            ]),
            $this->def('update_reminder', 'Change a reminder: reschedule it, edit its details, or mark it done (status "done") / reopen it ("pending"). Send only the fields to change.', [
                'type' => 'object',
                'properties' => [
                    'reminder_id' => $id('From list_reminders.'),
                    'remind_at'   => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM, today or later.'],
                    'details'     => ['type' => 'string'],
                    'status'      => ['type' => 'string', 'enum' => ['pending', 'done']],
                ],
                'required' => ['reminder_id'], 'additionalProperties' => false,
            ]),
            $this->def('delete_reminder', 'Permanently delete a reminder and its entry on the lead timeline. To just close it, use update_reminder with status "done".', [
                'type' => 'object',
                'properties' => ['reminder_id' => $id('From list_reminders.')],
                'required' => ['reminder_id'], 'additionalProperties' => false,
            ]),
        ];
    }

    private function ruleDefinitions(): array
    {
        $ruleId = fn (string $tool) => ['rule_id' => ['type' => 'integer', 'description' => "From {$tool}."]];
        $withId = fn (string $tool, array $props, array $required = []) => [
            'type' => 'object', 'properties' => $ruleId($tool) + $props,
            'required' => array_merge(['rule_id'], $required), 'additionalProperties' => false,
        ];
        $idOnly = fn (string $tool) => ['type' => 'object', 'properties' => $ruleId($tool), 'required' => ['rule_id'], 'additionalProperties' => false];
        $filter = ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => ['active', 'draft']]], 'additionalProperties' => false];

        $waProps = $this->whatsappRuleProps();
        $scProps = $this->stageRuleProps();
        $srProps = $this->submissionRuleProps();

        $create = fn (array $props, array $required) => ['type' => 'object', 'properties' => $props, 'required' => $required, 'additionalProperties' => false];

        $messageId = [
            'type' => 'object', 'properties' => ['message_id' => ['type' => 'integer', 'description' => 'From list_whatsapp_reply_messages.']],
            'required' => ['message_id'], 'additionalProperties' => false,
        ];
        $messageProps = [
            'name'       => ['type' => 'string', 'description' => 'Short name to find it by.'],
            'body'       => ['type' => 'string', 'description' => 'The message text (max 4000 chars). Required unless media_url is set; becomes the caption with an attachment.'],
            'ai_hint'    => ['type' => 'string', 'description' => 'When the AI reply mode should pick this message (max 500).'],
            'media_type' => ['type' => 'string', 'enum' => ['image', 'document'], 'description' => 'image (JPG/PNG) or document (PDF). Default image.'],
            'media_url'  => ['type' => 'string', 'description' => 'Public https link to the file (2 MB max on WhatsApp).'],
            'media_name' => ['type' => 'string', 'description' => 'File name shown for a document.'],
        ];

        return [
            // --- WhatsApp rules (Reply Automations)
            $this->def('list_whatsapp_rules', 'List WhatsApp reply rules (reply automations).', $filter),
            $this->def('get_whatsapp_rule', 'Get one WhatsApp reply rule with all its branches and follow-up steps.', $idOnly('list_whatsapp_rules')),
            $this->def('create_whatsapp_rule', 'Create a WhatsApp reply rule: when a customer replies to a template, answer by matching their text against keyword branches. Saved as draft unless status is "active". Needs an active WhatsApp account. Text answers use library messages — see list_whatsapp_reply_messages / create_whatsapp_reply_message.', $create($waProps, ['name'])),
            $this->def('update_whatsapp_rule', 'Update a WhatsApp reply rule. Send only the fields to change; sending reply_rules replaces the entire branch list.', $withId('list_whatsapp_rules', $waProps)),
            $this->def('delete_whatsapp_rule', 'Permanently delete a WhatsApp reply rule and its branches. Its reply logs are kept. To pause it instead, set status to "draft" with update_whatsapp_rule.', $idOnly('list_whatsapp_rules')),
            $this->def('list_whatsapp_reply_messages', 'List the shared WhatsApp message library that reply rules answer with.', ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false]),
            $this->def('create_whatsapp_reply_message', 'Add an answer to the WhatsApp message library, for use as reply_message in a rule branch. Text, an image/PDF attachment, or both.', $create($messageProps, ['name'])),
            $this->def('get_whatsapp_reply_message', 'Get one library message in full, with every rule branch / follow-up / fallback that answers with it.', $messageId),
            $this->def('update_whatsapp_reply_message', 'Edit a library message; every rule using it sends the new wording. Send only the fields to change; media_url "" removes the attachment.', [
                'type' => 'object', 'properties' => $messageId['properties'] + $messageProps,
                'required' => ['message_id'], 'additionalProperties' => false,
            ]),
            $this->def('delete_whatsapp_reply_message', 'Delete a library message. Refused while any rule still answers with it (the error names them).', $messageId),
            $this->def('set_default_whatsapp_reply_message', "Make a library message the account's default reply (sent when an AI-mode rule cannot place a reply; moves off any other), or clear it with is_default false.", [
                'type' => 'object',
                'properties' => $messageId['properties'] + ['is_default' => ['type' => 'boolean']],
                'required' => ['message_id', 'is_default'], 'additionalProperties' => false,
            ]),
            $this->def('update_whatsapp_template_note', 'Set the "use this when" note on an approved WhatsApp template, which the AI reply mode reads. Survives a template resync.', [
                'type' => 'object',
                'properties' => [
                    'template_id' => ['type' => 'integer', 'description' => 'From list_templates (channel whatsapp).'],
                    'ai_hint'     => ['type' => ['string', 'null'], 'description' => 'Max 500 chars; empty or null clears it.'],
                ],
                'required' => ['template_id', 'ai_hint'], 'additionalProperties' => false,
            ]),
            $this->def('list_whatsapp_reply_logs', 'Reply Automation logs: each inbound WhatsApp reply a rule handled and what it sent back (sent / queued / skipped / failed, with the reason), newest first.', [
                'type' => 'object',
                'properties' => [
                    'rule_id' => ['type' => 'integer', 'description' => 'Only this WhatsApp rule (list_whatsapp_rules).'],
                    'lead_id' => ['type' => 'integer'],
                    'status'  => ['type' => 'string', 'enum' => ['sent', 'queued', 'skipped', 'failed']],
                    'limit'   => ['type' => 'integer', 'description' => 'Default 50, max 100.'],
                    'page'    => ['type' => 'integer'],
                ],
                'additionalProperties' => false,
            ]),

            // --- Stage change rules
            $this->def('list_stage_change_rules', 'List Stage Change Rules (actions run when a lead enters a stage).', $filter),
            $this->def('get_stage_change_rule', 'Get one Stage Change Rule with its email/WhatsApp/SMS steps.', $idOnly('list_stage_change_rules')),
            $this->def('create_stage_change_rule', 'Create a Stage Change Rule: when a lead enters the trigger stage, run the enabled actions. Saved as draft unless status is "active". An action_* flag must be true for its fields/steps to apply.', $create($scProps, ['name'])),
            $this->def('update_stage_change_rule', 'Update a Stage Change Rule. Send only the fields to change; sending a *_steps array replaces that action\'s steps.', $withId('list_stage_change_rules', $scProps)),
            $this->def('delete_stage_change_rule', 'Permanently delete a Stage Change Rule. To pause it instead, set status to "draft" with update_stage_change_rule.', $idOnly('list_stage_change_rules')),

            // --- Submission rules
            $this->def('list_submission_rules', 'List Submission Rules (act when a report/follow-up type has been submitted N times on a lead).', $filter),
            $this->def('get_submission_rule', 'Get one Submission Rule.', $idOnly('list_submission_rules')),
            $this->def('create_submission_rule', 'Create a Submission Rule: when a lead in the trigger stage has had condition_count reports of condition_followup_type, run the "true" actions; otherwise run the "false" action. Saved as draft unless status is "active".', $create($srProps, ['name', 'trigger_pipeline_id', 'trigger_stage_id', 'condition_followup_type', 'condition_count'])),
            $this->def('update_submission_rule', 'Update a Submission Rule. Send only the fields to change.', $withId('list_submission_rules', $srProps)),
            $this->def('delete_submission_rule', 'Permanently delete a Submission Rule. To pause it instead, set status to "draft" with update_submission_rule.', $idOnly('list_submission_rules')),
        ];
    }

    private function whatsappRuleProps(): array
    {
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $step = [
            'action_type'       => ['type' => 'string', 'enum' => ['text', 'template'], 'description' => 'text = a library message (needs reply_message); template = an approved template (needs reply_template).'],
            'reply_message'     => $int('Library message id, from list_whatsapp_reply_messages. For action_type "text".'),
            'reply_template'    => $int('WhatsApp template id, from list_templates. For action_type "template".'),
            'variable_mappings' => ['type' => 'object', 'description' => 'Template variable mapping, e.g. {"body":[{"position":1,"field":"contact.name"}]}.'],
            'header_media_url'  => ['type' => 'string', 'description' => 'Required only if the template has an image/video/document header.'],
            'header_media_name' => ['type' => 'string'],
            'delay_unit'        => ['type' => 'string', 'enum' => ['instant', 'minutes', 'hours', 'days'], 'description' => 'Default instant.'],
            'delay_value'       => $int('Wait before sending (ignored when instant).'),
        ];

        return [
            'name'                => ['type' => 'string'],
            'status'              => ['type' => 'string', 'enum' => ['active', 'draft']],
            'trigger_template_id' => $int('Only answer replies to this WhatsApp template (list_templates). Omit for any reply.'),
            'pipeline_type'       => ['type' => 'string', 'enum' => ['sales', 'datasource'], 'description' => 'Scope the rule to a pipeline (with pipeline_id).'],
            'pipeline_id'         => $int('From list_pipelines. Omit for an unscoped rule.'),
            'stage_ids'           => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Limit to these stages of that pipeline.'],
            'match_mode'          => ['type' => 'string', 'enum' => ['keyword', 'ai'], 'description' => 'keyword (default) uses reply_rules; ai needs no branches.'],
            'ai_instructions'     => ['type' => 'string'],
            'reply_rules'         => [
                'type' => 'array',
                'description' => 'Branches, tried in order. Required for keyword mode.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label'      => ['type' => 'string'],
                        'match_type' => ['type' => 'string', 'enum' => ['contains', 'equals', 'starts_with', 'regex', 'any']],
                        'keywords'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Not needed for match_type "any".'],
                        'is_active'  => ['type' => 'boolean'],
                        'steps'      => ['type' => 'array', 'description' => 'Optional further messages queued after this answer.', 'items' => ['type' => 'object', 'properties' => $step]],
                    ] + $step,
                ],
            ],
            'fallback_action'     => ['type' => 'string', 'enum' => ['none', 'template', 'text'], 'description' => 'What to send when no branch matches.'],
            'fallback_template_id' => $int('For fallback_action "template".'),
            'fallback_message_id' => $int('Library message id, for fallback_action "text".'),
            'fallback_variable_mappings' => ['type' => 'object'],
            'fallback_header_media_url'  => ['type' => 'string'],
            'fallback_header_media_name' => ['type' => 'string'],
            'cooldown_minutes'    => $int('Min minutes between auto-replies to one contact; 0 = off.'),
            'max_replies_per_contact' => $int('Cap on auto-replies per contact; 0 = unlimited.'),
        ];
    }

    private function stageRuleProps(): array
    {
        $int  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $delay = [
            'delay_unit'  => ['type' => 'string', 'enum' => ['instant', 'minutes', 'hours', 'days']],
            'delay_value' => $int('Wait before sending (ignored when instant).'),
        ];
        $steps = fn (string $field, string $d, array $extra = []) => [
            'type' => 'array', 'description' => $d,
            'items' => ['type' => 'object', 'properties' => $delay + [$field => $int('Template id, from list_templates.')] + $extra, 'required' => ['delay_unit', $field]],
        ];

        return [
            'name'                  => ['type' => 'string'],
            'status'                => ['type' => 'string', 'enum' => ['active', 'draft']],
            'trigger_pipeline_type' => ['type' => 'string', 'enum' => ['sales', 'datasource']],
            'trigger_pipeline_id'   => $int('Pipeline (or data source) the trigger stage is in. From list_pipelines.'),
            'trigger_stage_id'      => $int('Run when a lead enters this stage. From list_pipelines.'),
            'action_move_lead'      => $bool('Move the lead to action_move_stage_id.'),
            'action_move_pipeline_id' => $int('From list_pipelines.'),
            'action_move_stage_id'  => $int('From list_pipelines.'),
            'action_label_change'   => $bool('Apply action_label_id.'),
            'action_label_id'       => $int('Tag id, from list_rule_options.'),
            'action_transfer_user'  => $bool('Reassign to action_user_id.'),
            'action_user_id'        => $int('User id, from list_rule_options.'),
            'action_reminder'       => $bool('Create a reminder.'),
            'reminder_details'      => ['type' => 'string'],
            'action_priority_change' => $bool('Set action_priority, or shift it by action_priority_shift.'),
            'action_priority'       => ['type' => 'string', 'enum' => ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low']],
            'action_priority_shift' => ['type' => 'string', 'enum' => ['up', 'down']],
            'action_send_email'     => $bool('Send the email_steps.'),
            'action_courier'        => $bool('Courier action.'),
            'action_whatsapp_followup' => $bool('WhatsApp follow-up action.'),
            'action_whatsapp_api'   => $bool('Send the whatsapp_steps. Needs an active WhatsApp account.'),
            'action_sms'            => $bool('Send the sms_steps. Needs an active SMS provider.'),
            'action_delete_contact' => $bool('Delete the contact.'),
            'action_false_type'     => ['type' => 'string', 'enum' => ['skip', 'move', 'notify'], 'description' => 'Default skip.'],
            'action_false_pipeline_id' => $int('For action_false_type "move".'),
            'action_false_stage_id' => $int('For action_false_type "move".'),
            'email_steps'           => $steps('email_template', 'Required when action_send_email is true.'),
            'whatsapp_steps'        => $steps('whatsapp_template', 'Required when action_whatsapp_api is true.', [
                'variable_mappings' => ['type' => 'object'],
                'header_media_url'  => ['type' => 'string', 'description' => 'Required only for templates with a media header.'],
                'header_media_name' => ['type' => 'string'],
            ]),
            'sms_steps'             => $steps('sms_template', 'Required when action_sms is true.'),
        ];
    }

    private function submissionRuleProps(): array
    {
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            'name'                    => ['type' => 'string'],
            'status'                  => ['type' => 'string', 'enum' => ['active', 'draft']],
            'trigger_pipeline_id'     => $int('From list_pipelines.'),
            'trigger_stage_id'        => $int('Applies to leads in this stage. From list_pipelines.'),
            'condition_followup_type' => ['type' => 'string', 'description' => 'A follow-up type name, from list_rule_options.followup_types.'],
            'condition_count'         => $int('How many reports of that type on the lead (1–100).'),
            'action_true_pipeline_id' => $int('If met: move the lead here (with action_true_stage_id).'),
            'action_true_stage_id'    => $int('If met: target stage.'),
            'action_true_label_id'    => $int('If met: apply this tag (list_rule_options).'),
            'action_true_user_id'     => $int('If met: reassign to this user (list_rule_options).'),
            'action_true_priority'    => ['type' => 'string', 'enum' => ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low']],
            'action_true_priority_shift' => ['type' => 'string', 'enum' => ['up', 'down']],
            'action_true_email_marketing_template_id' => $int('If met: send this email template (list_templates, channel email).'),
            'action_false_type'       => ['type' => 'string', 'enum' => ['skip', 'move', 'notify'], 'description' => 'If not met. Default skip.'],
            'action_false_pipeline_id' => $int('For action_false_type "move".'),
            'action_false_stage_id'   => $int('For action_false_type "move".'),
        ];
    }

    /** Every AI tool call runs inside AiContext, so the code it reaches knows the AI is acting. */
    public function call(string $name, array $args, ?User $admin, bool $isMaster = false): array
    {
        return \App\Support\AiContext::run(fn () => $this->dispatchTool($name, $args, $admin, $isMaster));
    }

    private function dispatchTool(string $name, array $args, ?User $admin, bool $isMaster = false): array
    {
        if ($isMaster) {
            if ($name === 'list_admins') {
                return ['admins' => $this->companyAdmins()->orderBy('name')->get(['name', 'email'])->toArray()];
            }

            if ($tool = app(SuperAdminTools::class)->tools()[$name] ?? null) {
                return ($tool['handler'])($args);
            }

            if (empty($args['admin_email'])) {
                throw new McpToolException('admin_email is required. Call list_admins to see the accounts available.');
            }

            $admin = $this->companyAdmins()->where('email', $args['admin_email'])->first()
                ?? throw new McpToolException("No admin account with email {$args['admin_email']}. Use list_admins.");
        }
        unset($args['admin_email']);

        // Bulk gate: a tool that changes many records at once runs as one bulk batch.
        $manyArg = ((array) config('bulkgate.mcp_bulk_tools_when_many', []))[$name] ?? null;
        $isBulkTool = in_array($name, (array) config('bulkgate.mcp_bulk_tools', []), true)
            || ($manyArg && is_array($args[$manyArg] ?? null) && count($args[$manyArg]) > 1);
        if ($isBulkTool && ! \App\BulkGate\Origin::isBulk()) {
            return \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::BULK_ACTION, fn () => $this->call($name, $args, $admin, false));
        }

        // A lead whose AI switch is off is read-only for AI: agents may read it and update the CRM, but may not
        // write to the customer themselves. A person's own message goes through with human_confirmed.
        $humanConfirmed = filter_var($args[\App\Services\LeadAi::CONFIRM_ARG] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($args[\App\Services\LeadAi::CONFIRM_ARG]);
        if ($refusal = \App\Services\LeadAi::mcpRefusal($name, $args, $admin, $humanConfirmed)) {
            throw new McpToolException($refusal);
        }

        return match ($name) {
            'list_pipelines'              => $this->catalog->listPipelines($admin),
            'list_templates'              => $this->catalog->listTemplates($admin, $args),
            'find_contact'                => $this->contacts->find($admin, $args),
            'create_contact'              => $this->contacts->create($admin, $args),
            'create_lead'                 => $this->leads->create($admin, $args),
            'create_lead_note'            => $this->leads->createNote($admin, $args),
            'whatsapp_send_session_reply' => $this->whatsapp->sendSessionReply($admin, $args),
            'send_bulk_sms'               => $this->bulk->sendSms($admin, $args),
            'send_bulk_whatsapp'          => $this->bulk->sendWhatsapp($admin, $args),
            'send_bulk_email'             => $this->bulk->sendEmail($admin, $args),
            'delete_contact'              => $this->delete->deleteContact($admin, $args),
            'delete_contacts'             => $this->delete->deleteContacts($admin, $args),
            'list_leads'                  => $this->leads->list($admin, $args),
            'get_lead'                    => $this->leads->get($admin, $args),
            'update_lead'                 => $this->leads->update($admin, $args),
            'transfer_lead_stage'         => $this->leads->transferStage($admin, $args),
            'change_leads_pipeline'       => $this->leads->changePipeline($admin, $args),
            'list_rule_options'           => $this->catalog->listRuleOptions($admin),
            'get_pipeline'                => $this->pipelines->get($admin, $args),
            'create_pipeline'             => $this->pipelines->create($admin, $args),
            'update_pipeline'             => $this->pipelines->update($admin, $args),
            'create_stage'                => $this->pipelines->createStage($admin, $args),
            'update_stage'                => $this->pipelines->updateStage($admin, $args),
            'list_whatsapp_rules'         => $this->whatsappRules->list($admin, $args),
            'get_whatsapp_rule'           => $this->whatsappRules->get($admin, $args),
            'create_whatsapp_rule'        => $this->whatsappRules->create($admin, $args),
            'update_whatsapp_rule'        => $this->whatsappRules->update($admin, $args),
            'delete_whatsapp_rule'        => $this->whatsappRules->delete($admin, $args),
            'list_whatsapp_reply_messages' => $this->whatsappRules->listMessages($admin),
            'create_whatsapp_reply_message' => $this->whatsappRules->createMessage($admin, $args),
            'list_stage_change_rules'     => $this->stageRules->list($admin, $args),
            'get_stage_change_rule'       => $this->stageRules->get($admin, $args),
            'create_stage_change_rule'    => $this->stageRules->create($admin, $args),
            'update_stage_change_rule'    => $this->stageRules->update($admin, $args),
            'delete_stage_change_rule'    => $this->stageRules->delete($admin, $args),
            'list_submission_rules'       => $this->submissionRules->list($admin, $args),
            'get_submission_rule'         => $this->submissionRules->get($admin, $args),
            'create_submission_rule'      => $this->submissionRules->create($admin, $args),
            'update_submission_rule'      => $this->submissionRules->update($admin, $args),
            'delete_submission_rule'      => $this->submissionRules->delete($admin, $args),
            'list_today_followups'        => $this->followups->listToday($admin, $args),
            'list_upcoming_followups'     => $this->followups->listUpcoming($admin, $args),
            'submit_followup_report'      => $this->followups->submitReport($admin, $args),
            'create_lead_followups'       => $this->followups->createForLead($admin, $args),
            'update_lead_followups'       => $this->followups->updateMany($admin, $args),
            'list_followups'              => $this->followups->listFollowups($admin, $args),
            'followup_summary_by_user'    => $this->followups->summaryByUser($admin, $args),
            'list_followup_types'         => $this->followupSetup->listTypes($admin),
            'create_followup_type'        => $this->followupSetup->createType($admin, $args),
            'update_followup_type'        => $this->followupSetup->updateType($admin, $args),
            'delete_followup_type'        => $this->followupSetup->deleteType($admin, $args),
            'list_followup_templates'     => $this->followupSetup->listTemplates($admin, $args),
            'create_followup_template'    => $this->followupSetup->createTemplate($admin, $args),
            'update_followup_template'    => $this->followupSetup->updateTemplate($admin, $args),
            'delete_followup_template'    => $this->followupSetup->deleteTemplate($admin, $args),
            'get_whatsapp_reply_message'  => $this->whatsappRules->getMessage($admin, $args),
            'update_whatsapp_reply_message' => $this->whatsappRules->updateMessage($admin, $args),
            'delete_whatsapp_reply_message' => $this->whatsappRules->deleteMessage($admin, $args),
            'set_default_whatsapp_reply_message' => $this->whatsappRules->setDefaultMessage($admin, $args),
            'update_whatsapp_template_note' => $this->whatsappRules->updateTemplateNote($admin, $args),
            'list_whatsapp_reply_logs'    => $this->whatsappRules->listLogs($admin, $args),
            'get_stage_followups'         => $this->followupSetup->getStageFollowups($admin, $args),
            'set_stage_followups'         => $this->followupSetup->setStageFollowups($admin, $args),
            'remove_stage_followups'      => $this->followupSetup->removeStageFollowups($admin, $args),
            'list_reminders'              => $this->reminders->list($admin, $args),
            'create_reminder'             => $this->reminders->create($admin, $args),
            'update_reminder'             => $this->reminders->update($admin, $args),
            'delete_reminder'             => $this->reminders->delete($admin, $args),
            default                       => $this->callModule($name, $admin, $args),
        };
    }

    private function callModule(string $name, User $admin, array $args): array
    {
        $tool = $this->moduleTools()[$name]
            ?? throw new McpProtocolException(-32601, "Unknown tool: {$name}");

        return ($tool['handler'])($admin, $args);
    }

    private function bulkSchema(string $templateField, array $extra = []): array
    {
        return [
            'type' => 'object',
            'properties' => array_merge([
                'source_type'  => ['type' => 'string', 'enum' => ['sales', 'datasource'], 'description' => 'Sales-pipeline leads, or unconverted data-source contacts.'],
                'stage_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_pipelines.'],
                $templateField => ['type' => 'integer', 'description' => 'From list_templates.'],
                'queue_name'   => ['type' => 'string'],
            ], $extra),
            'required' => ['source_type', 'stage_ids', $templateField],
            'additionalProperties' => false,
        ];
    }

    private function def(string $name, string $description, array $inputSchema): array
    {
        return ['name' => $name, 'description' => $description, 'inputSchema' => $inputSchema];
    }
}
