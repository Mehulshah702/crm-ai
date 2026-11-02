<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\GoogleDriveController;
use App\Http\Requests\Admin\ContactRequest;
use App\Models\Branding;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactFormSetting;
use App\Models\ContactImportBatch;
use App\Models\ContactType;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\GoogleDriveConnection;
use App\Models\GoogleSheetImport;
use App\Models\Lead;
use App\Models\Notes;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\Tag;
use App\Models\Transport;
use App\Models\User;
use App\Services\ContactImportService;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\SpreadsheetReader;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Sidebar: List → Contacts. The contact list and its "Refine Audience"
 * filters, the full contact form, contact notes, the contact form settings,
 * the sheet import (with its one-click revert) and the Google Sheets
 * auto-import.
 *
 * Writes run the web controllers as the admin, so the MCP keeps the form's
 * exact side effects. The few things a browser does — uploading the sheet,
 * the Google OAuth/Picker — are replaced by passing the data in directly and
 * feeding it to the same ContactImportService.
 *
 * The list filters, the contact summary and the JSON-action runner are also
 * used by DataSourceTools, whose board is a filtered view of the same contacts.
 */
class ContactAdminTools implements ToolModule
{
    use ActsAsAdmin;

    /** Above this many contacts, a bulk delete/convert needs confirm: true. */
    public const CONFIRM_OVER = 10;

    /** The Personal/Work/Other enum both the phone and the email tables store. */
    private const DETAIL_TYPES = ['Personal', 'Work', 'Other'];

    private const TEXT_FIELDS = ['pan_no', 'adhaar_no', 'address', 'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination'];

    private const COMPANY_FIELDS = ['name', 'position', 'address', 'city', 'state', 'country', 'zip_code', 'gst_no', 'website'];

    /** Tenant master lists a contact points at: field => [model, the tool that lists them]. */
    private const LOOKUPS = [
        'source_id'       => [Source::class, 'list_lookups (kind source)'],
        'contact_type_id' => [ContactType::class, 'list_lookups (kind contact_type)'],
        'transport_id'    => [Transport::class, 'list_lookups (kind transport)'],
        'branding_id'     => [Branding::class, 'list_lookups (kind branding)'],
    ];

    /** Same cap as the web upload (10 MB). */
    private const MAX_SHEET_BYTES = 10 * 1024 * 1024;

    /** checkPhoneDuplicate()'s way of comparing numbers typed with spaces, dashes, brackets or a +. */
    private const PHONE_DIGITS_SQL = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '')";

    public function __construct(private ContactImportService $importer)
    {
    }

    public function tools(): array
    {
        $id     = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $nullId = fn (string $d) => ['type' => ['integer', 'null'], 'description' => $d];
        $str    = fn (string $d) => ['type' => 'string', 'description' => $d];
        $obj    = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props ?: (object) [], 'additionalProperties' => false]
            + ($required ? ['required' => $required] : []);
        $paging = ['limit' => $id('Page size, default 25, max 100.'), 'page' => $id('1-based page number.')];

        $detail = fn (string $key) => [
            'type'  => 'array',
            'items' => $obj([
                $key   => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => self::DETAIL_TYPES, 'description' => 'Default Personal for the first, Other for the rest (Work on a company).'],
            ], [$key]),
        ];

        $sheet = [
            'csv'  => $str('The sheet as CSV text, header row first (comma, semicolon or tab separated). Max 10 MB. Pass this or rows.'),
            'rows' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => ['type' => ['string', 'number', 'null']]], 'description' => 'The sheet as an array of rows, header row first. Pass this or csv.'],
        ];

        $leadTarget = [
            'lead_pipeline_id' => $id('Also create a lead in this sales pipeline for every new contact (with lead_stage_id). From list_pipelines.'),
            'lead_stage_id'    => $id('Stage of lead_pipeline_id.'),
        ];

        $mapping = ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Column → field. Keys are 0-based column numbers or the header text; values are field keys from the preview (e.g. "name", "phone_1", "email_1", "city", "company_name"), or "" to skip the column. Full Name and Phone must be mapped. Omit to use the suggested mapping.'];

        $importOptions = [
            'mapping'      => $mapping,
            'on_duplicate' => ['type' => 'string', 'enum' => ['skip', 'update', 'create'], 'description' => 'A row whose phone already belongs to a contact: skip it (default), fill in that contact\'s empty fields, or create a second contact anyway.'],
            'tags'         => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 15 tag names put on every contact created or updated (new tags are created).'],
        ];

        $sheetImportId = ['sheet_import_id' => $id('From list_google_sheet_imports.')];

        return [
            'list_contacts' => [
                'description' => 'Search and page through contacts (sidebar: List → Contacts), newest first, with the list\'s "Refine Audience" filters. Staff accounts only see contacts they created, as on the web. This is also the MCP equivalent of the list\'s Export.',
                'schema'      => $obj($this->filterSchema() + [
                    'tag_id'          => $id('Contacts carrying this tag (list_tags).'),
                    'has_leads'       => ['type' => 'boolean', 'description' => 'true: only contacts with a lead; false: only contacts without one.'],
                    'import_batch_id' => $id('Contacts created by this import (list_contact_imports).'),
                ] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listContacts($admin, $args),
            ],
            'get_contact' => [
                'description' => 'Get one contact in full: phones, emails, companies, address, source, contact type, transport, brandings, tags, its Data Source stage and meta details, and its leads (sidebar: List → Contacts → edit; also the Data Source contact panel).',
                'schema'      => $obj(['contact_id' => $id('From list_contacts, find_contact or list_datasource_contacts.')], ['contact_id']),
                'handler'     => fn (User $admin, array $args) => $this->detail($this->ownedContact($this->adminIdOf($admin), $args['contact_id'] ?? 0)),
            ],
            'update_contact' => [
                'description' => 'Edit a contact with every field of the website\'s contact form (create_contact only sets the basics; follow it with this). Send only what changes; phones, emails, companies and branding_ids replace the whole list when sent. To move the contact\'s lead use update_lead / transfer_lead_stage. Returns the contact, plus possible_duplicates (other contacts with the same number) when phones are sent.',
                'schema'      => $obj([
                    'contact_id'      => $id('From list_contacts or find_contact.'),
                    'name'            => $str('Full name.'),
                    'pan_no'          => ['type' => ['string', 'null']],
                    'adhaar_no'       => ['type' => ['string', 'null'], 'description' => 'Aadhaar number.'],
                    'source_id'       => $nullId('From list_lookups (kind source); null clears it.'),
                    'contact_type_id' => $nullId('From list_lookups (kind contact_type); null clears it.'),
                    'transport_id'    => $nullId('From list_lookups (kind transport); null clears it.'),
                    'branding_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_lookups (kind branding); replaces the current brandings ([] clears).'],
                    'address'         => ['type' => ['string', 'null']],
                    'city'            => ['type' => ['string', 'null']],
                    'taluka'          => ['type' => ['string', 'null']],
                    'district'        => ['type' => ['string', 'null']],
                    'state'           => ['type' => ['string', 'null']],
                    'country'         => ['type' => ['string', 'null']],
                    'zip_code'        => ['type' => ['string', 'null']],
                    'destination'     => ['type' => ['string', 'null'], 'description' => 'Transport destination / branch.'],
                    'phones'          => $detail('phone') + ['description' => 'Replaces all of the contact\'s own phone numbers.'],
                    'emails'          => $detail('email') + ['description' => 'Replaces all of the contact\'s own emails.'],
                    'companies'       => [
                        'type'        => 'array',
                        'description' => 'Replaces all of the contact\'s companies ([] removes them).',
                        'items'       => $obj([
                            'name'     => ['type' => 'string'],
                            'position' => ['type' => 'string', 'description' => 'The contact\'s role there.'],
                            'address'  => ['type' => 'string'],
                            'city'     => ['type' => 'string'],
                            'state'    => ['type' => 'string'],
                            'country'  => ['type' => 'string', 'description' => 'Default India.'],
                            'zip_code' => ['type' => 'string'],
                            'gst_no'   => ['type' => 'string'],
                            'website'  => ['type' => 'string', 'description' => 'A full URL.'],
                            'phones'   => $detail('phone'),
                            'emails'   => $detail('email'),
                        ], ['name']),
                    ],
                ], ['contact_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateContact($admin, $args),
            ],
            'bulk_delete_contacts' => [
                'description' => 'Soft-delete contacts by id — the tick-box bulk delete on the Contacts list and on the Data Source board. Like the website, leads attached to them are not deleted (the result counts them); use delete_contact to remove a contact together with its leads, or delete_contacts to delete by stage audience. More than ' . self::CONFIRM_OVER . ' ids needs confirm: true.',
                'schema'      => $obj([
                    'contact_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Up to 1000 ids, from list_contacts / list_datasource_contacts.'],
                    'confirm'     => ['type' => 'boolean', 'description' => 'Required when deleting more than ' . self::CONFIRM_OVER . ' contacts.'],
                ], ['contact_ids']),
                'handler'     => fn (User $admin, array $args) => $this->bulkDelete($admin, $args),
            ],
            'list_contact_notes' => [
                'description' => 'A contact\'s notes, newest first (the Notes box on the contact edit page and the lead panel\'s contact notes).',
                'schema'      => $obj(['contact_id' => $id('Contact id.')] + $paging, ['contact_id']),
                'handler'     => fn (User $admin, array $args) => $this->listNotes($admin, $args),
            ],
            'create_contact_note' => [
                'description' => 'Add a note to a contact. Pass lead_id to tie it to one of the contact\'s leads, as the lead panel does (for a note on the lead itself use create_lead_note).',
                'schema'      => $obj([
                    'contact_id' => $id('Contact id.'),
                    'note'       => $str('Up to 5000 characters.'),
                    'lead_id'    => $id('Optional: one of this contact\'s leads (get_contact).'),
                ], ['contact_id', 'note']),
                'handler'     => fn (User $admin, array $args) => $this->createNote($admin, $args),
            ],
            'update_contact_note' => [
                'description' => 'Rewrite a contact note\'s text.',
                'schema'      => $obj([
                    'note_id' => $id('From list_contact_notes.'),
                    'note'    => $str('The new text, up to 5000 characters.'),
                ], ['note_id', 'note']),
                'handler'     => fn (User $admin, array $args) => $this->updateNote($admin, $args),
            ],
            'get_contact_form_settings' => [
                'description' => 'Which fields the Add/Edit Contact form shows (sidebar: List → Contacts → Contact Form Settings). Display-only: hidden fields still exist and update_contact can still set them.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->formSettings($admin),
            ],
            'update_contact_form_settings' => [
                'description' => 'Show or hide fields on the Add/Edit Contact form. Send only the fields to change, as field key → true (show) / false (hide); keys from get_contact_form_settings. Admin accounts only.',
                'schema'      => $obj([
                    'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'boolean'], 'description' => 'e.g. {"pan_no": false, "companies": true}.'],
                ], ['fields']),
                'handler'     => fn (User $admin, array $args) => $this->updateFormSettings($admin, $args),
            ],
            'preview_contact_import' => [
                'description' => 'Step 1 of the contact import (List → Contacts → Import, or Data Source → Import): read a sheet\'s header and first rows and suggest which contact field each column is. Writes nothing. Returns every importable field — the MCP version of the sample file.',
                'schema'      => $obj($sheet),
                'handler'     => fn (User $admin, array $args) => $this->previewImport($args),
            ],
            'import_contacts' => [
                'description' => 'Step 2: import the sheet\'s rows as contacts, exactly like the web import (master-list names such as Source or Transport are matched or created, duplicates by phone handled per on_duplicate). With datasource_stage_id the contacts land in that Data Source stage (no leads, and the stage\'s automations are not run, as on the web); with lead_pipeline_id/lead_stage_id every new contact also gets a lead, which runs that stage\'s automation. Undo with revert_contact_import.',
                'schema'      => $obj($sheet + $importOptions + $leadTarget + [
                    'datasource_stage_id' => $id('Import into this Data Source stage (list_datasource_contacts). Not with lead_pipeline_id.'),
                    'file_name'           => $str('Name shown in the import history. Default "MCP import".'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->import($admin, $args),
            ],
            'list_contact_imports' => [
                'description' => 'Past contact imports (file uploads and Google Sheet syncs), newest first, with their counts, skipped-row reasons and whether they can still be reverted. last_revertable_batch_id is the one the web\'s "Revert Last Import" button undoes.',
                'schema'      => $obj([
                    'datasource_pipeline_id' => $id('Only imports into this Data Source pipeline\'s stages, as on the Data Source page.'),
                ] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listImports($admin, $args),
            ],
            'revert_contact_import' => [
                'description' => 'Undo an import: permanently deletes the contacts it created, with their phones, emails, notes and companies. Contacts that have since become leads are kept, and contacts it only filled in are left as they are. Defaults to the last revertable import. Needs confirm: true.',
                'schema'      => $obj([
                    'batch_id'               => $id('From list_contact_imports. Default: the last revertable import.'),
                    'datasource_pipeline_id' => $id('Without batch_id: the last import into this Data Source pipeline.'),
                    'confirm'                => ['type' => 'boolean', 'description' => 'Must be true.'],
                ], ['confirm']),
                'handler'     => fn (User $admin, array $args) => $this->revertImport($admin, $args),
            ],
            'list_google_sheet_imports' => [
                'description' => 'The Google Drive connection and the Google Sheets set to auto-import new rows as contacts (List → Contacts → Google Sheets Import), with each sheet\'s mapping, status and last sync. Connecting Drive itself is a browser OAuth step and cannot be done over MCP.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->listSheetImports($admin),
            ],
            'preview_google_sheet' => [
                'description' => 'Read a spreadsheet through the connected Google Drive: without tab, list its tabs; with tab, its header, first rows and suggested column mapping (as preview_contact_import). Google only lets SetuCRM read sheets the admin picked once in the browser\'s Google Picker.',
                'schema'      => $obj([
                    'spreadsheet_id' => $str('The id in the sheet\'s URL (docs.google.com/spreadsheets/d/<id>/...).'),
                    'tab'            => $str('Tab (sheet) title.'),
                ], ['spreadsheet_id']),
                'handler'     => fn (User $admin, array $args) => $this->previewGoogleSheet($admin, $args),
            ],
            'add_google_sheet_import' => [
                'description' => 'Connect a Google Sheet tab for auto-import: saves the column mapping and runs the first import right away; new rows then import on a schedule. Same options as import_contacts. Needs Google Drive connected (list_google_sheet_imports).',
                'schema'      => $obj([
                    'spreadsheet_id'   => $str('The id in the sheet\'s URL.'),
                    'spreadsheet_name' => $str('Name to show for it.'),
                    'sheet_tab'        => $str('Tab title, from preview_google_sheet.'),
                ] + $importOptions + $leadTarget, ['spreadsheet_id', 'spreadsheet_name', 'sheet_tab']),
                'handler'     => fn (User $admin, array $args) => $this->addSheetImport($admin, $args),
            ],
            'sync_google_sheet_import' => [
                'description' => 'Import a connected sheet\'s new rows now ("Sync now") instead of waiting for the schedule.',
                'schema'      => $obj($sheetImportId, ['sheet_import_id']),
                'handler'     => fn (User $admin, array $args) => $this->syncSheetImport($admin, $args),
            ],
            'set_google_sheet_import_status' => [
                'description' => 'Pause or resume a connected sheet\'s scheduled auto-import.',
                'schema'      => $obj($sheetImportId + ['status' => ['type' => 'string', 'enum' => ['active', 'paused']]], ['sheet_import_id', 'status']),
                'handler'     => fn (User $admin, array $args) => $this->setSheetImportStatus($admin, $args),
            ],
            'delete_google_sheet_import' => [
                'description' => 'Disconnect one sheet from auto-import. Contacts it already imported are kept.',
                'schema'      => $obj($sheetImportId, ['sheet_import_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteSheetImport($admin, $args),
            ],
            'disconnect_google_drive' => [
                'description' => 'Disconnect Google Drive: revokes SetuCRM\'s access at Google and removes every connected sheet (imported contacts are kept). Reconnecting needs the browser OAuth flow. Admin accounts only; needs confirm: true.',
                'schema'      => $obj(['confirm' => ['type' => 'boolean', 'description' => 'Must be true.']], ['confirm']),
                'handler'     => fn (User $admin, array $args) => $this->disconnectDrive($admin, $args),
            ],
        ];
    }

    // --- The list (sidebar: List → Contacts)

    public function listContacts(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);

        $query = Contact::with(['phones', 'emails', 'contactType', 'source', 'tags', 'leads', 'creator'])
            ->where('admin_id', $adminId)
            // Staff see only the contacts they created, as on the web list.
            ->when($admin->id !== $adminId, fn ($q) => $q->where('created_by', $admin->id));

        $this->applyFilters($query, $adminId, $args);

        if (!empty($args['tag_id'])) {
            $this->assertTenantTag($adminId, $args['tag_id'], 'tag_id');
            $query->whereHas('tags', fn ($t) => $t->where('tags.id', (int) $args['tag_id']));
        }
        if (array_key_exists('has_leads', $args) && $args['has_leads'] !== null) {
            $args['has_leads'] ? $query->has('leads') : $query->doesntHave('leads');
        }
        if (!empty($args['import_batch_id'])) {
            $this->ownedBatch($adminId, $args['import_batch_id']);
            $query->where('import_batch_id', (int) $args['import_batch_id']);
        }

        [$contacts, $meta] = $this->page($query->latest()->orderByDesc('id'), $args);

        return $meta + ['contacts' => $contacts->map(fn (Contact $c) => $this->summary($c))->values()];
    }

    /** The "Refine Audience" filters the Contacts list and the Data Source board share. */
    public function filterSchema(): array
    {
        $id  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];

        return [
            'search'          => $str('Matches name, email or phone; a phone matches however it was typed (+91, spaces, dashes).'),
            'source_id'       => $id('From list_lookups (kind source).'),
            'contact_type_id' => $id('From list_lookups (kind contact_type).'),
            'transport_id'    => $id('From list_lookups (kind transport).'),
            'branding_id'     => $id('From list_lookups (kind branding).'),
            'country'         => $str('Exact name, any case.'),
            'state'           => $str('Exact name, any case.'),
            'city'            => $str('Exact name, any case.'),
            'taluka'          => $str('Contains.'),
            'district'        => $str('Contains.'),
            'zip_code'        => $str('Contains.'),
            'destination'     => $str('Contains.'),
        ];
    }

    /**
     * Same matching as the web list's client-side filter: country/state/city
     * exact (trimmed, any case), the free-text fields by substring.
     */
    public function applyFilters(Builder $query, int $adminId, array $args): Builder
    {
        foreach (self::LOOKUPS as $field => [$model, $tool]) {
            if (empty($args[$field])) {
                continue;
            }
            $this->assertOwned($model, $adminId, $args[$field], $field, $tool);
            $field === 'branding_id'
                ? $query->whereHas('brandings', fn ($b) => $b->where('brandings.id', (int) $args[$field]))
                : $query->where($field, (int) $args[$field]);
        }

        foreach (['country', 'state', 'city'] as $field) {
            $value = trim((string) ($args[$field] ?? ''));
            if ($value !== '') {
                $query->whereRaw("LOWER(TRIM({$field})) = ?", [mb_strtolower($value)]);
            }
        }

        foreach (['taluka', 'district', 'zip_code', 'destination'] as $field) {
            $value = trim((string) ($args[$field] ?? ''));
            if ($value !== '') {
                $query->where($field, 'like', '%' . $this->escapeLike($value) . '%');
            }
        }

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $like   = '%' . $this->escapeLike($search) . '%';
            $digits = preg_replace('/\D+/', '', $search);

            $query->where(function ($w) use ($like, $digits) {
                $w->where('name', 'like', $like)
                    ->orWhereHas('allEmails', fn ($e) => $e->where('email', 'like', $like));

                // Numbers are stored however they were typed; compare digits only,
                // on the last ten so 91XXXXXXXXXX and +91 XXXXX XXXXX both match.
                if (strlen($digits) >= 4) {
                    $w->orWhereHas('allPhones', fn ($p) => $p->whereRaw(self::PHONE_DIGITS_SQL . ' LIKE ?', ['%' . substr($digits, -10) . '%']));
                }
            });
        }

        return $query;
    }

    public function summary(Contact $c): array
    {
        return [
            'id'                  => $c->id,
            'name'                => $c->name,
            'phones'              => $c->phones->pluck('phone')->values(),
            'emails'              => $c->emails->pluck('email')->values(),
            'contact_type'        => $c->contactType?->name,
            'source'              => $c->source?->name,
            'city'                => $c->city,
            'state'               => $c->state,
            'country'             => $c->country,
            'tags'                => $c->relationLoaded('tags') ? $c->tags->pluck('name')->values() : null,
            'leads'               => $c->relationLoaded('leads') ? $c->leads->map(fn ($l) => ['id' => $l->id, 'title' => $l->title])->values() : null,
            'datasource_stage_id' => $c->datasource_stage_id,
            'created_by'          => $c->creator?->name,
            'created_at'          => $c->created_at?->toDateTimeString(),
        ];
    }

    public function detail(Contact $c): array
    {
        $c->load([
            'phones', 'emails', 'companies.phones', 'companies.emails', 'brandings', 'tags', 'source',
            'contactType', 'transport', 'datasourceStage.pipeline', 'leads.pipeline', 'leads.stage', 'creator',
        ]);

        $ref    = fn ($m) => $m ? ['id' => $m->id, 'name' => $m->name] : null;
        $phones = fn ($rows) => $rows->map(fn ($p) => ['phone' => $p->phone, 'type' => $p->type])->values();
        $emails = fn ($rows) => $rows->map(fn ($e) => ['email' => $e->email, 'type' => $e->type])->values();

        return [
            'id'               => $c->id,
            'name'             => $c->name,
            'pan_no'           => $c->pan_no,
            'adhaar_no'        => $c->adhaar_no,
            'source'           => $ref($c->source),
            'contact_type'     => $ref($c->contactType),
            'transport'        => $ref($c->transport),
            'brandings'        => $c->brandings->map($ref)->values(),
            'tags'             => $c->tags->map($ref)->values(),
            'address'          => $c->address,
            'city'             => $c->city,
            'taluka'           => $c->taluka,
            'district'         => $c->district,
            'state'            => $c->state,
            'country'          => $c->country,
            'zip_code'         => $c->zip_code,
            'destination'      => $c->destination,
            'phones'           => $phones($c->phones),
            'emails'           => $emails($c->emails),
            'companies'        => $c->companies->map(fn (ContactCompany $co) => $co->only(self::COMPANY_FIELDS) + [
                'phones' => $phones($co->phones),
                'emails' => $emails($co->emails),
            ])->values(),
            'datasource_stage' => $c->datasourceStage ? [
                'id'          => $c->datasourceStage->id,
                'name'        => $c->datasourceStage->name,
                'pipeline_id' => $c->datasourceStage->datasource_pipeline_id,
                'pipeline'    => $c->datasourceStage->pipeline?->name,
            ] : null,
            // Extra fields a webhook delivered (Data Source → webhook "meta detail").
            'meta_detail'      => $c->meta_detail,
            'leads'            => $c->leads->map(fn (Lead $l) => [
                'id'          => $l->id,
                'title'       => $l->title,
                'status'      => $l->status,
                'pipeline_id' => $l->pipeline_id,
                'pipeline'    => $l->pipeline?->name,
                'stage_id'    => $l->stage_id,
                'stage'       => $l->stage?->name,
            ])->values(),
            'notes_count'      => Notes::where('contact_id', $c->id)->count(),
            'import_batch_id'  => $c->import_batch_id,
            'created_by'       => $c->creator?->name,
            'created_at'       => $c->created_at?->toDateTimeString(),
        ];
    }

    // --- Edit (the full contact form)

    /**
     * Runs ContactController::update — the edit form's own code — with every
     * field the caller left out filled in from the contact as stored. (The web
     * form omits fields hidden in Contact Form Settings, which update() then
     * blanks; sending the stored values avoids that.) The form's "Lead
     * Information" block is never sent, so the contact's lead is untouched.
     */
    public function updateContact(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $contact = $this->ownedContact($adminId, $args['contact_id'] ?? 0);

        $editable = array_merge(['name', 'source_id', 'contact_type_id', 'transport_id', 'branding_ids', 'phones', 'emails', 'companies'], self::TEXT_FIELDS);
        if (!array_intersect_key($args, array_flip($editable))) {
            throw new McpToolException('Nothing to update — pass at least one contact field.');
        }

        // ContactRequest only checks that these ids exist, in any tenant.
        foreach (self::LOOKUPS as $field => [$model, $tool]) {
            if ($field !== 'branding_id' && isset($args[$field])) {
                $this->assertOwned($model, $adminId, $args[$field], $field, $tool);
            }
        }
        foreach ((array) ($args['branding_ids'] ?? []) as $brandingId) {
            $this->assertOwned(Branding::class, $adminId, $brandingId, 'branding_ids', 'list_lookups (kind branding)');
        }

        $contact->load(['phones', 'emails', 'companies.phones', 'companies.emails', 'brandings']);
        $given = fn (string $key, mixed $stored) => array_key_exists($key, $args) ? $args[$key] : $stored;

        $payload = ['name' => trim((string) $given('name', $contact->name))];
        foreach (['source_id', 'contact_type_id', 'transport_id', ...self::TEXT_FIELDS] as $field) {
            $payload[$field] = $given($field, $contact->{$field});
        }
        $payload['branding_ids'] = array_values(array_map('intval', (array) $given('branding_ids', $contact->brandings->pluck('id')->all())));

        $phones = array_key_exists('phones', $args)
            ? $this->detailRows($args['phones'], 'phone', 'phones', 'Personal')
            : $contact->phones->map(fn ($p) => ['phone' => $p->phone, 'type' => $p->type])->all();
        $emails = array_key_exists('emails', $args)
            ? $this->detailRows($args['emails'], 'email', 'emails', 'Personal')
            : $contact->emails->map(fn ($e) => ['email' => $e->email, 'type' => $e->type])->all();

        $payload += [
            'phones'     => array_column($phones, 'phone'),
            'phone_type' => array_column($phones, 'type'),
            'emails'     => array_column($emails, 'email'),
            'email_type' => array_column($emails, 'type'),
            'companies'  => array_key_exists('companies', $args)
                ? $this->companiesPayload($args['companies'])
                : $contact->companies->map(fn (ContactCompany $co) => $this->companyPayload($co->only(self::COMPANY_FIELDS) + [
                    'phones' => $co->phones->map(fn ($p) => ['phone' => $p->phone, 'type' => $p->type])->all(),
                    'emails' => $co->emails->map(fn ($e) => ['email' => $e->email, 'type' => $e->type])->all(),
                ]))->all(),
        ];

        $request = ContactRequest::create("/contacts/{$contact->id}", 'PUT', $payload);
        $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        $this->runRedirect(
            $admin,
            fn () => app(ContactController::class)->update($request, $contact->id),
            'Could not update the contact.'
        );

        $result = $this->detail($contact->fresh());
        if (array_key_exists('phones', $args)) {
            $result['possible_duplicates'] = $this->phoneDuplicates($admin, $contact->id, array_column($phones, 'phone'));
        }

        return $result;
    }

    /**
     * The form's live "this number already belongs to …" warning, run through
     * the same endpoint (ContactController::checkPhoneDuplicate).
     */
    private function phoneDuplicates(User $admin, int $contactId, array $phones): array
    {
        $found = [];
        foreach ($phones as $phone) {
            $request  = Request::create('/contacts-check-phone', 'GET', ['phone' => $phone, 'exclude_id' => $contactId]);
            $response = $this->actingAs($admin, fn () => app(ContactController::class)->checkPhoneDuplicate($request));
            foreach (json_decode($response->getContent(), true)['duplicates'] ?? [] as $dup) {
                $found[$dup['contact_id']] = $dup;
            }
        }

        return array_values($found);
    }

    private function companiesPayload(mixed $companies): array
    {
        if (!is_array($companies)) {
            throw new McpToolException('companies must be an array of company objects.');
        }

        $out = [];
        foreach (array_values($companies) as $i => $company) {
            if (!is_array($company)) {
                throw new McpToolException("companies[{$i}] must be an object with at least a name.");
            }
            $company['phones'] = $this->detailRows($company['phones'] ?? [], 'phone', "companies[{$i}].phones", 'Work');
            $company['emails'] = $this->detailRows($company['emails'] ?? [], 'email', "companies[{$i}].emails", 'Work');
            $out[] = $this->companyPayload($company);
        }

        return $out;
    }

    /** One company in the shape the contact form posts it. */
    private function companyPayload(array $company): array
    {
        $out = [];
        foreach (self::COMPANY_FIELDS as $field) {
            $out[$field] = $company[$field] ?? null;
        }

        return $out + [
            'phones'      => array_column($company['phones'], 'phone'),
            'phone_types' => array_column($company['phones'], 'type'),
            'emails'      => array_column($company['emails'], 'email'),
            'email_types' => array_column($company['emails'], 'type'),
        ];
    }

    /** A phones/emails list as [{phone|email, type}], blanks dropped like the form does. */
    private function detailRows(mixed $list, string $key, string $field, string $firstType): array
    {
        if (!is_array($list)) {
            throw new McpToolException("{$field} must be an array of {\"{$key}\": ..., \"type\": ...} objects.");
        }

        $out = [];
        foreach (array_values($list) as $i => $entry) {
            $entry = is_array($entry) ? $entry : [$key => $entry];
            $value = trim((string) ($entry[$key] ?? ''));
            if ($value === '') {
                continue;
            }

            $type = $entry['type'] ?? ($out === [] ? $firstType : ($firstType === 'Work' ? 'Work' : 'Other'));
            if (!in_array($type, self::DETAIL_TYPES, true)) {
                throw new McpToolException("{$field}[{$i}].type must be one of: " . implode(', ', self::DETAIL_TYPES) . '.');
            }
            $out[] = [$key => $value, 'type' => $type];
        }

        return $out;
    }

    // --- Bulk delete (Contacts list and Data Source board)

    public function bulkDelete(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $ids     = $this->ownedContactIds($adminId, $args['contact_ids'] ?? null, 1000);
        $this->assertConfirmed($args, count($ids), 'delete');

        $leadCount = Lead::whereIn('contact_id', $ids)->count();

        $data = $this->runJson(
            $admin,
            fn () => app(ContactController::class)->bulkDestroy(Request::create('/contacts/bulk-delete', 'DELETE', ['contact_ids' => implode(',', $ids)])),
            'Could not delete the contacts.'
        );

        $deleted = $data['deleted_ids'] ?? [];

        return [
            'deleted'     => count($deleted),
            'deleted_ids' => $deleted,
            // Ids the web skips for a staff account (contacts someone else created).
            'not_deleted' => array_values(array_diff($ids, $deleted)),
        ] + ($leadCount > 0 ? [
            'leads_left_attached' => $leadCount,
            'warning'             => "{$leadCount} lead(s) on these contacts were not deleted, as on the website. Use delete_contact to delete a contact with its leads.",
        ] : []);
    }

    // --- Notes

    public function listNotes(User $admin, array $args): array
    {
        $contact = $this->ownedContact($this->adminIdOf($admin), $args['contact_id'] ?? 0);

        [$notes, $meta] = $this->page(
            Notes::where('contact_id', $contact->id)->latest()->orderByDesc('id'),
            $args + ['limit' => 50],
            200
        );
        $authors = User::whereIn('id', $notes->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        return ['contact_id' => $contact->id] + $meta + [
            'notes' => $notes->map(fn (Notes $n) => [
                'id'         => $n->id,
                'note'       => $n->note,
                'lead_id'    => $n->lead_id,
                'created_by' => $authors[$n->created_by] ?? null,
                'created_at' => $n->created_at?->toDateTimeString(),
                'updated_at' => $n->updated_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    public function createNote(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $contact = $this->ownedContact($adminId, $args['contact_id'] ?? 0);

        $leadId = null;
        if (!empty($args['lead_id'])) {
            $leadId = Lead::where('admin_id', $adminId)->where('contact_id', $contact->id)->whereKey((int) $args['lead_id'])->value('id')
                ?? throw new McpToolException("lead_id {$args['lead_id']} is not a lead of contact {$contact->id}. Use get_contact to see its leads.");
        }

        $request = Request::create("/contacts/{$contact->id}/notes", 'POST', ['note' => $args['note'] ?? null, 'lead_id' => $leadId]);
        $data    = $this->runJson($admin, fn () => app(ContactController::class)->storeNote($request, $contact), 'Could not add the note.');

        return [
            'note_id'    => $data['note']['id'] ?? null,
            'contact_id' => $contact->id,
            'lead_id'    => $leadId,
            'note'       => $data['note']['note'] ?? null,
        ];
    }

    public function updateNote(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $noteId  = (int) ($args['note_id'] ?? 0);

        // Lead notes (create_lead_note) carry no contact_id and are not editable here.
        $note = Notes::whereNotNull('contact_id')
            ->whereHas('contact', fn ($q) => $q->where('admin_id', $adminId))
            ->find($noteId)
            ?? throw new McpToolException("Contact note {$noteId} was not found for this tenant. Use list_contact_notes.");

        $request = Request::create("/contacts/{$note->contact_id}/notes/{$note->id}", 'PUT', ['note' => $args['note'] ?? null]);
        $this->runJson($admin, fn () => app(ContactController::class)->updateNote($request, $note->contact, $note), 'Could not update the note.');

        $note->refresh();

        return ['note_id' => $note->id, 'contact_id' => $note->contact_id, 'note' => $note->note];
    }

    // --- Contact form settings

    public function formSettings(User $admin): array
    {
        $hidden = ContactFormSetting::getHiddenFields($this->adminIdOf($admin));

        return [
            'fields' => collect(ContactFormSetting::getAllFields())
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'visible' => !in_array($key, $hidden, true)])
                ->values(),
        ];
    }

    /**
     * The web form posts a checkbox per field and hides every unticked one; the
     * fields left out here are posted as they are now, so only the sent ones change.
     */
    public function updateFormSettings(User $admin, array $args): array
    {
        $changes = $args['fields'] ?? null;
        if (!is_array($changes) || $changes === []) {
            throw new McpToolException('fields must map at least one field key to true (show) or false (hide). Keys from get_contact_form_settings.');
        }

        $all     = array_keys(ContactFormSetting::getAllFields());
        $unknown = array_diff(array_keys($changes), $all);
        if ($unknown) {
            throw new McpToolException('Unknown form field(s): ' . implode(', ', $unknown) . '. Valid keys: ' . implode(', ', $all) . '.');
        }

        $hidden  = ContactFormSetting::getHiddenFields($this->adminIdOf($admin));
        $payload = [];
        foreach ($all as $field) {
            if (array_key_exists($field, $changes) ? (bool) $changes[$field] : !in_array($field, $hidden, true)) {
                $payload[$field] = '1';
            }
        }

        $this->runRedirect(
            $admin,
            fn () => app(ContactController::class)->updateFormSettings(Request::create('/contact-form-settings', 'POST', $payload)),
            'Could not save the contact form settings.'
        );

        return $this->formSettings($admin);
    }

    // --- Import (List → Contacts → Import, and Data Source → Import)

    public function previewImport(array $args): array
    {
        $rows   = $this->readSheet($args);
        $header = array_shift($rows);

        return $this->previewShape($this->importer->previewFromRows($header, array_slice($rows, 0, 5)))
            + ['data_rows' => count($rows)];
    }

    /**
     * The upload + mapping + confirm of the web dialog in one call, fed to the
     * same ContactImportService::importRows() the controller and the Google
     * Sheet sync use — with the controller's own checks in front of it.
     */
    public function import(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $rows    = $this->readSheet($args);
        $header  = array_shift($rows);
        if ($rows === []) {
            throw new McpToolException('The sheet has no data rows, only a header.');
        }

        $dsStage = null;
        if (!empty($args['datasource_stage_id'])) {
            $dsStage = $this->ownedDsStage($adminId, $args['datasource_stage_id'], 'datasource_stage_id');
        }
        [$leadPipelineId, $leadStageId] = $this->leadTarget($adminId, $args);
        if ($dsStage && $leadPipelineId) {
            // A data-source contact with a lead drops off the board, so the web never does both.
            throw new McpToolException('Pass datasource_stage_id or lead_pipeline_id/lead_stage_id, not both: an import into a Data Source stage never creates leads.');
        }

        $mapping = $this->resolveMapping($header, $args['mapping'] ?? null);

        try {
            $result = $this->actingAs($admin, fn () => $this->importer->importRows(
                $rows,
                trim((string) ($args['file_name'] ?? '')) ?: 'MCP import',
                $admin,
                $mapping,
                $this->onDuplicate($args),
                $this->cleanTags($args['tags'] ?? []),
                $leadPipelineId,
                $leadStageId,
                $dsStage?->id,
            ));
        } catch (\RuntimeException $e) {
            throw new McpToolException('Import failed: ' . $e->getMessage());
        }

        return [
            'batch_id'         => $result['batch']?->id,
            'total_rows'       => $result['total'],
            'imported'         => $result['imported'],
            'updated'          => $result['updated'],
            'skipped'          => $result['skipped'],
            'issues'           => $result['issues'],
            // Master-list entries (source, transport, tag, …) the sheet added.
            'added_to_lists'   => (object) $result['created_lists'],
            'datasource_stage' => $dsStage ? ['id' => $dsStage->id, 'name' => $dsStage->name] : null,
            'mapping_used'     => collect($mapping)->mapWithKeys(fn ($field, $index) => [($header[$index] ?? "column {$index}") => $field]),
        ];
    }

    public function listImports(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $stageIds = null;
        if (!empty($args['datasource_pipeline_id'])) {
            $stageIds = $this->ownedDsPipeline($adminId, $args['datasource_pipeline_id'], 'datasource_pipeline_id')->stages()->pluck('id')->all();
        }

        $query = ContactImportBatch::with(['datasourceStage', 'creator'])
            ->where('admin_id', $adminId)
            ->when($stageIds !== null, fn ($q) => $q->whereIn('datasource_stage_id', $stageIds))
            ->latest('id');

        [$batches, $meta] = $this->page($query, $args);

        return $meta + [
            'last_revertable_batch_id' => ContactImportBatch::lastRevertable($adminId, $stageIds)?->id,
            'imports'                  => $batches->map(fn (ContactImportBatch $b) => [
                'id'               => $b->id,
                'file_name'        => $b->file_name,
                'status'           => $b->status,
                'revertable'       => $b->status === 'completed' && $b->imported_count > 0,
                'total_rows'       => $b->total_rows,
                'imported'         => $b->imported_count,
                'updated'          => $b->updated_count,
                'skipped'          => $b->skipped_count,
                'reverted'         => $b->reverted_count,
                'issues'           => $b->issues ?? [],
                'datasource_stage' => $b->datasourceStage ? ['id' => $b->datasourceStage->id, 'name' => $b->datasourceStage->name] : null,
                'created_by'       => $b->creator?->name,
                'created_at'       => $b->created_at?->toDateTimeString(),
                'reverted_at'      => $b->reverted_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    public function revertImport(User $admin, array $args): array
    {
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: reverting permanently deletes the contacts the import created.');
        }

        $adminId = $this->adminIdOf($admin);
        if (!empty($args['batch_id'])) {
            $batch = $this->ownedBatch($adminId, $args['batch_id']);
            if ($batch->status !== 'completed') {
                throw new McpToolException("Import {$batch->id} was already reverted.");
            }
        } else {
            $stageIds = !empty($args['datasource_pipeline_id'])
                ? $this->ownedDsPipeline($adminId, $args['datasource_pipeline_id'], 'datasource_pipeline_id')->stages()->pluck('id')->all()
                : null;
            $batch = ContactImportBatch::lastRevertable($adminId, $stageIds)
                ?? throw new McpToolException('There is no import left to revert.');
        }

        // revert() stamps reverted_by from the signed-in user.
        $result = $this->actingAs($admin, fn () => $this->importer->revert($batch));

        return [
            'batch_id'        => $batch->id,
            'file_name'       => $batch->file_name,
            'reverted'        => $result['reverted'],
            'kept_with_leads' => $result['kept'],
        ];
    }

    /**
     * The rows of a sheet passed as CSV text or as an array, header first. CSV
     * goes through the importer's own SpreadsheetReader (delimiter sniffing,
     * BOM stripping) via a temp file outside storage/, deleted straight after.
     *
     * @return array<int, array<int, string>>
     */
    private function readSheet(array $args): array
    {
        $hasCsv  = isset($args['csv']) && trim((string) $args['csv']) !== '';
        $hasRows = !empty($args['rows']);
        if ($hasCsv === $hasRows) {
            throw new McpToolException('Pass the sheet as either csv (its text) or rows (an array of rows, header first) — exactly one of them.');
        }

        if ($hasCsv) {
            $csv = (string) $args['csv'];
            if (strlen($csv) > self::MAX_SHEET_BYTES) {
                throw new McpToolException('The sheet may not be larger than 10 MB.');
            }

            $path = tempnam(sys_get_temp_dir(), 'mcp-contact-import-');
            try {
                file_put_contents($path, $csv);
                $rows = app(SpreadsheetReader::class)->read($path, 'csv');
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        } else {
            if (!is_array($args['rows']) || count($args['rows']) > SpreadsheetReader::MAX_ROWS) {
                throw new McpToolException('rows must be an array of at most ' . SpreadsheetReader::MAX_ROWS . ' rows.');
            }
            $rows = [];
            foreach (array_values($args['rows']) as $i => $row) {
                if (!is_array($row)) {
                    throw new McpToolException("rows[{$i}] must be an array of cell values.");
                }
                $rows[] = array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_values($row));
            }
        }

        while ($rows !== [] && implode('', end($rows)) === '') {
            array_pop($rows);
        }
        if ($rows === []) {
            throw new McpToolException('The sheet has no rows.');
        }

        return $rows;
    }

    /** The service's preview, laid out per column for a caller that cannot see the mapping table. */
    private function previewShape(array $preview): array
    {
        $suggested = $preview['suggestions'];

        return [
            'columns'           => collect($preview['headers'])->map(fn ($label, $i) => [
                'index'           => $i,
                'header'          => $label,
                'suggested_field' => $suggested[$i] ?? null,
            ])->values(),
            'sample_rows'       => $preview['rows'],
            'suggested_mapping' => (object) $suggested,
            'fields'            => $this->importer->targetFieldGroups(),
        ];
    }

    /**
     * The caller's column → field mapping as the service's index → key array,
     * checked up front (the service silently drops anything it does not know).
     *
     * @return array<int, string>
     */
    private function resolveMapping(array $header, mixed $mapping): array
    {
        if ($mapping === null) {
            return $this->importer->previewFromRows($header, [])['suggestions'];
        }
        if (!is_array($mapping)) {
            throw new McpToolException('mapping must be an object of column → field key.');
        }

        $allowed = collect($this->importer->targetFieldGroups())->flatten(1)->pluck('key')->all();
        $byName  = [];
        foreach ($header as $i => $label) {
            $byName[mb_strtolower(trim((string) $label))] ??= $i;
        }

        $out = [];
        foreach ($mapping as $column => $field) {
            $column = (string) $column;
            $index  = ctype_digit($column) && (int) $column < count($header)
                ? (int) $column
                : ($byName[mb_strtolower(trim($column))] ?? null);
            if ($index === null) {
                throw new McpToolException("mapping: \"{$column}\" is neither a 0-based column number nor a header of this sheet. Headers: " . implode(', ', $header) . '.');
            }

            $field = trim((string) $field);
            if ($field === '') {
                continue;
            }
            if (!in_array($field, $allowed, true)) {
                throw new McpToolException("mapping: \"{$field}\" is not an import field. Use one of: " . implode(', ', $allowed) . '.');
            }
            if (in_array($field, $out, true)) {
                throw new McpToolException("mapping: \"{$field}\" is mapped from more than one column.");
            }
            $out[$index] = $field;
        }

        return $out;
    }

    private function onDuplicate(array $args): string
    {
        $mode = $args['on_duplicate'] ?? ContactImportService::ON_DUPLICATE_SKIP;
        if (!in_array($mode, ['skip', 'update', 'create'], true)) {
            throw new McpToolException('on_duplicate must be skip, update or create.');
        }

        return $mode;
    }

    /** Trimmed, blanks dropped, case-insensitive repeats collapsed — as the import controller does. */
    private function cleanTags(mixed $tags): array
    {
        if (!is_array($tags)) {
            throw new McpToolException('tags must be an array of tag names.');
        }

        $out  = [];
        $seen = [];
        foreach ($tags as $name) {
            $name = trim((string) $name);
            $key  = mb_strtolower($name);
            if ($name === '' || isset($seen[$key])) {
                continue;
            }
            if (mb_strlen($name) > 255) {
                throw new McpToolException('A tag name may be at most 255 characters.');
            }
            $seen[$key] = true;
            $out[]      = $name;
        }
        if (count($out) > 15) {
            throw new McpToolException('At most 15 tags per import.');
        }

        return $out;
    }

    /**
     * The optional "Also create a lead" pipeline/stage. The web only checks the
     * ids exist; here they must be this tenant's, and the stage that pipeline's.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function leadTarget(int $adminId, array $args): array
    {
        $pipelineId = $args['lead_pipeline_id'] ?? null;
        $stageId    = $args['lead_stage_id'] ?? null;
        if (empty($pipelineId) && empty($stageId)) {
            return [null, null];
        }
        if (empty($pipelineId) || empty($stageId)) {
            throw new McpToolException('Pass lead_pipeline_id and lead_stage_id together (list_pipelines).');
        }

        $pipeline = $this->ownedPipeline($adminId, $pipelineId, 'lead_pipeline_id');
        if (!PiplelineStages::where('pipeline_id', $pipeline->id)->whereKey((int) $stageId)->exists()) {
            throw new McpToolException("lead_stage_id {$stageId} is not a stage of pipeline {$pipeline->id}. Use list_pipelines.");
        }

        return [$pipeline->id, (int) $stageId];
    }

    // --- Google Sheets auto-import (List → Contacts → Google Sheets Import)

    public function listSheetImports(User $admin): array
    {
        $adminId    = $this->adminIdOf($admin);
        $connection = GoogleDriveConnection::where('admin_id', $adminId)->first();

        return [
            'connection' => $connection ? [
                'google_email' => $connection->google_email,
                'status'       => $connection->status,
                'connected_at' => $connection->created_at?->toDateTimeString(),
            ] : null,
            'sheets'     => GoogleSheetImport::with(['pipeline', 'stage'])->where('admin_id', $adminId)->latest('id')->get()
                ->map(fn (GoogleSheetImport $s) => $this->sheetRow($s))->values(),
        ] + ($connection ? [] : ['how_to_connect' => 'Connect Google Drive from List → Contacts → Google Sheets Import in the browser; the OAuth step cannot run over MCP.']);
    }

    public function previewGoogleSheet(User $admin, array $args): array
    {
        $this->driveConnection($admin);
        $spreadsheetId = $this->spreadsheetId($args['spreadsheet_id'] ?? '');
        $tab           = trim((string) ($args['tab'] ?? ''));

        if ($tab === '') {
            $data = $this->runJson($admin, fn () => app(GoogleDriveController::class)->tabs($spreadsheetId), 'Could not read the spreadsheet.');

            return ['spreadsheet_id' => $spreadsheetId, 'tabs' => $data['tabs'] ?? []];
        }

        return ['spreadsheet_id' => $spreadsheetId, 'tab' => $tab] + $this->previewShape($this->sheetPreview($admin, $spreadsheetId, $tab));
    }

    public function addSheetImport(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $this->driveConnection($admin);
        $spreadsheetId = $this->spreadsheetId($args['spreadsheet_id'] ?? '');
        $tab           = trim((string) ($args['sheet_tab'] ?? ''));
        if ($tab === '') {
            throw new McpToolException('sheet_tab is required. Use preview_google_sheet to list the tabs.');
        }

        [$leadPipelineId, $leadStageId] = $this->leadTarget($adminId, $args);
        $preview = $this->sheetPreview($admin, $spreadsheetId, $tab);
        $mapping = $this->resolveMapping($preview['headers'], $args['mapping'] ?? null);

        $request = Request::create('/contacts/google-drive/sheets', 'POST', [
            'spreadsheet_id'   => $spreadsheetId,
            'spreadsheet_name' => trim((string) ($args['spreadsheet_name'] ?? '')),
            'sheet_tab'        => $tab,
            'mapping'          => json_encode((object) $mapping),
            'on_duplicate'     => $this->onDuplicate($args),
            'tags'             => $this->cleanTags($args['tags'] ?? []),
            'create_lead'      => $leadPipelineId ? 1 : 0,
            'lead_pipeline_id' => $leadPipelineId,
            'lead_stage_id'    => $leadStageId,
        ]);
        $data = $this->runJson($admin, fn () => app(GoogleDriveController::class)->store($request), 'Could not connect the sheet.');

        $sheet = GoogleSheetImport::with(['pipeline', 'stage'])->where('admin_id', $adminId)
            ->where('spreadsheet_id', $spreadsheetId)->where('sheet_tab', $tab)->first();

        return ['sheet_import' => $sheet ? $this->sheetRow($sheet) : null, 'first_sync' => $data['result'] ?? null];
    }

    public function syncSheetImport(User $admin, array $args): array
    {
        $sheet = $this->ownedSheetImport($admin, $args);
        $data  = $this->runJson($admin, fn () => app(GoogleDriveController::class)->syncNow($sheet), 'The sync failed.');

        return ['sheet_import_id' => $sheet->id, 'result' => $data['result'] ?? null, 'last_synced_at' => $sheet->fresh()->last_synced_at?->toDateTimeString()];
    }

    /** The web button toggles; this sets the status asked for, so a repeat call is harmless. */
    public function setSheetImportStatus(User $admin, array $args): array
    {
        $sheet  = $this->ownedSheetImport($admin, $args);
        $status = $args['status'] ?? null;
        if (!in_array($status, ['active', 'paused'], true)) {
            throw new McpToolException('status must be active or paused.');
        }

        if ($sheet->status !== $status) {
            $this->runJson($admin, fn () => app(GoogleDriveController::class)->toggleSheet($sheet), 'Could not change the sheet\'s status.');
        }

        return ['sheet_import_id' => $sheet->id, 'status' => $sheet->fresh()->status];
    }

    public function deleteSheetImport(User $admin, array $args): array
    {
        $sheet = $this->ownedSheetImport($admin, $args);
        $this->runJson($admin, fn () => app(GoogleDriveController::class)->destroySheet($sheet), 'Could not disconnect the sheet.');

        return ['deleted_sheet_import_id' => $sheet->id, 'spreadsheet_name' => $sheet->spreadsheet_name];
    }

    public function disconnectDrive(User $admin, array $args): array
    {
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: this revokes Google Drive access and removes every connected sheet. Reconnecting needs the browser.');
        }
        $connection = $this->driveConnection($admin);
        $sheets     = GoogleSheetImport::where('admin_id', $this->adminIdOf($admin))->count();

        $this->runJson($admin, fn () => app(GoogleDriveController::class)->disconnect(), 'Could not disconnect Google Drive.');

        return ['disconnected' => $connection->google_email, 'sheets_removed' => $sheets];
    }

    private function sheetPreview(User $admin, string $spreadsheetId, string $tab): array
    {
        $request = Request::create("/contacts/google-drive/sheets/{$spreadsheetId}/preview", 'GET', ['tab' => $tab]);

        return $this->runJson($admin, fn () => app(GoogleDriveController::class)->preview($request, $spreadsheetId), 'Could not read that sheet tab.');
    }

    private function sheetRow(GoogleSheetImport $s): array
    {
        return [
            'id'               => $s->id,
            'spreadsheet_id'   => $s->spreadsheet_id,
            'spreadsheet_name' => $s->spreadsheet_name,
            'sheet_tab'        => $s->sheet_tab,
            'status'           => $s->status,
            'column_mapping'   => (object) ($s->column_mapping ?? []),
            'on_duplicate'     => $s->on_duplicate,
            'tags'             => $s->tags ?? [],
            'lead_pipeline'    => $s->create_lead && $s->pipeline ? ['id' => $s->pipeline->id, 'name' => $s->pipeline->name] : null,
            'lead_stage'       => $s->create_lead && $s->stage ? ['id' => $s->stage->id, 'name' => $s->stage->name] : null,
            'last_synced_row'  => $s->last_synced_row,
            'last_synced_at'   => $s->last_synced_at?->toDateTimeString(),
            'last_sync_result' => $s->last_sync_result,
        ];
    }

    private function driveConnection(User $admin): GoogleDriveConnection
    {
        return GoogleDriveConnection::where('admin_id', $this->adminIdOf($admin))->first()
            ?? throw new McpToolException('Google Drive is not connected. Connect it from List → Contacts → Google Sheets Import in the browser; the OAuth step cannot run over MCP.');
    }

    private function ownedSheetImport(User $admin, array $args): GoogleSheetImport
    {
        $id = (int) ($args['sheet_import_id'] ?? 0);

        return GoogleSheetImport::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Sheet import {$id} was not found for this tenant. Use list_google_sheet_imports.");
    }

    /** It ends up in a URL path, so only the characters a Sheets id uses. */
    private function spreadsheetId(mixed $id): string
    {
        $id = trim((string) $id);
        if (!preg_match('/^[A-Za-z0-9_-]{10,200}$/', $id)) {
            throw new McpToolException('spreadsheet_id must be the id from the sheet\'s URL (docs.google.com/spreadsheets/d/<id>/...).');
        }

        return $id;
    }

    // --- Shared helpers (also used by DataSourceTools)

    public function ownedContact(int $adminId, mixed $id): Contact
    {
        return Contact::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("Contact {$id} was not found for this tenant. Use list_contacts or find_contact.");
    }

    /**
     * A bulk action's contact ids, every one checked against the tenant (the
     * web endpoints silently skip foreign ids; a caller should hear about them).
     *
     * @return array<int, int>
     */
    public function ownedContactIds(int $adminId, mixed $ids, int $max): array
    {
        if (!is_array($ids) || $ids === []) {
            throw new McpToolException('contact_ids must be a non-empty array of contact ids.');
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (count($ids) > $max) {
            throw new McpToolException("At most {$max} contact ids per call.");
        }

        $missing = array_diff($ids, Contact::where('admin_id', $adminId)->whereIn('id', $ids)->pluck('id')->all());
        if ($missing) {
            throw new McpToolException('Contact(s) ' . implode(', ', $missing) . ' were not found for this tenant.');
        }

        return $ids;
    }

    public function assertConfirmed(array $args, int $count, string $verb): void
    {
        if ($count > self::CONFIRM_OVER && ($args['confirm'] ?? false) !== true) {
            throw new McpToolException("This would {$verb} {$count} contacts. Pass confirm: true to go ahead.");
        }
    }

    public function ownedDsPipeline(int $adminId, mixed $id, string $field = 'ds_pipeline_id'): DataSourcePipeline
    {
        return DataSourcePipeline::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("{$field} {$id} is not a data-source pipeline on this tenant. Use list_pipelines (data_sources).");
    }

    public function ownedDsStage(int $adminId, mixed $id, string $field = 'stage_id'): DataSourceStage
    {
        return DataSourceStage::whereHas('pipeline', fn ($q) => $q->where('admin_id', $adminId))->find((int) $id)
            ?? throw new McpToolException("{$field} {$id} is not a data-source stage on this tenant. Use list_datasource_contacts or list_pipelines (data_sources).");
    }

    /**
     * Page a query: [rows, {total, page, limit}].
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array{total: int, page: int, limit: int}}
     */
    public function page(Builder $query, array $args, int $max = 100): array
    {
        $limit = max(1, min($max, (int) ($args['limit'] ?? 25)));
        $page  = max(1, (int) ($args['page'] ?? 1));
        $total = (clone $query)->count();

        return [$query->forPage($page, $limit)->get(), ['total' => $total, 'page' => $page, 'limit' => $limit]];
    }

    /**
     * Run a web action that answers JSON and turn its failure — an error status,
     * success: false, or an abort() — into a tool error.
     */
    public function runJson(User $admin, \Closure $action, string $fallback): array
    {
        try {
            $response = $this->actingAs($admin, $action);
        } catch (HttpExceptionInterface $e) {
            throw new McpToolException($this->httpError($e->getStatusCode(), $e->getMessage(), $fallback));
        } catch (AuthorizationException) {
            throw new McpToolException("{$fallback} The tenant admin account does not have permission for it.");
        }

        $data = json_decode($response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || (array_key_exists('success', $data) && !$data['success'])) {
            throw new McpToolException($this->httpError($response->getStatusCode(), (string) ($data['message'] ?? ''), $fallback));
        }

        return $data;
    }

    /**
     * Run a web action that answers with a redirect. The controllers catch
     * their own failures and flash them as "error", so that is what decides.
     */
    private function runRedirect(User $admin, \Closure $action, string $fallback): void
    {
        $session = session();
        $session->forget(['error', 'success']);

        try {
            $this->actingAs($admin, $action);
        } catch (HttpExceptionInterface $e) {
            throw new McpToolException($this->httpError($e->getStatusCode(), $e->getMessage(), $fallback));
        }

        $error = $session->get('error');
        $session->forget(['error', 'success', '_old_input']);
        if ($error) {
            throw new McpToolException((string) $error);
        }
    }

    private function httpError(int $status, string $message, string $fallback): string
    {
        if ($status === 403) {
            return "{$fallback} The tenant admin account does not have permission for it.";
        }

        return $message !== '' && $message !== 'Unauthorized' ? $message : $fallback;
    }

    private function ownedBatch(int $adminId, mixed $id): ContactImportBatch
    {
        return ContactImportBatch::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("Import {$id} was not found for this tenant. Use list_contact_imports.");
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function assertOwned(string $model, int $adminId, mixed $id, string $field, string $tool): void
    {
        if (!$model::where('admin_id', $adminId)->whereKey((int) $id)->exists()) {
            throw new McpToolException("{$field} {$id} was not found for this tenant. Use {$tool}.");
        }
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
