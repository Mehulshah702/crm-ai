<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\DataSourceController;
use App\Models\Contact;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Lead;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sidebar: Data Source. Each tenant has one data-source pipeline whose stages
 * hold raw contacts (from webhooks, Google Sheets, imports) that are not
 * leads yet: the board, moving a contact between stages (which runs the
 * stage's Stage Change Rules), converting contacts into sales leads (which
 * runs the target stage's automation), the pipeline's stage list, and each
 * stage's inbound connection.
 *
 * Every write runs DataSourceController's action as the admin; the ids it
 * would take on trust (target stages, pipelines, sources) are checked against
 * the tenant first. Importing into a stage is import_contacts with
 * datasource_stage_id; bulk delete is bulk_delete_contacts.
 */
class DataSourceTools implements ToolModule
{
    use ActsAsAdmin;

    /** The fields a stage connection can map, as the connection dialogs list them. */
    private const CONNECTION_FIELDS = ['name', 'email', 'phone', 'pan_no', 'adhaar_no', 'address', 'taluka', 'district', 'zip_code', 'destination'];

    public function __construct(private ContactAdminTools $contacts)
    {
    }

    public function tools(): array
    {
        $id  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $obj = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props ?: (object) [], 'additionalProperties' => false]
            + ($required ? ['required' => $required] : []);

        $target = [
            'pipeline_id' => $id('Sales pipeline for the new lead(s). From list_pipelines (sales_pipelines).'),
            'stage_id'    => $id('Stage of that pipeline.'),
        ];

        return [
            'list_datasource_contacts' => [
                'description' => 'The Data Source board (sidebar: Data Source): the pipeline\'s stages with how many contacts each holds and its connection type, and the contacts not yet converted to leads, newest first, with the board\'s "Refine Audience" filters. Defaults to the tenant\'s data-source pipeline (made with its default stages on first use, as the sidebar does). Also the MCP equivalent of the board\'s Export.',
                'schema'      => $obj([
                    'ds_pipeline_id' => $id('From list_pipelines (data_sources). Default: the tenant\'s data-source pipeline.'),
                    'stage_id'       => $id('Only this stage.'),
                ] + $this->contacts->filterSchema() + [
                    'limit' => $id('Page size, default 25, max 100.'),
                    'page'  => $id('1-based page number.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listContacts($admin, $args),
            ],
            'move_datasource_contact' => [
                'description' => 'Move a data-source contact to another stage of the board (the drag and drop). Runs that stage\'s active Data Source Stage Change Rules, which can send WhatsApp/SMS/email or delete the contact. Moving to the stage it is already in does nothing.',
                'schema'      => $obj([
                    'contact_id' => $id('From list_datasource_contacts.'),
                    'stage_id'   => $id('Target data-source stage (list_datasource_contacts).'),
                ], ['contact_id', 'stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->move($admin, $args),
            ],
            'convert_datasource_contact' => [
                'description' => 'Convert one data-source contact into a sales lead (the card\'s "Convert to Lead"). The lead is assigned to the pipeline\'s first responsible user and runs the stage\'s automation (follow-ups, rules) like a new lead on the website; the contact then leaves the board.',
                'schema'      => $obj([
                    'contact_id' => $id('From list_datasource_contacts.'),
                    'title'      => $str('Lead title. Default "Lead: <contact name>".'),
                ] + $target, ['contact_id', 'pipeline_id', 'stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->convert($admin, $args),
            ],
            'convert_datasource_contacts' => [
                'description' => 'Bulk "Convert to Lead": turn many data-source contacts into sales leads titled "Lead: <name>" in one stage, each running the stage\'s automation. Contacts that already have a lead are skipped. More than ' . ContactAdminTools::CONFIRM_OVER . ' contacts needs confirm: true.',
                'schema'      => $obj([
                    'contact_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Up to 500 ids, from list_datasource_contacts.'],
                    'confirm'     => ['type' => 'boolean', 'description' => 'Required for more than ' . ContactAdminTools::CONFIRM_OVER . ' contacts.'],
                ] + $target, ['contact_ids', 'pipeline_id', 'stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->bulkConvert($admin, $args),
            ],
            'update_datasource_pipeline' => [
                'description' => 'Rename the data-source pipeline and/or edit its stages ("Manage pipeline"). stages is the complete new list in board order: keep a stage by sending its id (renaming it if the name changed), add one by sending only a name. A stage left out is deleted and its contacts drop off the board, so that needs confirm: true when it holds contacts.',
                'schema'      => $obj([
                    'ds_pipeline_id' => $id('From list_pipelines (data_sources).'),
                    'name'           => $str('New pipeline name.'),
                    'stages'         => [
                        'type'  => 'array',
                        'items' => $obj(['id' => $id('Existing stage id; omit for a new stage.'), 'name' => ['type' => 'string']], ['name']),
                    ],
                    'confirm'        => ['type' => 'boolean', 'description' => 'Required to delete stages that still hold contacts.'],
                ], ['ds_pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->updatePipeline($admin, $args),
            ],
            'get_datasource_stage_connection' => [
                'description' => 'How contacts flow into a data-source stage (the stage\'s Connect menu): a Google Sheet read with a service account, or a webhook, with the column mapping and the source stamped on new contacts. The service-account key is never returned; webhook_url is, since it is what the sending form must post to.',
                'schema'      => $obj(['stage_id' => $id('From list_datasource_contacts.')], ['stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->connection($admin, $args),
            ],
            'set_datasource_stage_connection' => [
                'description' => 'Connect a data-source stage to a Google Sheet or a webhook. Send only what changes: the stored spreadsheet, service-account key, mapping and source are kept when left out. A webhook keeps its URL unless regenerate_webhook_url is true (a new one is made the first time). New rows/posts become contacts in this stage and run its Stage Change Rules.',
                'schema'      => $obj([
                    'stage_id'                    => $id('From list_datasource_contacts.'),
                    'connection_type'             => ['type' => 'string', 'enum' => ['google_sheet', 'webhook']],
                    'source_id'                   => ['type' => ['integer', 'null'], 'description' => 'Source stamped on new contacts (list_lookups, kind source); null clears it.'],
                    'google_spreadsheet_id'       => $str('google_sheet: the id in the sheet\'s URL.'),
                    'google_sheet_name'           => $str('google_sheet: the tab title.'),
                    'google_service_account_json' => $str('google_sheet: the service account\'s JSON key. Share the sheet with its client_email.'),
                    'column_mapping'              => [
                        'type'                 => 'object',
                        'additionalProperties' => ['type' => 'string'],
                        'description'          => 'Contact field → sheet column header (google_sheet) or payload key (webhook). Fields: ' . implode(', ', self::CONNECTION_FIELDS) . '. Replaces the stored mapping; unmapped name/email/phone fall back to full_name/email/phone.',
                    ],
                    'meta_detail_key'             => ['type' => ['string', 'null'], 'description' => 'webhook: payload key whose JSON object is kept on the contact as extra details; null turns it off.'],
                    'regenerate_webhook_url'      => ['type' => 'boolean', 'description' => 'webhook: issue a new URL; the old one stops working.'],
                    'target_pipeline_id'          => ['type' => ['integer', 'null'], 'description' => 'Optional: a sales pipeline (list_pipelines). Every contact this connection brings in becomes a lead in target_stage_id of this pipeline (skipped when its mobile/email is already a lead). null disconnects; left out keeps the stored one.'],
                    'target_stage_id'             => ['type' => ['integer', 'null'], 'description' => 'The stage of target_pipeline_id new leads are placed in. Required with target_pipeline_id.'],
                ], ['stage_id', 'connection_type']),
                'handler'     => fn (User $admin, array $args) => $this->setConnection($admin, $args),
            ],
        ];
    }

    public function listContacts(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = !empty($args['ds_pipeline_id'])
            ? $this->contacts->ownedDsPipeline($adminId, $args['ds_pipeline_id'])
            : $this->defaultPipeline($admin);
        $stages   = $pipeline->stages()->get();

        $stageIds = $stages->pluck('id')->all();
        if (!empty($args['stage_id'])) {
            if (!in_array((int) $args['stage_id'], $stageIds, true)) {
                throw new McpToolException("stage_id {$args['stage_id']} is not a stage of data-source pipeline {$pipeline->id}.");
            }
            $stageIds = [(int) $args['stage_id']];
        }

        // The board: this pipeline's contacts that are not leads yet.
        $board  = fn () => Contact::where('admin_id', $adminId)->whereDoesntHave('leads');
        $counts = $board()->whereIn('datasource_stage_id', $stages->pluck('id'))
            ->selectRaw('datasource_stage_id, COUNT(*) as total')->groupBy('datasource_stage_id')->pluck('total', 'datasource_stage_id');

        $query = $board()->with(['phones', 'emails', 'contactType', 'source', 'creator', 'datasourceStage'])
            ->whereIn('datasource_stage_id', $stageIds);
        $this->contacts->applyFilters($query, $adminId, $args);

        [$contacts, $meta] = $this->contacts->page($query->latest()->orderByDesc('id'), $args);

        return [
            'pipeline' => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'stages'   => $stages->map(fn (DataSourceStage $s) => [
                'id'              => $s->id,
                'name'            => $s->name,
                'position'        => $s->position,
                'contacts'        => (int) ($counts[$s->id] ?? 0),
                'connection_type' => $s->connection_type,
            ])->values(),
        ] + $meta + [
            'contacts' => $contacts->map(fn (Contact $c) => [
                'stage' => $c->datasourceStage?->name,
            ] + array_diff_key($this->contacts->summary($c), array_flip(['tags', 'leads'])))->values(),
        ];
    }

    public function move(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $contact = $this->contacts->ownedContact($adminId, $args['contact_id'] ?? 0);
        $stage   = $this->contacts->ownedDsStage($adminId, $args['stage_id'] ?? 0);
        $this->assertOnBoard($contact);

        $from = $contact->datasourceStage;
        $base = ['contact_id' => $contact->id, 'from_stage' => $from ? ['id' => $from->id, 'name' => $from->name] : null, 'to_stage' => ['id' => $stage->id, 'name' => $stage->name]];

        // Re-dropping a card in its own column re-runs the stage's rules on the
        // web; here it is a no-op so nothing is sent twice.
        if ((int) $contact->datasource_stage_id === $stage->id) {
            return $base + ['moved' => false, 'message' => 'The contact is already in that stage; nothing ran.'];
        }

        $request = Request::create("/datasource/contacts/{$contact->id}/move", 'PATCH', ['stage_id' => $stage->id]);
        $this->contacts->runJson($admin, fn () => app(DataSourceController::class)->moveContact($request, $contact), 'Could not move the contact.');

        return $base + [
            'moved'           => true,
            // A rule's "delete contact" action may have removed it.
            'deleted_by_rule' => Contact::onlyTrashed()->whereKey($contact->id)->exists(),
        ];
    }

    public function convert(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $contact = $this->contacts->ownedContact($adminId, $args['contact_id'] ?? 0);
        $this->assertOnBoard($contact);
        [$pipeline, $stage] = $this->salesTarget($adminId, $args);

        $title   = trim((string) ($args['title'] ?? '')) ?: 'Lead: ' . $contact->name;
        $request = Request::create("/datasource/contacts/{$contact->id}/convert", 'POST', [
            'title'       => $title,
            'pipeline_id' => $pipeline->id,
            'stage_id'    => $stage->id,
        ]);
        $this->contacts->runJson($admin, fn () => app(DataSourceController::class)->convertToLead($request, $contact), 'Could not convert the contact.');

        // Read back after the stage's automation ran, which may have moved it on.
        $lead = Lead::with(['pipeline', 'stage'])->where('contact_id', $contact->id)->latest('id')->first();

        return [
            'lead_id'     => $lead?->id,
            'contact_id'  => $contact->id,
            'title'       => $lead?->title,
            'pipeline_id' => $lead?->pipeline_id,
            'pipeline'    => $lead?->pipeline?->name,
            'stage_id'    => $lead?->stage_id,
            'stage'       => $lead?->stage?->name,
            'assigned_to' => $lead?->assigned_to,
        ];
    }

    public function bulkConvert(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $ids     = $this->contacts->ownedContactIds($adminId, $args['contact_ids'] ?? null, 500);
        [$pipeline, $stage] = $this->salesTarget($adminId, $args);
        $this->contacts->assertConfirmed($args, count($ids), 'convert');

        $already = Lead::whereIn('contact_id', $ids)->pluck('contact_id')->unique()->values()->all();

        $request = Request::create('/datasource/contacts/bulk-convert', 'POST', [
            'contact_ids' => $ids,
            'pipeline_id' => $pipeline->id,
            'stage_id'    => $stage->id,
        ]);
        $this->contacts->runJson($admin, fn () => app(DataSourceController::class)->bulkConvertToLead($request), 'Could not convert the contacts.');

        // These contacts had no lead before, so every lead they have now is new
        // (wherever the stage's automation has since moved it).
        $leads = Lead::whereIn('contact_id', array_diff($ids, $already))->orderBy('id')->get(['id', 'contact_id']);

        return [
            'converted'             => $leads->count(),
            'leads'                 => $leads->map(fn ($l) => ['lead_id' => $l->id, 'contact_id' => $l->contact_id])->values(),
            'skipped_already_leads' => $already,
            'pipeline'              => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'stage'                 => ['id' => $stage->id, 'name' => $stage->name],
        ];
    }

    /**
     * Runs DataSourceController::updatePipeline, which takes any stage id it is
     * sent; here each id must already be one of this pipeline's stages.
     */
    public function updatePipeline(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = $this->contacts->ownedDsPipeline($adminId, $args['ds_pipeline_id'] ?? 0);
        if (!array_key_exists('name', $args) && !array_key_exists('stages', $args)) {
            throw new McpToolException('Nothing to update — pass name and/or stages.');
        }

        $current = $pipeline->stages()->get();
        $stages  = array_key_exists('stages', $args)
            ? $this->validStages($args['stages'], $current->pluck('id')->all())
            : $current->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->all();

        $removed = $current->whereNotIn('id', array_filter(array_column($stages, 'id')));
        $held    = Contact::whereIn('datasource_stage_id', $removed->pluck('id'))->whereDoesntHave('leads')
            ->selectRaw('datasource_stage_id, COUNT(*) as total')->groupBy('datasource_stage_id')->pluck('total', 'datasource_stage_id');
        if ($held->sum() > 0 && ($args['confirm'] ?? false) !== true) {
            $names = $removed->filter(fn ($s) => isset($held[$s->id]))->map(fn ($s) => "{$s->name} ({$held[$s->id]})")->implode(', ');
            throw new McpToolException("Deleting stage(s) {$names} takes those contacts off the Data Source board. Move them first with move_datasource_contact, or pass confirm: true.");
        }

        $request = Request::create("/datasource/pipelines/{$pipeline->id}/update", 'POST', [
            'name'   => array_key_exists('name', $args) ? $args['name'] : $pipeline->name,
            'stages' => $stages,
        ]);
        $this->contacts->runJson($admin, fn () => app(DataSourceController::class)->updatePipeline($request, $pipeline), 'Could not save the pipeline.');

        $pipeline->refresh();

        return [
            'id'             => $pipeline->id,
            'name'           => $pipeline->name,
            'stages'         => $pipeline->stages()->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'position' => $s->position])->values(),
            'removed_stages' => $removed->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'contacts_cleared' => (int) ($held[$s->id] ?? 0)])->values(),
        ];
    }

    public function connection(User $admin, array $args): array
    {
        $stage = $this->contacts->ownedDsStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);

        return $this->connectionRow($stage);
    }

    /**
     * Runs DataSourceController::updateConnection with what the stage's
     * connection dialog would post: the stored values for anything left out,
     * and the webhook URL/secret the dialog generates in the browser.
     */
    public function setConnection(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $stage   = $this->contacts->ownedDsStage($adminId, $args['stage_id'] ?? 0);
        $type    = $args['connection_type'] ?? null;
        if (!in_array($type, ['google_sheet', 'webhook'], true)) {
            throw new McpToolException('connection_type must be google_sheet or webhook.');
        }

        $sourceId = array_key_exists('source_id', $args) ? $args['source_id'] : $stage->source_id;
        if ($sourceId !== null && !Source::where('admin_id', $adminId)->whereKey((int) $sourceId)->exists()) {
            throw new McpToolException("source_id {$sourceId} was not found for this tenant. Use list_lookups (kind source).");
        }

        $payload = ['connection_type' => $type, 'source_id' => $sourceId];

        if ($type === 'google_sheet') {
            $json = $args['google_service_account_json'] ?? $stage->google_service_account_json;
            if ($json !== null && !is_array(json_decode((string) $json, true))) {
                throw new McpToolException('google_service_account_json must be the service account\'s JSON key file contents.');
            }
            $payload += [
                'google_spreadsheet_id'       => $args['google_spreadsheet_id'] ?? $stage->google_spreadsheet_id,
                'google_sheet_name'           => $args['google_sheet_name'] ?? $stage->google_sheet_name,
                'google_service_account_json' => $json,
            ];
        } else {
            $fresh   = !empty($args['regenerate_webhook_url']) || !$stage->webhook_secret || !$stage->webhook_url;
            $secret  = $fresh ? Str::random(24) : $stage->webhook_secret;
            $metaKey =array_key_exists('meta_detail_key', $args) ? $args['meta_detail_key'] : $stage->meta_detail_key;

            $payload += [
                'webhook_url'    => $fresh ? url('api/v1/webhooks/receive') . '/' . $secret : $stage->webhook_url,
                'webhook_secret' => $secret,
            ] + ($metaKey !== null && trim((string) $metaKey) !== '' ? ['meta_detail_enabled' => '1', 'meta_detail_key' => trim((string) $metaKey)] : []);
        }

        if (array_key_exists('column_mapping', $args)) {
            $payload['column_mapping'] = $this->validMapping($args['column_mapping']);
        }

        // Connected pipeline stage: kept unless sent.
        $targetPipelineId = array_key_exists('target_pipeline_id', $args) ? $args['target_pipeline_id'] : $stage->target_pipeline_id;
        $targetStageId = array_key_exists('target_stage_id', $args) ? $args['target_stage_id']
            : (array_key_exists('target_pipeline_id', $args) ? null : $stage->target_stage_id);
        if ($targetPipelineId !== null) {
            if ($targetStageId === null) {
                throw new McpToolException('target_stage_id is required with target_pipeline_id.');
            }
            $payload['target_pipeline_id'] = (int) $targetPipelineId;
            $payload['target_stage_id'] = (int) $targetStageId;
        }

        $request = Request::create("/datasource/stages/{$stage->id}/connection", 'POST', $payload);
        $this->contacts->runJson($admin, fn () => app(DataSourceController::class)->updateConnection($request, $stage), 'Could not save the connection.');

        return $this->connectionRow($stage->fresh());
    }

    private function connectionRow(DataSourceStage $stage): array
    {
        $stage->loadMissing('source', 'targetPipeline', 'targetStage');
        $key = $stage->google_service_account_json ? json_decode($stage->google_service_account_json, true) : null;

        return [
            'stage_id'        => $stage->id,
            'stage'           => $stage->name,
            'connection_type' => $stage->connection_type,
            'source'          => $stage->source ? ['id' => $stage->source->id, 'name' => $stage->source->name] : null,
            'target'          => $stage->target_pipeline_id && $stage->targetPipeline && $stage->targetStage ? [
                'pipeline_id' => $stage->target_pipeline_id,
                'pipeline'    => $stage->targetPipeline->name,
                'stage_id'    => $stage->target_stage_id,
                'stage'       => $stage->targetStage->name,
            ] : null,
            'google_sheet'    => $stage->connection_type === 'google_sheet' ? [
                'spreadsheet_id'          => $stage->google_spreadsheet_id,
                'sheet_name'              => $stage->google_sheet_name,
                // The address the sheet must be shared with; the key itself stays private.
                'service_account_email'   => is_array($key) ? ($key['client_email'] ?? null) : null,
                'has_service_account_key' => (bool) $stage->google_service_account_json,
                'column_mapping'          => (object) ($stage->google_column_mapping ?? []),
                'last_processed_row'      => $stage->last_processed_row,
            ] : null,
            'webhook'         => $stage->connection_type === 'webhook' ? [
                'webhook_url'     => $stage->webhook_url,
                // Already part of the URL; senders may also put it in the X-Webhook-Secret header.
                'webhook_secret'  => $stage->webhook_secret,
                'column_mapping'  => (object) ($stage->webhook_column_mapping ?? []),
                'meta_detail_key' => $stage->meta_detail_key,
            ] : null,
        ];
    }

    private function validMapping(mixed $mapping): array
    {
        if (!is_array($mapping)) {
            throw new McpToolException('column_mapping must be an object of contact field → column header / payload key.');
        }

        $unknown = array_diff(array_keys($mapping), self::CONNECTION_FIELDS);
        if ($unknown) {
            throw new McpToolException('column_mapping: unknown field(s) ' . implode(', ', $unknown) . '. Use: ' . implode(', ', self::CONNECTION_FIELDS) . '.');
        }

        return array_map(fn ($v) => trim((string) $v), $mapping);
    }

    /**
     * @param array<int, int> $existingIds
     * @return array<int, array{id: ?int, name: string}>
     */
    private function validStages(mixed $stages, array $existingIds): array
    {
        if (!is_array($stages) || $stages === []) {
            throw new McpToolException('stages must be a non-empty array of {id?, name}; a data-source pipeline needs at least one stage.');
        }

        $out  = [];
        $seen = [];
        foreach (array_values($stages) as $i => $stage) {
            $name = trim((string) (is_array($stage) ? ($stage['name'] ?? '') : ''));
            if ($name === '') {
                throw new McpToolException("stages[{$i}].name is required.");
            }

            $id = is_array($stage) && !empty($stage['id']) ? (int) $stage['id'] : null;
            if ($id !== null) {
                if (!in_array($id, $existingIds, true)) {
                    throw new McpToolException("stages[{$i}].id {$id} is not a stage of this pipeline. Omit id to add a new stage.");
                }
                if (isset($seen[$id])) {
                    throw new McpToolException("Stage {$id} is listed twice.");
                }
                $seen[$id] = true;
            }
            $out[] = ['id' => $id, 'name' => $name];
        }

        return $out;
    }

    /** A sales pipeline of this tenant and one of its own stages — the convert dialog's two dropdowns. */
    private function salesTarget(int $adminId, array $args): array
    {
        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id'] ?? 0);
        $stage    = PiplelineStages::where('pipeline_id', $pipeline->id)->find((int) ($args['stage_id'] ?? 0))
            ?? throw new McpToolException('stage_id ' . ($args['stage_id'] ?? '') . " is not a stage of pipeline {$pipeline->id}. Use list_pipelines.");

        return [$pipeline, $stage];
    }

    /** A contact with a lead has left the board; the web never offers to move or convert it. */
    private function assertOnBoard(Contact $contact): void
    {
        $leadId = Lead::where('contact_id', $contact->id)->value('id');
        if ($leadId) {
            throw new McpToolException("Contact {$contact->id} is already a lead (lead {$leadId}), so it is no longer on the Data Source board. Use get_lead / transfer_lead_stage instead.");
        }
    }

    /**
     * The tenant's data-source pipeline. A new company has none until the
     * sidebar's view composer makes it (with its default stages) the first time
     * the admin opens the CRM; run that same composer for an MCP-only tenant.
     */
    private function defaultPipeline(User $admin): DataSourcePipeline
    {
        $adminId = $this->adminIdOf($admin);
        if (!DataSourcePipeline::where('admin_id', $adminId)->exists()) {
            $this->actingAs($admin, fn () => app('view')->callComposer(view('admin.partials.sidebar')));
        }

        return DataSourcePipeline::where('admin_id', $adminId)->orderBy('id')->first()
            ?? throw new McpToolException('This tenant has no data-source pipeline. Open the CRM once in the browser to create it.');
    }
}
