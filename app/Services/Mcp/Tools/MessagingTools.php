<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\ConnectWebsiteController;
use App\Http\Controllers\Admin\FormulaController;
use App\Http\Controllers\Admin\SmsTemplateController;
use App\Http\Controllers\Admin\WebsiteIntegrationController;
use App\Http\Controllers\Admin\WhatsappApiTemplateController;
use App\Http\Controllers\Admin\WhatsAppAccountController;
use App\Http\Requests\Admin\ConnectWebsiteRequest;
use App\Models\ConnectWebsite;
use App\Models\EmailMarketingTemplate;
use App\Models\FormulaRule;
use App\Models\PiplelineStages;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Models\Source;
use App\Models\StageChangeRuleStep;
use App\Models\User;
use App\Models\WebsiteEvent;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappApiTemplate;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\WhatsappApiService;
use App\Support\WebsiteEventCatalogue;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The messaging setup a bulk send or automation depends on: SMS templates and
 * providers, WhatsApp API templates and accounts (sidebar: Template), the
 * Email Marketing websites whose templates bulk email sends, and Website
 * Integrations, where ecommerce sites post events that move leads (sidebar:
 * Connect Website).
 *
 * Writes run the page's own controller action as the admin, so validation and
 * side effects (template re-import, event re-matching, cascades) stay those of
 * the UI. Every id is checked against the tenant first, because several of
 * those actions load by id before checking ownership. Credentials are accepted
 * but only ever returned masked, except a website integration's signing secret,
 * which is shown once when it is generated.
 */
class MessagingTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $int    = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str    = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool   = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $paging = ['limit' => $int('Page size, default 50, max 200.'), 'page' => $int('1-based page number.')];
        $object = fn (array $props, array $required = []) => [
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'additionalProperties' => false,
        ] + ($required ? ['required' => $required] : []);

        $smsTemplateId = $int('From list_templates (channel sms).');
        $providerId    = $int('From list_sms_providers.');
        $waTemplateId  = $int('From list_templates (channel whatsapp).');
        $websiteId     = $int('From list_connected_websites.');
        $integrationId = $int('From list_website_integrations.');
        $accountId     = $int('From list_whatsapp_accounts.');

        $smsFields = [
            'name'                 => $str('Template name shown in the CRM.'),
            'provider'             => $str('Name of an active SMS provider (list_sms_providers).'),
            'message'              => $str('Message text. Insert CRM values as ##variable##, e.g. ##contact_name## (get_sms_template lists them).'),
            'provider_template_id' => $str('The template id registered with the SMS provider (DLT / MSG91). Optional on create, required once the template is edited.'),
        ];
        $providerFields = [
            'name'       => $str('Provider name; SMS templates refer to it by this name. Unique per tenant.'),
            'api_secret' => $str('API secret / auth token (MSG91 auth key). Never returned in full. Pass "" to clear.'),
            'sender_id'  => $str('Sender ID / from number.'),
            'is_active'  => $bool('Only active providers can send and be picked for templates.'),
        ];
        $integrationFields = [
            'name'                => $str('Website name, shown on the lead timeline.'),
            'pipeline_id'         => $int('Sales pipeline whose stages the events move leads through (list_pipelines).'),
            'source_id'           => ['type' => ['integer', 'null'], 'description' => 'Lead source for new leads; null for none.'],
            'default_assignee_id' => ['type' => ['integer', 'null'], 'description' => 'User new leads are assigned to (list_rule_options users); null for the pipeline\'s responsible person.'],
            'is_active'           => $bool('When false, incoming events are rejected.'),
        ];
        $accountFields = [
            'name'              => $str('A friendly account name.'),
            'auth_key'          => $str('MSG91 auth key. Never returned in full.'),
            'integrated_number' => $str('The WhatsApp number integrated with MSG91, with country code and no +, e.g. 919876543210. Must not be registered on any other account: inbound replies are routed to a tenant by this number.'),
            'is_active'         => $bool('The first active account is the one every WhatsApp send and sync uses.'),
        ];

        return [
            // --- SMS templates (sidebar: Template → SMS Template)
            'get_sms_template' => [
                'description' => 'Get one SMS template with its message, provider template id and the ##variables## it can use (sidebar: Template → SMS Template). List them with list_templates (channel sms).',
                'schema'      => $object(['template_id' => $smsTemplateId], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->getSmsTemplate($admin, $args),
            ],
            'create_sms_template' => [
                'description' => 'Create an SMS template for bulk SMS and stage-change rules (Template → SMS Template → Add).',
                'schema'      => $object($smsFields, ['name', 'provider', 'message']),
                'handler'     => fn (User $admin, array $args) => $this->createSmsTemplate($admin, $args),
            ],
            'update_sms_template' => [
                'description' => 'Edit an SMS template; only the fields passed change. The website requires provider_template_id on every edit.',
                'schema'      => $object(['template_id' => $smsTemplateId] + $smsFields, ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateSmsTemplate($admin, $args),
            ],
            'delete_sms_template' => [
                'description' => 'Delete an SMS template. Stage-change rule steps that send it lose their template, and past bulk SMS batches using it can no longer be retried or resent.',
                'schema'      => $object(['template_id' => $smsTemplateId], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteSmsTemplate($admin, $args),
            ],

            // --- SMS providers (sidebar: Template → SMS Provider)
            'list_sms_providers' => [
                'description' => 'List SMS providers (sidebar: Template → SMS Provider) with sender id, active state and how many SMS templates use each. API secrets are masked.',
                'schema'      => $object(['is_active' => $bool('Only active (true) or inactive (false) providers.')] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listSmsProviders($admin, $args),
            ],
            'create_sms_provider' => [
                'description' => 'Add an SMS provider (its MSG91 credentials). Active by default.',
                'schema'      => $object($providerFields, ['name']),
                'handler'     => fn (User $admin, array $args) => $this->createSmsProvider($admin, $args),
            ],
            'update_sms_provider' => [
                'description' => 'Edit an SMS provider; only the fields passed change. Templates refer to a provider by name, so a rename returns the templates still on the old name.',
                'schema'      => $object(['provider_id' => $providerId] + $providerFields, ['provider_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateSmsProvider($admin, $args),
            ],
            'delete_sms_provider' => [
                'description' => 'Delete an SMS provider. Templates naming it can no longer send until pointed at another provider; they are returned.',
                'schema'      => $object(['provider_id' => $providerId], ['provider_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteSmsProvider($admin, $args),
            ],

            // --- WhatsApp API templates (Template → WhatsApp API Templates)
            'get_whatsapp_template' => [
                'description' => 'Get one WhatsApp API template: MSG91 name, body text, {{n}} variables to map, and whether it needs header media (WhatsApp API Templates page). List them with list_templates (channel whatsapp).',
                'schema'      => $object(['template_id' => $waTemplateId], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->getWhatsappTemplate($admin, $args),
            ],
            'sync_whatsapp_templates' => [
                'description' => 'Sync from MSG91 ("Sync from MSG91"): CALLS MSG91 with the active WhatsApp account, imports approved templates, and deletes local templates MSG91 no longer has. Returns the synced list.',
                'schema'      => $object([]),
                'handler'     => fn (User $admin, array $args) => $this->syncWhatsappTemplates($admin),
            ],
            'create_whatsapp_template' => [
                'description' => 'Register a WhatsApp template by its MSG91 name without syncing. No page uses this; prefer sync_whatsapp_templates. It has no body or variables until a sync fills them, and a sync deletes it if MSG91 has no template by that name.',
                'schema'      => $object([
                    'name'          => $str('Display name in the CRM.'),
                    'template_name' => $str('The exact template name in MSG91.'),
                ], ['name', 'template_name']),
                'handler'     => fn (User $admin, array $args) => $this->createWhatsappTemplate($admin, $args),
            ],
            'delete_whatsapp_template' => [
                'description' => 'Delete a WhatsApp API template from the CRM (not from MSG91; the next sync brings an approved one back). Stage-change rule steps that send it lose their template.',
                'schema'      => $object(['template_id' => $waTemplateId], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteWhatsappTemplate($admin, $args),
            ],

            // --- Email Marketing websites (sidebar: Connect Website → Email Marketing)
            'list_connected_websites' => [
                'description' => 'List Email Marketing websites (sidebar: Connect Website → Email Marketing) with the email templates imported from each. Bulk email and Submission Rules send these templates through the website.',
                'schema'      => $object($paging),
                'handler'     => fn (User $admin, array $args) => $this->listWebsites($admin, $args),
            ],
            'create_connected_website' => [
                'description' => 'Connect an Email Marketing website by its templates URL (must include ?company_id=N). CALLS THAT URL and imports its templates; nothing is saved if it does not answer with templates.',
                'schema'      => $object(['url' => $str('Templates API URL, e.g. https://site.com/api/templates/?company_id=1.')], ['url']),
                'handler'     => fn (User $admin, array $args) => $this->createWebsite($admin, $args),
            ],
            'update_connected_website' => [
                'description' => 'Change a website\'s URL. CALLS THE URL and re-imports every template with NEW ids: Submission Rules sending its old templates are deleted, and stage-change steps lose them. Needs confirm: true when that would happen.',
                'schema'      => $object([
                    'website_id' => $websiteId,
                    'url'        => $str('New templates API URL (with ?company_id=N).'),
                    'confirm'    => $bool('Required as true when Submission Rules or stage-change steps use this website\'s templates.'),
                ], ['website_id', 'url']),
                'handler'     => fn (User $admin, array $args) => $this->updateWebsite($admin, $args),
            ],
            'delete_connected_website' => [
                'description' => 'Remove an Email Marketing website with all its templates AND every Submission Rule that sends one of them (as the page warns).',
                'schema'      => $object([
                    'website_id' => $websiteId,
                    'confirm'    => $bool('Must be true: its templates and the Submission Rules using them are deleted.'),
                ], ['website_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->deleteWebsite($admin, $args),
            ],
            'sync_email_templates' => [
                'description' => 'Re-fetch the email templates of every connected website (the refresh button beside the email template picker). CALLS EACH WEBSITE; adds new templates, renames changed ones, and deletes removed ones, which also deletes Submission Rules sending them. Returns the templates and any website that failed.',
                'schema'      => $object([]),
                'handler'     => fn (User $admin, array $args) => $this->syncEmailTemplates($admin),
            ],

            // --- Website integrations (sidebar: Connect Website → Website Integrations)
            'list_website_integrations' => [
                'description' => 'List website integrations (sidebar: Connect Website → Website Integrations): ecommerce sites that post events which move leads through a pipeline.',
                'schema'      => $object(['is_active' => $bool('Only active (true) or inactive (false) integrations.')] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listIntegrations($admin, $args),
            ],
            'get_website_integration' => [
                'description' => 'One website integration: webhook URL, masked secret, each event → stage mapping, the pipeline\'s stages, health and recent event log. Like opening the page, it adds any new catalogue event as unmapped.',
                'schema'      => $object([
                    'integration_id' => $integrationId,
                    'logs_limit'     => $int('Recent log entries, default 20, max 100.'),
                    'logs_status'    => ['type' => 'string', 'enum' => ['queued', 'processing', 'processed', 'ignored', 'failed'], 'description' => 'Only log entries in this state.'],
                    'include_brief'  => $bool('Also return the developer brief text the page offers to copy (the secret stays masked in it).'),
                ], ['integration_id']),
                'handler'     => fn (User $admin, array $args) => $this->getIntegration($admin, $args),
            ],
            'create_website_integration' => [
                'description' => 'Add a website integration. Generates the webhook URL and signing secret (returned IN FULL ONLY HERE; store it now) and pre-maps each event to the pipeline stage whose name matches.',
                'schema'      => $object($integrationFields, ['name', 'pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->createIntegration($admin, $args),
            ],
            'update_website_integration' => [
                'description' => 'Edit an integration\'s settings; only the fields passed change. Changing pipeline_id clears the event mapping and re-matches it to the new pipeline by stage name.',
                'schema'      => $object(['integration_id' => $integrationId] + $integrationFields, ['integration_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateIntegration($admin, $args),
            ],
            'delete_website_integration' => [
                'description' => 'Remove a website integration. Its webhook URL starts returning 404; leads it created stay.',
                'schema'      => $object(['integration_id' => $integrationId], ['integration_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteIntegration($admin, $args),
            ],
            'set_website_integration_mapping' => [
                'description' => 'Point events at stages (the Events → Stages table). Only the events passed change. A stage must belong to the integration\'s pipeline; null unmaps the event so it is ignored.',
                'schema'      => $object([
                    'integration_id' => $integrationId,
                    'mapping'        => [
                        'type'                 => 'object',
                        'description'          => 'Event name => stage id or null, e.g. {"order.placed": 12, "cart.updated": null}. Event names and stage ids come from get_website_integration.',
                        'additionalProperties' => ['type' => ['integer', 'null']],
                    ],
                ], ['integration_id', 'mapping']),
                'handler'     => fn (User $admin, array $args) => $this->saveMapping($admin, $args),
            ],
            'rotate_website_integration_secret' => [
                'description' => 'Give a website integration a new signing secret (X-Webhook-Secret, returned in full) and, with regenerate_url, a new webhook URL too. The old secret / URL stop working at once: update the website straight away.',
                'schema'      => $object([
                    'integration_id' => $integrationId,
                    'regenerate_url' => ['type' => 'boolean', 'description' => 'Also issue a new webhook URL (the old one starts returning 404). Default false.'],
                    'confirm'        => ['type' => 'boolean', 'description' => 'Must be true.'],
                ], ['integration_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->rotateIntegrationSecret($admin, $args),
            ],
            'clear_website_integration_logs' => [
                'description' => 'Delete every event log entry of an integration (Activity → Clear). Leads and stage moves are untouched.',
                'schema'      => $object(['integration_id' => $integrationId], ['integration_id']),
                'handler'     => fn (User $admin, array $args) => $this->clearLogs($admin, $args),
            ],

            // --- WhatsApp accounts (sidebar: Connect Website → WhatsApp Accounts)
            'list_whatsapp_accounts' => [
                'description' => 'List WhatsApp (MSG91) accounts (sidebar: WhatsApp Accounts), marking the one sends use. Auth keys are masked.',
                'schema'      => $object($paging),
                'handler'     => fn (User $admin, array $args) => $this->listAccounts($admin, $args),
            ],
            'create_whatsapp_account' => [
                'description' => 'Add a WhatsApp (MSG91) account. Active by default.',
                'schema'      => $object($accountFields, ['name', 'auth_key', 'integrated_number']),
                'handler'     => fn (User $admin, array $args) => $this->createAccount($admin, $args),
            ],
            'update_whatsapp_account' => [
                'description' => 'Edit a WhatsApp account; only the fields passed change (the auth key is kept unless given).',
                'schema'      => $object(['account_id' => $accountId] + $accountFields, ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateAccount($admin, $args),
            ],
            'delete_whatsapp_account' => [
                'description' => 'Delete a WhatsApp account. With no active account left, WhatsApp sends, syncs and reply routing for its number stop.',
                'schema'      => $object(['account_id' => $accountId], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteAccount($admin, $args),
            ],
        ];
    }

    // =============================================================== SMS templates

    public function getSmsTemplate(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $template = $this->ownedSmsTemplate($adminId, $args);
        $provider = SmsProvider::where('admin_id', $adminId)->where('name', $template->provider)->first();

        preg_match_all('/##([\w.]+)##/', (string) $template->message, $used);

        return $this->smsTemplatePayload($template) + [
            'provider_status'     => !$provider ? 'missing' : ($provider->is_active ? 'active' : 'inactive'),
            'variables_used'      => array_values(array_unique($used[1])),
            'available_variables' => collect([...SmsTemplateController::leadVariables(), ...SmsTemplateController::contactVariables()])
                ->map(fn ($v) => ['placeholder' => "##{$v['key']}##", 'label' => $v['label']])->values(),
        ];
    }

    public function createSmsTemplate(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $this->assertActiveProvider($adminId, $args['provider'] ?? null);
        $before = (int) SmsTemplate::where('admin_id', $adminId)->max('id');

        $this->web($admin, fn () => app(SmsTemplateController::class)->store($this->request($this->smsTemplateInput($args))));

        $template = SmsTemplate::where('admin_id', $adminId)->where('id', '>', $before)->latest('id')->firstOrFail();

        return $this->smsTemplatePayload($template);
    }

    public function updateSmsTemplate(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $template = $this->ownedSmsTemplate($adminId, $args);

        // The edit form only offers active providers, but leaves the saved one alone.
        if (array_key_exists('provider', $args) && $args['provider'] !== $template->provider) {
            $this->assertActiveProvider($adminId, $args['provider']);
        }

        $input = $this->smsTemplateInput($args + [
            'name'                 => $template->name,
            'provider'             => $template->provider,
            'message'              => $template->message,
            'provider_template_id' => $template->template_id,
        ]);

        $this->web($admin, fn () => app(SmsTemplateController::class)->update($this->request($input, 'PUT'), $template));

        return $this->smsTemplatePayload($template->fresh());
    }

    public function deleteSmsTemplate(User $admin, array $args): array
    {
        $template = $this->ownedSmsTemplate($this->adminIdOf($admin), $args);
        $steps    = StageChangeRuleStep::where('sms_template_id', $template->id)->count();

        $this->web($admin, fn () => app(SmsTemplateController::class)->destroy($template));

        return ['deleted_template_id' => $template->id, 'name' => $template->name, 'stage_change_steps_unlinked' => $steps];
    }

    private function smsTemplateInput(array $args): array
    {
        return [
            'name'        => $args['name'] ?? null,
            'provider'    => $args['provider'] ?? null,
            'template_id' => $args['provider_template_id'] ?? null,
            'message'     => $args['message'] ?? null,
        ];
    }

    private function smsTemplatePayload(SmsTemplate $template): array
    {
        return [
            'id'                   => $template->id,
            'name'                 => $template->name,
            'provider'             => $template->provider,
            'provider_template_id' => $template->template_id,
            'message'              => $template->message,
            'updated_at'           => $template->updated_at?->toDateTimeString(),
        ];
    }

    private function ownedSmsTemplate(int $adminId, array $args): SmsTemplate
    {
        $id = (int) ($args['template_id'] ?? 0);

        return SmsTemplate::where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("SMS template {$id} was not found for this tenant. Use list_templates (channel sms).");
    }

    private function assertActiveProvider(int $adminId, mixed $name): void
    {
        if (!is_string($name) || $name === '') {
            return; // the controller's own "Please select an SMS provider." applies
        }

        if (!SmsProvider::where('admin_id', $adminId)->where('name', $name)->where('is_active', true)->exists()) {
            throw new McpToolException("provider \"{$name}\" is not an active SMS provider on this tenant. Use list_sms_providers.");
        }
    }

    // =============================================================== SMS providers

    public function listSmsProviders(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $query   = SmsProvider::where('admin_id', $adminId)
            ->when(isset($args['is_active']), fn ($q) => $q->where('is_active', (bool) $args['is_active']))
            ->latest('id');

        $usage = SmsTemplate::where('admin_id', $adminId)->selectRaw('provider, COUNT(*) as c')->groupBy('provider')->pluck('c', 'provider');

        return $this->paginate($query, $args, 'providers', fn (SmsProvider $p) => $this->providerPayload($p) + [
            'templates_using' => (int) ($usage[$p->name] ?? 0),
        ]);
    }

    public function createSmsProvider(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $input   = $this->providerInput($args + ['is_active' => true]);

        $this->web($admin, fn () => app(SmsTemplateController::class)->providerStore($this->request($input)));

        return $this->providerPayload(SmsProvider::where('admin_id', $adminId)->where('name', $input['name'])->firstOrFail());
    }

    public function updateSmsProvider(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $provider = $this->ownedProvider($adminId, $args);
        $oldName  = $provider->name;

        // The edit form re-posts every saved value, the secret included.
        $input = $this->providerInput($args + [
            'name'       => $provider->name,
            'api_secret' => $provider->api_secret,
            'sender_id'  => $provider->sender_id,
            'is_active'  => $provider->is_active,
        ]);

        $this->web($admin, fn () => app(SmsTemplateController::class)->providerUpdate($this->request($input, 'PUT'), $provider));

        $provider->refresh();

        return $this->providerPayload($provider) + ($oldName !== $provider->name
            ? $this->templatesOnProvider($adminId, $oldName, "renamed to \"{$provider->name}\"")
            : []);
    }

    public function deleteSmsProvider(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $provider = $this->ownedProvider($adminId, $args);

        $this->web($admin, fn () => app(SmsTemplateController::class)->providerDestroy($provider));

        return ['deleted_provider_id' => $provider->id, 'name' => $provider->name]
            + $this->templatesOnProvider($adminId, $provider->name, 'deleted');
    }

    private function providerInput(array $args): array
    {
        $secret = $args['api_secret'] ?? null;

        return [
            'name'       => $args['name'] ?? null,
            'api_secret' => $secret === '' ? null : $secret,
            'sender_id'  => $args['sender_id'] ?? null,
            'is_active'  => (bool) ($args['is_active'] ?? false),
        ];
    }

    private function providerPayload(SmsProvider $provider): array
    {
        return [
            'id'         => $provider->id,
            'name'       => $provider->name,
            'sender_id'  => $provider->sender_id,
            'is_active'  => (bool) $provider->is_active,
            'api_secret' => $this->mask($provider->api_secret),
            'created_at' => $provider->created_at?->toDateTimeString(),
        ];
    }

    private function templatesOnProvider(int $adminId, string $name, string $what): array
    {
        $templates = SmsTemplate::where('admin_id', $adminId)->where('provider', $name)->get(['id', 'name']);
        if ($templates->isEmpty()) {
            return [];
        }

        return [
            'warning'            => "These SMS templates still name provider \"{$name}\", which was {$what}; they cannot send until moved to an active provider with update_sms_template.",
            'templates_affected' => $templates->values(),
        ];
    }

    private function ownedProvider(int $adminId, array $args): SmsProvider
    {
        $id = (int) ($args['provider_id'] ?? 0);

        return SmsProvider::where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("SMS provider {$id} was not found for this tenant. Use list_sms_providers.");
    }

    // ====================================================== WhatsApp API templates

    public function getWhatsappTemplate(User $admin, array $args): array
    {
        $template   = $this->ownedWhatsappTemplate($this->adminIdOf($admin), $args);
        $components = is_array($template->template_components) ? $template->template_components : [];
        $parser     = new WhatsappApiService('', '');

        $body = collect($components)->first(fn ($c) => strtolower($c['type'] ?? '') === 'body');

        return $this->whatsappTemplatePayload($template) + [
            'namespace'  => $template->namespace,
            'body_text'  => $body['text'] ?? null,
            'variables'  => $parser->parseTemplateVariables($components),
            'components' => $components,
            'ai_hint'    => $template->ai_hint,
            'synced'     => $components !== [],
        ];
    }

    /**
     * Runs the page's sync. Its JSON answer only says how many templates were
     * imported; what was pruned is worked out from the ids before and after.
     */
    public function syncWhatsappTemplates(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        if (!WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->exists()) {
            throw new McpToolException('No active WhatsApp account, so MSG91 cannot be reached. Add one with create_whatsapp_account or activate one with update_whatsapp_account.');
        }

        $before = WhatsappApiTemplate::where('admin_id', $adminId)->pluck('name', 'id');

        $data = $this->web($admin, fn () => app(WhatsappApiTemplateController::class)->syncFromMsg91(), json: true);

        $after = WhatsappApiTemplate::where('admin_id', $adminId)->orderBy('name')->get();

        return [
            'imported'  => (int) ($data['imported'] ?? 0),
            'removed'   => $before->except($after->modelKeys())->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'templates' => $after->map(fn ($t) => $this->whatsappTemplatePayload($t))->values(),
        ];
    }

    public function createWhatsappTemplate(User $admin, array $args): array
    {
        $data = $this->web($admin, fn () => app(WhatsappApiTemplateController::class)->store($this->request([
            'name'          => $args['name'] ?? null,
            'template_name' => $args['template_name'] ?? null,
        ], json: true)), json: true);

        $template = WhatsappApiTemplate::where('admin_id', $this->adminIdOf($admin))->findOrFail($data['template']['id'] ?? 0);

        return $this->whatsappTemplatePayload($template);
    }

    public function deleteWhatsappTemplate(User $admin, array $args): array
    {
        $template = $this->ownedWhatsappTemplate($this->adminIdOf($admin), $args);
        $steps    = StageChangeRuleStep::where('whatsapp_template_id', $template->id)->count();

        $this->web($admin, fn () => app(WhatsappApiTemplateController::class)->destroy($template));

        return ['deleted_template_id' => $template->id, 'name' => $template->name, 'stage_change_steps_unlinked' => $steps];
    }

    private function whatsappTemplatePayload(WhatsappApiTemplate $template): array
    {
        $components = is_array($template->template_components) ? $template->template_components : [];

        return [
            'id'            => $template->id,
            'name'          => $template->name,
            'template_name' => $template->template_name,
            // IMAGE / VIDEO / DOCUMENT: a send needs header_media_url.
            'header_format' => (new WhatsappApiService('', ''))->headerMediaFormat($components),
        ];
    }

    private function ownedWhatsappTemplate(int $adminId, array $args): WhatsappApiTemplate
    {
        $id = (int) ($args['template_id'] ?? 0);

        return WhatsappApiTemplate::where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("WhatsApp template {$id} was not found for this tenant. Use list_templates (channel whatsapp).");
    }

    // ===================================================== Email Marketing websites

    public function listWebsites(User $admin, array $args): array
    {
        $query = ConnectWebsite::with(['creator', 'templates'])
            ->where('admin_id', $this->adminIdOf($admin))
            ->latest('id');

        return $this->paginate($query, $args, 'websites', fn (ConnectWebsite $w) => $this->websitePayload($w));
    }

    public function createWebsite(User $admin, array $args): array
    {
        $url = (string) ($args['url'] ?? '');

        $this->web($admin, function () use ($url) {
            $request = $this->formRequest(ConnectWebsiteRequest::class, ['url' => $url]);

            return app(ConnectWebsiteController::class)->store($request);
        });

        $website = ConnectWebsite::with(['creator', 'templates'])
            ->where('admin_id', $this->adminIdOf($admin))->where('url', $url)->latest('id')->firstOrFail();

        return $this->websitePayload($website);
    }

    /**
     * The page replaces every template on save, so their ids change. The
     * database then deletes Submission Rules that sent an old one (cascade)
     * and unlinks stage-change steps; the caller is told and must confirm.
     */
    public function updateWebsite(User $admin, array $args): array
    {
        $website  = $this->ownedWebsite($this->adminIdOf($admin), $args);
        $url      = (string) ($args['url'] ?? '');
        $affected = $this->templateDependents($website);

        if (($affected['submission_rules']->isNotEmpty() || $affected['stage_change_steps'] > 0) && ($args['confirm'] ?? false) !== true) {
            throw new McpToolException(
                "Saving re-imports this website's templates with new ids, which deletes {$affected['submission_rules']->count()} Submission Rule(s) "
                . "({$affected['submission_rules']->pluck('name')->implode(', ')}) and unlinks {$affected['stage_change_steps']} stage-change step(s). "
                . 'Pass confirm: true to go ahead, or use sync_email_templates to refresh templates while keeping their ids.'
            );
        }

        $this->web($admin, function () use ($url, $website) {
            $request = $this->formRequest(ConnectWebsiteRequest::class, ['url' => $url], 'PUT', ['connect_website' => $website]);

            return app(ConnectWebsiteController::class)->update($request, $website);
        });

        return $this->websitePayload($website->fresh(['creator', 'templates'])) + [
            'submission_rules_deleted'    => $affected['submission_rules']->values(),
            'stage_change_steps_unlinked' => $affected['stage_change_steps'],
        ];
    }

    public function deleteWebsite(User $admin, array $args): array
    {
        $website = $this->ownedWebsite($this->adminIdOf($admin), $args);
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: the website, its templates and every Submission Rule sending them are deleted.');
        }

        $affected  = $this->templateDependents($website);
        $templates = $website->templates()->count();

        $this->web($admin, fn () => app(ConnectWebsiteController::class)->destroy($website));

        return [
            'deleted_website_id'          => $website->id,
            'url'                         => $website->url,
            'templates_deleted'           => $templates,
            'submission_rules_deleted'    => $affected['submission_rules']->values(),
            'stage_change_steps_unlinked' => $affected['stage_change_steps'],
        ];
    }

    public function syncEmailTemplates(User $admin): array
    {
        $data = $this->web($admin, fn () => app(FormulaController::class)->syncEmailTemplates(), json: true);

        return [
            'templates' => $data['templates'] ?? [],
            'failed'    => $data['failed'] ?? [],
        ];
    }

    private function websitePayload(ConnectWebsite $website): array
    {
        return [
            'id'         => $website->id,
            'url'        => $website->url,
            'created_by' => $website->creator?->name,
            'created_at' => $website->created_at?->toDateTimeString(),
            'templates'  => $website->templates->sortBy('name')->map(fn (EmailMarketingTemplate $t) => [
                'id'          => $t->id,
                'name'        => $t->name,
                'external_id' => $t->external_id,
            ])->values(),
        ];
    }

    private function templateDependents(ConnectWebsite $website): array
    {
        $templateIds = EmailMarketingTemplate::where('connect_website_id', $website->id)->pluck('id');

        return [
            'submission_rules'   => FormulaRule::whereIn('action_true_email_marketing_template_id', $templateIds)->get(['id', 'name']),
            'stage_change_steps' => StageChangeRuleStep::whereIn('email_template_id', $templateIds)->count(),
        ];
    }

    private function ownedWebsite(int $adminId, array $args): ConnectWebsite
    {
        $id = (int) ($args['website_id'] ?? 0);

        return ConnectWebsite::with(['creator', 'templates'])->where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("Connected website {$id} was not found for this tenant. Use list_connected_websites.");
    }

    // ======================================================== Website integrations

    public function listIntegrations(User $admin, array $args): array
    {
        $query = WebsiteIntegration::visibleTo($admin)
            ->with('pipeline')
            ->withCount([
                'events as events_mapped' => fn ($q) => $q->whereNotNull('stage_id'),
                'logs as failed_events'   => fn ($q) => $q->where('status', 'failed'),
            ])
            ->when(isset($args['is_active']), fn ($q) => $q->where('is_active', (bool) $args['is_active']))
            ->latest('id');

        return $this->paginate($query, $args, 'integrations', fn (WebsiteIntegration $i) => $this->integrationSummary($i) + [
            'events_mapped' => (int) $i->events_mapped,
            'failed_events' => (int) $i->failed_events,
        ]);
    }

    /**
     * What the integration page shows. Its controller action only renders a
     * view, so the same queries are made here, including the catalogue sync
     * the page does on every visit.
     */
    public function getIntegration(User $admin, array $args): array
    {
        $integration = $this->ownedIntegration($this->adminIdOf($admin), $args);
        $integration->syncEventsWithCatalogue();

        $limit  = max(1, min(100, (int) ($args['logs_limit'] ?? 20)));
        $status = $args['logs_status'] ?? null;

        $logs = WebsiteEventLog::with('contact')
            ->where('website_integration_id', $integration->id)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')->limit($limit)->get();

        $out = $this->integrationDetail($integration) + [
            'health' => [
                'pending_over_2_minutes' => WebsiteEventLog::where('website_integration_id', $integration->id)
                    ->whereIn('status', ['queued', 'processing'])->where('created_at', '<=', now()->subMinutes(2))->count(),
                'failed' => WebsiteEventLog::where('website_integration_id', $integration->id)->where('status', 'failed')->count(),
            ],
            'logs' => $logs->map(fn (WebsiteEventLog $log) => [
                'id'          => $log->id,
                'at'          => $log->created_at?->toDateTimeString(),
                'event'       => $log->event,
                'status'      => $log->status,
                'contact'     => $log->contact ? ['id' => $log->contact->id, 'name' => $log->contact->name] : null,
                'customer_id' => $log->customer_id,
                'lead_id'     => $log->lead_id,
                'outcome'     => $log->outcome,
            ])->values(),
        ];

        if (($args['include_brief'] ?? false) === true) {
            $out['developer_brief'] = str_replace(
                $integration->webhook_secret,
                '<X-Webhook-Secret: shown once by create_website_integration>',
                $integration->load('events')->aiBrief()
            );
        }

        return $out;
    }

    /**
     * Runs the page's store action. The new id is read from the redirect to
     * its page, and the secret it generated is returned this once.
     */
    public function createIntegration(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $input   = $this->integrationInput($adminId, $args + ['is_active' => true]);

        $response = $this->web($admin, fn () => app(WebsiteIntegrationController::class)->store($this->request($input)));

        $id          = (int) basename((string) parse_url($response->getTargetUrl(), PHP_URL_PATH));
        $integration = WebsiteIntegration::where('admin_id', $adminId)->findOrFail($id);

        return $this->integrationDetail($integration) + [
            'webhook_secret' => $integration->webhook_secret,
            'secret_notice'  => 'The website sends this secret in the X-Webhook-Secret header. It is shown only now; other tools return it masked.',
        ];
    }

    public function updateIntegration(User $admin, array $args): array
    {
        $adminId     = $this->adminIdOf($admin);
        $integration = $this->ownedIntegration($adminId, $args);
        $previous    = (int) $integration->pipeline_id;

        $input = $this->integrationInput($adminId, $args + [
            'name'                => $integration->name,
            'pipeline_id'         => $integration->pipeline_id,
            'source_id'           => $integration->source_id,
            'default_assignee_id' => $integration->default_assignee_id,
            'is_active'           => $integration->is_active,
        ]);

        $this->web($admin, fn () => app(WebsiteIntegrationController::class)->update($this->request($input, 'PUT'), $integration->id));

        $integration->refresh();

        return $this->integrationDetail($integration) + [
            'events_rematched' => $previous !== (int) $integration->pipeline_id,
        ];
    }

    public function deleteIntegration(User $admin, array $args): array
    {
        $integration = $this->ownedIntegration($this->adminIdOf($admin), $args);

        $this->web($admin, fn () => app(WebsiteIntegrationController::class)->destroy($integration->id));

        return ['deleted_integration_id' => $integration->id, 'name' => $integration->name];
    }

    /**
     * The page posts the whole table at once and unmaps anything it does not
     * recognise. Here the events not mentioned keep their stage, and a stage
     * outside the pipeline is an error rather than a silent unmapping.
     */
    public function saveMapping(User $admin, array $args): array
    {
        $integration = $this->ownedIntegration($this->adminIdOf($admin), $args);
        $mapping     = $args['mapping'] ?? null;
        if (!is_array($mapping) || $mapping === []) {
            throw new McpToolException('mapping must be an object of event name => stage id (or null), e.g. {"order.placed": 12}.');
        }

        $integration->syncEventsWithCatalogue();
        $events = $integration->events()->get()->keyBy('event');
        $stages = PiplelineStages::where('pipeline_id', $integration->pipeline_id)->pluck('id')->all();

        $posted = $events->mapWithKeys(fn (WebsiteEvent $e) => [$e->id => $e->stage_id])->all();
        foreach ($mapping as $event => $stageId) {
            $row = $events->get($event)
                ?? throw new McpToolException("Unknown event \"{$event}\". Events: " . $events->keys()->implode(', ') . '.');

            if ($stageId !== null && !in_array((int) $stageId, $stages, true)) {
                throw new McpToolException("stage_id {$stageId} is not a stage of this integration's pipeline ({$integration->pipeline_id}). Use get_website_integration for its stages.");
            }
            $posted[$row->id] = $stageId === null ? null : (int) $stageId;
        }

        $this->web($admin, fn () => app(WebsiteIntegrationController::class)->saveMapping($this->request(['stages' => $posted]), $integration->id));

        return $this->integrationDetail($integration->fresh());
    }

    public function rotateIntegrationSecret(User $admin, array $args): array
    {
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('Pass confirm: true. The old secret stops working at once.');
        }
        $integration = $this->ownedIntegration($this->adminIdOf($admin), $args);
        if (!$this->actingAs($admin, fn () => auth()->user()->can('website_integration.edit'))) {
            throw new McpToolException('The tenant admin account does not have permission for this action.');
        }

        $changes = ['webhook_secret' => WebsiteIntegration::generateSecret()];
        if (($args['regenerate_url'] ?? false) === true) {
            $changes['webhook_token'] = WebsiteIntegration::generateToken();
        }
        $integration->forceFill($changes)->save();

        return $this->integrationDetail($integration->fresh()) + [
            'webhook_secret' => $integration->webhook_secret,
            'url_changed'    => isset($changes['webhook_token']),
            'secret_notice'  => 'The website must send this new secret in the X-Webhook-Secret header'
                . (isset($changes['webhook_token']) ? ' and post to the new webhook_url' : '') . ' from now on.',
        ];
    }

    public function clearLogs(User $admin, array $args): array
    {
        $integration = $this->ownedIntegration($this->adminIdOf($admin), $args);
        $count       = WebsiteEventLog::where('website_integration_id', $integration->id)->count();

        $this->web($admin, fn () => app(WebsiteIntegrationController::class)->clearLogs($integration->id));

        return ['integration_id' => $integration->id, 'logs_cleared' => $count];
    }

    /** Checks the ids the controller would otherwise reject with a bare 403 or silently drop. */
    private function integrationInput(int $adminId, array $args): array
    {
        $pipelineId = $args['pipeline_id'] ?? null;
        if ($pipelineId !== null) {
            $this->ownedPipeline($adminId, $pipelineId);
        }

        $sourceId = $args['source_id'] ?? null;
        if ($sourceId !== null && !Source::where('admin_id', $adminId)->whereKey((int) $sourceId)->exists()) {
            throw new McpToolException("source_id {$sourceId} was not found for this tenant.");
        }

        $assignee = $args['default_assignee_id'] ?? null;
        if ($assignee !== null) {
            $this->assertTenantUser($adminId, $assignee, 'default_assignee_id');
        }

        return [
            'name'                => $args['name'] ?? null,
            'pipeline_id'         => $pipelineId === null ? null : (int) $pipelineId,
            'source_id'           => $sourceId === null ? null : (int) $sourceId,
            'default_assignee_id' => $assignee === null ? null : (int) $assignee,
            'is_active'           => (bool) ($args['is_active'] ?? false),
        ];
    }

    private function integrationSummary(WebsiteIntegration $integration): array
    {
        return [
            'id'            => $integration->id,
            'name'          => $integration->name,
            'is_active'     => (bool) $integration->is_active,
            'pipeline'      => $integration->pipeline ? ['id' => $integration->pipeline->id, 'name' => $integration->pipeline->name] : null,
            'webhook_url'   => $integration->webhookUrl(),
            'last_event_at' => $integration->last_event_at?->toDateTimeString(),
        ];
    }

    private function integrationDetail(WebsiteIntegration $integration): array
    {
        $integration->load(['events.stage', 'pipeline', 'source', 'defaultAssignee']);

        return $this->integrationSummary($integration) + [
            'ping_url'              => $integration->pingUrl(),
            'webhook_secret_masked' => $this->mask($integration->webhook_secret),
            'source'                => $integration->source ? ['id' => $integration->source->id, 'name' => $integration->source->name] : null,
            'default_assignee'      => $integration->defaultAssignee ? ['id' => $integration->defaultAssignee->id, 'name' => $integration->defaultAssignee->name] : null,
            'events'                => $integration->events->map(fn (WebsiteEvent $e) => [
                'event'            => $e->event,
                'label'            => WebsiteEventCatalogue::label($e->event),
                'when_to_fire'     => $e->whenToFire(),
                'can_move_back'    => $e->isSetback(),
                'stage_id'         => $e->stage_id,
                'stage_name'       => $e->stage?->name,
                'received_count'   => (int) $e->received_count,
                'last_received_at' => $e->last_received_at?->toDateTimeString(),
            ])->values(),
            'stages'                => PiplelineStages::where('pipeline_id', $integration->pipeline_id)->orderBy('position')
                ->get(['id', 'name', 'position'])->values(),
        ];
    }

    private function ownedIntegration(int $adminId, array $args): WebsiteIntegration
    {
        $id = (int) ($args['integration_id'] ?? 0);

        return WebsiteIntegration::where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("Website integration {$id} was not found for this tenant. Use list_website_integrations.");
    }

    // ============================================================ WhatsApp accounts

    public function listAccounts(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        // The account every send resolves to (BulkActionController::resolveWhatsappCreds).
        $sending = WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->first()?->id;

        $query = WhatsAppAccount::with('creator')->where('admin_id', $adminId)->orderBy('id');

        return $this->paginate($query, $args, 'accounts', fn (WhatsAppAccount $a) => $this->accountPayload($a) + [
            'used_for_sending' => $a->id === $sending,
        ]);
    }

    public function createAccount(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $this->assertNumberFree($adminId, $args['integrated_number'] ?? null, null);
        $before = (int) WhatsAppAccount::where('admin_id', $adminId)->max('id');

        $this->web($admin, fn () => app(WhatsAppAccountController::class)->store($this->request($this->accountInput($args + ['is_active' => true]))));

        return $this->accountPayload(WhatsAppAccount::with('creator')->where('admin_id', $adminId)->where('id', '>', $before)->latest('id')->firstOrFail());
    }

    public function updateAccount(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $account = $this->ownedAccount($adminId, $args);
        if (array_key_exists('integrated_number', $args)) {
            $this->assertNumberFree($adminId, $args['integrated_number'], $account->id);
        }

        $input = $this->accountInput($args + [
            'name'              => $account->name,
            'auth_key'          => $account->auth_key,
            'integrated_number' => $account->integrated_number,
            'is_active'         => $account->is_active,
        ]);

        $this->web($admin, fn () => app(WhatsAppAccountController::class)->update($this->request($input, 'PUT'), $account));

        return $this->accountPayload($account->fresh('creator'));
    }

    public function deleteAccount(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $account = $this->ownedAccount($adminId, $args);

        $this->web($admin, fn () => app(WhatsAppAccountController::class)->destroy($account));

        return [
            'deleted_account_id'   => $account->id,
            'name'                 => $account->name,
            'active_accounts_left' => WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->count(),
        ];
    }

    private function accountInput(array $args): array
    {
        return [
            'name'              => $args['name'] ?? null,
            'auth_key'          => $args['auth_key'] ?? null,
            'integrated_number' => $args['integrated_number'] ?? null,
            'is_active'         => (bool) ($args['is_active'] ?? false),
        ];
    }

    private function accountPayload(WhatsAppAccount $account): array
    {
        return [
            'id'                => $account->id,
            'name'              => $account->name,
            'integrated_number' => $account->integrated_number,
            'auth_key'          => $this->mask($account->auth_key),
            'is_active'         => (bool) $account->is_active,
            'created_by'        => $account->creator?->name,
            'created_at'        => $account->created_at?->toDateTimeString(),
        ];
    }

    /**
     * A WhatsApp number belongs to one account only: the reply webhook finds
     * the tenant from the number's last ten digits, so a second registration
     * would route one tenant's customer replies to another. The website does
     * not check this; the MCP does.
     */
    private function assertNumberFree(int $adminId, mixed $number, ?int $ignoreId): void
    {
        $digits = preg_replace('/\D/', '', (string) $number);
        if ($digits === '') {
            return; // the controller's own required-field error applies
        }

        $key   = substr($digits, -10);
        $taken = WhatsAppAccount::query()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'admin_id', 'integrated_number'])
            ->first(fn ($a) => substr(preg_replace('/\D/', '', (string) $a->integrated_number), -10) === $key);

        if ($taken) {
            throw new McpToolException((int) $taken->admin_id === $adminId
                ? "integrated_number {$number} is already used by WhatsApp account {$taken->id} on this tenant. Update that account instead."
                : "integrated_number {$number} is already registered to another WhatsApp account. Each number may belong to one account only, because inbound replies are routed to a tenant by it.");
        }
    }

    private function ownedAccount(int $adminId, array $args): WhatsAppAccount
    {
        $id = (int) ($args['account_id'] ?? 0);

        return WhatsAppAccount::with('creator')->where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("WhatsApp account {$id} was not found for this tenant. Use list_whatsapp_accounts.");
    }

    // ===================================================================== helpers

    /**
     * Run a web controller action as the admin. Validation errors propagate
     * as they are; an abort becomes a tool error; a JSON answer is decoded
     * and its failure message raised; a redirect is checked for an error flash.
     */
    private function web(User $admin, Closure $action, bool $json = false): mixed
    {
        $session = app('session.store');
        $session->forget(['success', 'error']);

        try {
            $response = $this->actingAs($admin, $action);
        } catch (HttpException $e) {
            throw new McpToolException($e->getStatusCode() === 403
                ? 'The tenant admin account does not have permission for this action.'
                : ($e->getMessage() ?: 'The request failed.'));
        }

        if ($response instanceof RedirectResponse && $session->has('error')) {
            throw new McpToolException((string) $session->get('error'));
        }

        if ($response instanceof JsonResponse) {
            $data = json_decode($response->getContent(), true) ?: [];
            if ($response->getStatusCode() >= 400 || (isset($data['success']) && !$data['success'])) {
                throw new McpToolException($data['message'] ?? 'The request failed.');
            }

            return $json ? $data : $response;
        }

        return $response;
    }

    private function request(array $data, string $method = 'POST', bool $json = false): Request
    {
        return Request::create('/internal/mcp-messaging', $method, $data, [], [], $json ? ['HTTP_ACCEPT' => 'application/json'] : []);
    }

    /**
     * Build and validate a FormRequest the way the router would, including
     * the route parameters its rules read (e.g. the record a unique rule ignores).
     */
    private function formRequest(string $class, array $data, string $method = 'POST', array $routeParams = []): Request
    {
        $request = $class::create('/internal/mcp-messaging', $method, $data);
        $request->setContainer(app())->setRedirector(app('redirect'));

        $route = new Route($method, 'internal/mcp-messaging', fn () => null);
        $route->bind($request);
        foreach ($routeParams as $name => $value) {
            $route->setParameter($name, $value);
        }
        $request->setRouteResolver(fn () => $route);

        $request->validateResolved();

        return $request;
    }

    private function paginate(Builder $query, array $args, string $key, Closure $map): array
    {
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $page  = max(1, (int) ($args['page'] ?? 1));
        $total = (clone $query)->count();

        return [
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            $key    => $query->forPage($page, $limit)->get()->map($map)->values(),
        ];
    }

    /** Credentials are only ever shown by their last four characters. */
    private function mask(?string $secret): ?string
    {
        if ($secret === null || $secret === '') {
            return null;
        }

        return strlen($secret) <= 8 ? '********' : '****' . substr($secret, -4);
    }
}
