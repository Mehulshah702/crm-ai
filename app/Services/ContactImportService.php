<?php

namespace App\Services;

use App\Jobs\RunLeadStageAutomation;
use App\Models\Branding;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\ContactImportBatch;
use App\Models\ContactType;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Source;
use App\Models\Tag;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports contacts from an uploaded .csv/.xlsx sheet and undoes an import in
 * one step.
 *
 * The sheet only has to carry Full Name and Phone; everything else the contact
 * form holds is picked up when the column is there — the address block, the
 * dropdown fields (Contact Type, Source, Transport, Branding), a note, repeated
 * phone/email columns with their Work/Personal/Other type, and one company with
 * its own address, GST, website and contact details.
 *
 * Every created contact is stamped with its ContactImportBatch id, so "Revert
 * Last Import" can remove exactly what the sheet added and nothing else. The
 * note, companies and phone/email rows go with it through the foreign keys.
 */
class ContactImportService
{
    /** Only the first N rejected rows are stored/shown; the count still reflects all of them. */
    private const MAX_REPORTED_ISSUES = 50;

    /**
     * Header aliases for the columns a contact holds once, keyed by the
     * normalised header text (lowercase, letters and digits only). Sheets in the
     * wild use any of these spellings.
     */
    private const HEADER_ALIASES = [
        'name' => ['fullname', 'name', 'contactname', 'customername', 'personname', 'clientname', 'partyname'],
        'contact_type' => ['contacttype', 'contacttypename', 'type', 'category'],
        'source' => ['source', 'sourcename', 'leadsource', 'datasource', 'enquirysource'],
        'transport' => ['transport', 'transportname', 'transporter', 'courier', 'couriername'],
        'destination' => ['destination', 'transportdestination', 'deliverylocation', 'dropdestination', 'branch'],
        'branding' => ['branding', 'brandings', 'brandingname', 'brand', 'brands'],
        'address' => ['address', 'fulladdress', 'streetaddress', 'addressline', 'billingaddress'],
        'city' => ['city', 'cityname', 'town'],
        'taluka' => ['taluka', 'taluk', 'tehsil', 'tahsil'],
        'district' => ['district', 'dist', 'districtname'],
        'state' => ['state', 'statename', 'province', 'region'],
        'country' => ['country', 'countryname', 'nation'],
        'zip_code' => ['zipcode', 'zip', 'pincode', 'pin', 'postalcode', 'postcode'],
        'pan_no' => ['panno', 'pan', 'pannumber', 'pancard', 'pancardno', 'pancardnumber'],
        'adhaar_no' => ['aadhaarno', 'aadharno', 'adhaarno', 'adharno', 'aadhaar', 'aadhar', 'adhaar', 'adhar', 'aadhaarnumber', 'aadharnumber', 'aadhaarcard', 'uid', 'uidno'],
        'note' => ['note', 'notes', 'remark', 'remarks', 'comment', 'comments', 'description'],
    ];

    /**
     * Columns copied straight onto the contact, with the limit of the column
     * they land in so an over-long cell is trimmed rather than rejected.
     */
    private const TEXT_FIELDS = [
        'pan_no' => 20,
        'adhaar_no' => 20,
        'address' => 255,
        'city' => 255,
        'taluka' => 255,
        'district' => 255,
        'state' => 255,
        'country' => 255,
        'zip_code' => 20,
        'destination' => 255,
    ];

    /**
     * Columns that point at one of the tenant's master lists. The sheet carries
     * the name, so the value is matched case-insensitively inside the tenant and
     * created when it is not there yet — "VRL Logistics" from an export lands on
     * the very transport the contact form offers, instead of being dropped.
     *
     * @var array<string, array{model: class-string, column: string}>
     */
    private const LOOKUP_FIELDS = [
        'contact_type' => ['model' => ContactType::class, 'column' => 'contact_type_id'],
        'source' => ['model' => Source::class, 'column' => 'source_id'],
        'transport' => ['model' => Transport::class, 'column' => 'transport_id'],
    ];

    /** Header aliases for the repeatable Phone / Email columns. */
    private const DETAIL_ALIASES = [
        'phone' => ['phone', 'phoneno', 'phonenumber', 'mobile', 'mobileno', 'mobilenumber', 'contactno', 'contactnumber', 'whatsappnumber', 'whatsappno', 'number', 'telephone', 'landline'],
        'email' => ['email', 'emailaddress', 'emailid', 'mail', 'mailid'],
    ];

    /** "Phone Type" / "Email 2 Type" columns, which name the type per slot. */
    private const DETAIL_TYPE_ALIASES = [
        'phone' => ['phonetype', 'typeofphone', 'phonelabel', 'mobiletype', 'numbertype'],
        'email' => ['emailtype', 'typeofemail', 'emaillabel'],
    ];

    /**
     * Words a header can carry to say what kind of number/address it is —
     * "Work Phone", "Phone (Personal)" — and the enum value they map to. Both
     * the phone and the email table only accept these three.
     */
    private const DETAIL_TYPES = [
        'work' => 'Work',
        'office' => 'Work',
        'business' => 'Work',
        'company' => 'Work',
        'personal' => 'Personal',
        'home' => 'Personal',
        'primary' => 'Personal',
        'other' => 'Other',
        'alternate' => 'Other',
        'alternative' => 'Other',
        'alt' => 'Other',
        'secondary' => 'Other',
        'additional' => 'Other',
    ];

    /**
     * The company block. One company per row — the contact form allows several,
     * but a sheet realistically carries one, so the columns stay readable.
     */
    private const COMPANY_ALIASES = [
        'name' => ['companyname', 'company', 'firm', 'firmname', 'organisation', 'organization', 'organisationname', 'businessname'],
        'position' => ['position', 'designation', 'jobtitle', 'companyposition', 'jobrole'],
        'address' => ['companyaddress', 'officeaddress', 'firmaddress'],
        'city' => ['companycity', 'officecity'],
        'state' => ['companystate', 'officestate'],
        'country' => ['companycountry', 'officecountry'],
        'zip_code' => ['companyzipcode', 'companyzip', 'companypincode', 'companypostalcode'],
        'gst_no' => ['companygstno', 'companygst', 'gstno', 'gst', 'gstin', 'gstnumber'],
        'website' => ['companywebsite', 'website', 'companyurl', 'companysite', 'webaddress'],
        'email' => ['companyemail', 'companyemailaddress', 'companymail', 'officeemail'],
        'phone' => ['companyphone', 'companyphoneno', 'companymobile', 'companycontactno', 'companynumber', 'officephone'],
    ];

    /** Company text columns and the limit each one is stored with. */
    private const COMPANY_TEXT_FIELDS = [
        'name' => 255,
        'address' => 255,
        'city' => 255,
        'state' => 255,
        'country' => 255,
        'zip_code' => 20,
        'gst_no' => 50,
        'website' => 255,
        'position' => 255,
    ];

    /** The note column is longText, but the note form caps a note at this. */
    private const MAX_NOTE_LENGTH = 5000;

    /** What to do with a row whose phone already belongs to a contact. */
    public const ON_DUPLICATE_SKIP = 'skip';

    public const ON_DUPLICATE_UPDATE = 'update';

    public const ON_DUPLICATE_CREATE = 'create';

    /**
     * The mapping step's full field list, grouped the way the contact form
     * itself is laid out. "key" is what the mapping step posts back for a
     * column — mapFromSelection() only accepts keys from this list.
     *
     * @var array<string, array<int, array{key: string, label: string, required?: bool}>>
     */
    private const TARGET_FIELD_GROUPS = [
        'Contact' => [
            ['key' => 'name', 'label' => 'Full Name', 'required' => true],
            ['key' => 'contact_type', 'label' => 'Contact Type'],
            ['key' => 'source', 'label' => 'Source'],
            ['key' => 'transport', 'label' => 'Transport'],
            ['key' => 'destination', 'label' => 'Destination'],
            ['key' => 'branding', 'label' => 'Branding'],
            ['key' => 'pan_no', 'label' => 'PAN No'],
            ['key' => 'adhaar_no', 'label' => 'Aadhaar No'],
            ['key' => 'note', 'label' => 'Note'],
        ],
        'Phone numbers' => [
            ['key' => 'phone_1', 'label' => 'Phone', 'required' => true],
            ['key' => 'phone_1_type', 'label' => 'Phone Type'],
            ['key' => 'phone_2', 'label' => 'Phone 2'],
            ['key' => 'phone_2_type', 'label' => 'Phone 2 Type'],
            ['key' => 'phone_3', 'label' => 'Phone 3'],
            ['key' => 'phone_3_type', 'label' => 'Phone 3 Type'],
        ],
        'Email addresses' => [
            ['key' => 'email_1', 'label' => 'Email'],
            ['key' => 'email_1_type', 'label' => 'Email Type'],
            ['key' => 'email_2', 'label' => 'Email 2'],
            ['key' => 'email_2_type', 'label' => 'Email 2 Type'],
        ],
        'Address' => [
            ['key' => 'address', 'label' => 'Address'],
            ['key' => 'city', 'label' => 'City'],
            ['key' => 'taluka', 'label' => 'Taluka'],
            ['key' => 'district', 'label' => 'District'],
            ['key' => 'state', 'label' => 'State'],
            ['key' => 'country', 'label' => 'Country'],
            ['key' => 'zip_code', 'label' => 'Zip Code'],
        ],
        'Company' => [
            ['key' => 'company_name', 'label' => 'Company Name'],
            ['key' => 'company_position', 'label' => 'Position'],
            ['key' => 'company_phone', 'label' => 'Company Phone'],
            ['key' => 'company_email', 'label' => 'Company Email'],
            ['key' => 'company_address', 'label' => 'Company Address'],
            ['key' => 'company_city', 'label' => 'Company City'],
            ['key' => 'company_state', 'label' => 'Company State'],
            ['key' => 'company_country', 'label' => 'Company Country'],
            ['key' => 'company_zip_code', 'label' => 'Company Zip Code'],
            ['key' => 'company_gst_no', 'label' => 'Company GST No'],
            ['key' => 'company_website', 'label' => 'Company Website'],
        ],
    ];

    public function __construct(private SpreadsheetReader $reader) {}

    /**
     * The field list the mapping step renders its per-column dropdown from.
     *
     * @return array<string, array<int, array{key: string, label: string, required?: bool}>>
     */
    public function targetFieldGroups(): array
    {
        return self::TARGET_FIELD_GROUPS;
    }

    /**
     * Read just enough of the sheet for the mapping step: its header labels, a
     * few sample rows, and a best guess at what each column is — the same
     * detection import() used to apply blind, now shown to the user to
     * confirm or correct before anything is written.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>, suggestions: array<int, string>}
     */
    public function preview(string $path, string $extension): array
    {
        $rows = $this->reader->read($path, $extension);

        if ($rows === []) {
            throw new RuntimeException('The file has no rows. Download the sample file to see the expected format.');
        }

        $header = array_shift($rows);

        return $this->previewFromRows($header, array_slice($rows, 0, 5));
    }

    /**
     * The mapping step's shape for any header + a few sample data rows,
     * whatever they came from — an uploaded file's own header/data split
     * (see preview()), or a Google Sheet's header row and first few rows.
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, string>>  $sampleRows
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>, suggestions: array<int, string>}
     */
    public function previewFromRows(array $header, array $sampleRows): array
    {
        return [
            'headers' => array_map(fn ($label) => (string) $label, $header),
            'rows' => $sampleRows,
            'suggestions' => $this->flattenMap($this->detectColumns($header)),
        ];
    }

    /**
     * Parse the sheet and create the contacts.
     *
     * @param  array<int|string, string>  $columnMapping  header index => target field key, from the mapping step
     * @param  string  $onDuplicate  what a row whose phone already exists does:
     *                               skip it, fill in the contact it matches, or
     *                               create a second contact anyway
     * @param  array<int, string>  $tags  tag names to attach to every contact this
     *                                    file creates or updates, so the batch can be
     *                                    found again later ("Trade Show 2026",
     *                                    "Website Leads") — created if they are new
     * @param  int|null  $datasourceStageId  see importRows()
     * @return array{batch: ContactImportBatch|null, total: int, imported: int, updated: int, skipped: int, issues: array<int, array{row: int, reason: string}>, created_lists: array<string, int>}
     */
    public function import(string $path, string $extension, string $fileName, User $user, array $columnMapping, string $onDuplicate = self::ON_DUPLICATE_SKIP, array $tags = [], ?int $leadPipelineId = null, ?int $leadStageId = null, ?int $datasourceStageId = null): array
    {
        $rows = $this->reader->read($path, $extension);

        if (count($rows) < 2) {
            throw new RuntimeException('The file has no data rows. Download the sample file to see the expected format.');
        }

        array_shift($rows); // header row — the mapping step already read it

        return $this->importRows($rows, $fileName, $user, $columnMapping, $onDuplicate, $tags, $leadPipelineId, $leadStageId, $datasourceStageId);
    }

    /**
     * Parse already-split data rows and create the contacts — the shared core
     * of import() (an uploaded file) and a Google Sheet auto-sync, which reads
     * its rows straight from the Sheets API instead of a file on disk.
     *
     * @param  array<int, array<int, string>>  $rows  data rows only, no header row
     * @param  string  $fileName  shown as the batch's "file" in the import history
     * @param  array<int|string, string>  $columnMapping  header index => target field key, from the mapping step
     * @param  string  $onDuplicate  what a row whose phone already exists does:
     *                               skip it, fill in the contact it matches, or
     *                               create a second contact anyway
     * @param  array<int, string>  $tags  tag names to attach to every contact this
     *                                    run creates or updates, so the batch can be
     *                                    found again later ("Trade Show 2026",
     *                                    "Website Leads") — created if they are new
     * @param  int|null  $leadPipelineId  when given (with $leadStageId), a Lead is
     *                                    created in this pipeline/stage for every
     *                                    contact this run *creates* — the same
     *                                    effect as the Add Contact form's optional
     *                                    "Lead Information" block, applied per row.
     *                                    Matched/updated rows never get a second lead.
     * @param  int|null  $datasourceStageId  when given, every contact this run creates
     *                                       lands in this Data Source stage (the Data
     *                                       Source page's import). A matched contact is
     *                                       only placed there when it is in no stage yet —
     *                                       the same fill-the-blanks rule as its other
     *                                       fields. The stage's automation rules are not
     *                                       run for imported contacts.
     * @return array{batch: ContactImportBatch|null, total: int, imported: int, updated: int, skipped: int, issues: array<int, array{row: int, reason: string}>, created_lists: array<string, int>}
     */
    public function importRows(array $rows, string $fileName, User $user, array $columnMapping, string $onDuplicate = self::ON_DUPLICATE_SKIP, array $tags = [], ?int $leadPipelineId = null, ?int $leadStageId = null, ?int $datasourceStageId = null): array
    {
        // Bulk gate: an import is one bulk batch (a sheet sync or bulk action that calls this keeps its own).
        if (! \App\BulkGate\Origin::isBulk()) {
            $args = func_get_args();

            return \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::IMPORT, fn () => $this->importRows(...$args));
        }

        $map = $this->mapFromSelection($columnMapping);

        $adminId = $user->admin_id ?? $user->id;
        $issues = [];
        $total = 0;
        $seen = [];   // phones seen earlier in this same run

        // phone => id of the contact that already holds it. Not needed when every
        // row is meant to become a new contact.
        $existing = $onDuplicate === self::ON_DUPLICATE_CREATE ? [] : $this->existingPhones($adminId);

        $parsed = [];
        foreach ($rows as $i => $row) {
            $lineNo = $i + 2; // +1 for the header, +1 because spreadsheets are 1-based

            // Only the columns we recognised matter; anything else in the sheet
            // (Created By, Created At, notes of the day) is ignored.
            $values = [];
            foreach ($map['fields'] as $field => $index) {
                $values[$field] = $this->cell($row, $index);
            }
            foreach ($map['company'] as $field => $index) {
                $values['company.'.$field] = $this->cell($row, $index);
            }
            foreach (array_merge($map['phones'], $map['emails']) as $slot) {
                $values[] = $this->cell($row, $slot['index']);
            }

            if (implode('', $values) === '') {
                continue; // fully blank line — not counted as a row at all
            }
            $total++;

            $name = $values['name'] ?? '';
            if ($name === '') {
                $issues[] = ['row' => $lineNo, 'reason' => 'Full Name is empty'];

                continue;
            }

            // Every Phone column, and every number inside each of them: the first
            // one is the contact's identity (and the duplicate key), the rest ride
            // along with whatever type their column names.
            $phones = $this->collectPhones($row, $map['phones']);
            $phone = $phones[0]['phone'] ?? null;

            // The contact this row belongs to when its number is already on file.
            $updateId = null;

            if ($phone !== null) {
                if (isset($seen[$phone])) {
                    $issues[] = ['row' => $lineNo, 'reason' => 'Duplicate of row '.$seen[$phone].' in this file ('.$phone.')'];

                    continue;
                }
                if (isset($existing[$phone])) {
                    if ($onDuplicate === self::ON_DUPLICATE_SKIP) {
                        $issues[] = ['row' => $lineNo, 'reason' => 'A contact with phone '.$phone.' already exists'];

                        continue;
                    }
                    if ($onDuplicate === self::ON_DUPLICATE_UPDATE) {
                        $updateId = $existing[$phone];
                    }
                }
                $seen[$phone] = $lineNo;
            }

            $emails = $this->collectEmails($row, $map['emails']);
            if ($emails === false) {
                $issues[] = ['row' => $lineNo, 'reason' => 'Email is not a valid address'];

                continue;
            }

            // Blank cells are left out rather than written as null, so a sheet
            // without a Country column still gets the column's "India" default.
            $fields = [];
            foreach (self::TEXT_FIELDS as $column => $maxLength) {
                $value = $this->squash($values[$column] ?? '');
                if ($value !== '' && $value !== '-') {
                    $fields[$column] = $this->limit($value, $maxLength);
                }
            }

            $lookups = [];
            foreach (array_keys(self::LOOKUP_FIELDS) as $field) {
                $lookups[$field] = $this->squash($values[$field] ?? '');
            }

            // Line breaks are what makes a note readable, so it is not squashed.
            $note = trim($values['note'] ?? '');

            $parsed[] = [
                'update_id' => $updateId,
                'name' => $this->limit($name, 255),
                'phones' => $phones,
                'emails' => $emails,
                'fields' => $fields,
                'lookups' => $lookups,
                'brandings' => $this->splitList($values['branding'] ?? ''),
                'note' => $note === '' ? null : $this->limit($note, self::MAX_NOTE_LENGTH),
                'company' => $this->collectCompany($values),
            ];
        }

        if ($parsed === []) {
            return [
                'batch' => null,
                'total' => $total,
                'imported' => 0,
                'updated' => 0,
                'skipped' => count($issues),
                'issues' => array_slice($issues, 0, self::MAX_REPORTED_ISSUES),
                'created_lists' => [],
            ];
        }

        $toCreate = count(array_filter($parsed, fn ($row) => $row['update_id'] === null));
        $toUpdate = count($parsed) - $toCreate;

        // Master-list names already in use by this tenant, so the rows below reuse
        // them instead of adding a second "INDIAMART".
        $index = ['branding' => $this->lookupIndex(Branding::class, $adminId), 'tag' => $this->lookupIndex(Tag::class, $adminId)];
        foreach (self::LOOKUP_FIELDS as $field => $meta) {
            $index[$field] = $this->lookupIndex($meta['model'], $adminId);
        }
        $created = array_fill_keys(array_keys($index), 0);

        $batch = DB::transaction(function () use ($parsed, $issues, $total, $toCreate, $toUpdate, $user, $adminId, $fileName, $tags, $leadPipelineId, $leadStageId, $datasourceStageId, &$index, &$created) {
            $batch = ContactImportBatch::create([
                'admin_id' => $adminId,
                'created_by' => $user->id,
                'datasource_stage_id' => $datasourceStageId,
                'file_name' => $fileName,
                'total_rows' => $total,
                'imported_count' => $toCreate,
                'updated_count' => $toUpdate,
                'skipped_count' => count($issues),
                'issues' => array_slice($issues, 0, self::MAX_REPORTED_ISSUES),
                'status' => 'completed',
            ] + (self::hasBulkBatchColumn() ? ['bulk_batch_id' => \App\BulkGate\Origin::bulkBatchId()] : []));

            // The same tags apply to every row, so they are resolved once —
            // not per row like Branding, which the sheet can vary per contact.
            $tagIds = [];
            foreach ($tags as $tagName) {
                $tagId = $this->resolveLookup(Tag::class, $tagName, $adminId, $user->id, $index['tag'], $created['tag']);
                if ($tagId !== null) {
                    $tagIds[] = $tagId;
                }
            }

            $changed = 0;

            foreach ($parsed as $rowData) {
                $lookupIds = [];
                foreach (self::LOOKUP_FIELDS as $field => $meta) {
                    $lookupIds[$meta['column']] = $this->resolveLookup(
                        $meta['model'], $rowData['lookups'][$field], $adminId, $user->id, $index[$field], $created[$field]
                    );
                }
                // Rides with the lookups so fillExisting() only sets it on a
                // matched contact that is not in any data-source stage yet.
                if ($datasourceStageId !== null) {
                    $lookupIds['datasource_stage_id'] = $datasourceStageId;
                }

                $rowChanged = false;
                $isNew = $rowData['update_id'] === null;

                $contact = $isNew
                    ? Contact::create($rowData['fields'] + $lookupIds + [
                        'name' => $rowData['name'],
                        'admin_id' => $adminId,
                        'created_by' => $user->id,
                        'import_batch_id' => $batch->id,
                    ])
                    : $this->fillExisting($rowData['update_id'], $rowData['fields'], $lookupIds, $rowChanged);

                if ($contact === null) {
                    continue; // the contact went away between reading and writing
                }

                $this->attachDetails($contact, $rowData, $user->id, $index['branding'], $created['branding'], $adminId, $rowChanged, $tagIds);

                if ($isNew && $leadPipelineId !== null && $leadStageId !== null) {
                    $this->createLeadForImport($contact, $leadPipelineId, $leadStageId, $adminId, $user->id);
                }

                // A matched row that had nothing new to add is not an update —
                // re-running the same sheet should report zero, not the row count.
                if ($rowData['update_id'] !== null && $rowChanged) {
                    $changed++;
                }
            }

            $batch->update(['updated_count' => $changed]);

            return $batch;
        });

        return [
            'batch' => $batch,
            'total' => $total,
            'imported' => $toCreate,
            'updated' => $batch->updated_count,
            'skipped' => count($issues),
            'issues' => array_slice($issues, 0, self::MAX_REPORTED_ISSUES),
            'created_lists' => array_filter($created),
        ];
    }

    /**
     * Fill an existing contact from the sheet without overwriting anything: only
     * the fields that are still empty are written, so an import can complete a
     * thin contact but never quietly replace what someone typed.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, int|null>  $lookupIds
     */
    private function fillExisting(int $contactId, array $fields, array $lookupIds, bool &$changed): ?Contact
    {
        $contact = Contact::find($contactId);
        if ($contact === null) {
            return null;
        }

        $fill = [];
        foreach ($fields + $lookupIds as $column => $value) {
            if ($value !== null && $value !== '' && ($contact->{$column} === null || $contact->{$column} === '')) {
                $fill[$column] = $value;
            }
        }

        if ($fill !== []) {
            $contact->update($fill);
            $changed = true;
        }

        return $contact;
    }

    /**
     * The rows that hang off a contact — phones, emails, brandings, the note and
     * the company. Everything is added only when it is not already there, so a
     * sheet can be re-imported over the same contacts without piling up copies.
     *
     * @param  array<string, int>  $brandingIndex
     * @param  array<int, int>  $tagIds  the batch's tags (see import()), already resolved to ids
     */
    private function attachDetails(Contact $contact, array $rowData, int $userId, array &$brandingIndex, int &$createdBrandings, int $adminId, bool &$changed, array $tagIds = []): void
    {
        $havePhones = $contact->wasRecentlyCreated ? [] : $contact->phones()->pluck('phone')
            ->map(fn ($phone) => $this->normalisePhone((string) $phone))->filter()->flip()->all();

        foreach ($rowData['phones'] as $entry) {
            if (! isset($havePhones[$entry['phone']])) {
                $contact->phones()->create($entry);
                $changed = true;
            }
        }

        $haveEmails = $contact->wasRecentlyCreated ? [] : $contact->emails()->pluck('email')
            ->map(fn ($email) => mb_strtolower(trim((string) $email)))->flip()->all();

        foreach ($rowData['emails'] as $entry) {
            if (! isset($haveEmails[$entry['email']])) {
                $contact->emails()->create($entry);
                $changed = true;
            }
        }

        if ($rowData['brandings'] !== []) {
            $brandingIds = [];
            foreach ($rowData['brandings'] as $brandingName) {
                $brandingIds[] = $this->resolveLookup(
                    Branding::class, $brandingName, $adminId, $userId, $brandingIndex, $createdBrandings
                );
            }
            // Never detaches: a branding set on the contact by hand stays put.
            $synced = $contact->brandings()->syncWithoutDetaching(array_filter($brandingIds));
            if ($synced['attached'] !== []) {
                $changed = true;
            }
        }

        if ($tagIds !== []) {
            // Never detaches: re-running the same file, or a contact tagged by
            // hand since, keeps every tag it already has.
            $synced = $contact->tags()->syncWithoutDetaching($tagIds);
            if ($synced['attached'] !== []) {
                $changed = true;
            }
        }

        if ($rowData['note'] !== null && ! $this->hasNote($contact, $rowData['note'])) {
            Notes::create([
                'contact_id' => $contact->id,
                'created_by' => $userId,
                'note' => $rowData['note'],
            ]);
            $changed = true;
        }

        if ($rowData['company'] !== null && ! $this->hasCompany($contact, $rowData['company']['name'])) {
            $this->createCompany($contact, $rowData['company']);
            $changed = true;
        }
    }

    /** One Lead per newly-imported contact, in the pipeline/stage the mapping step chose — same shape as the Add Contact form's own "Lead Information" block. */
    private function createLeadForImport(Contact $contact, int $pipelineId, int $stageId, int $adminId, int $userId): void
    {
        // Same mobile number / email already a lead in this project: no second lead.
        [$lead, $created] = \App\Services\LeadDuplicateGuard::createOrExisting([
            'contact_id' => $contact->id,
            'title' => $contact->name.' Lead',
            'pipeline_id' => $pipelineId,
            'stage_id' => $stageId,
            'status' => 'open',
            'priority' => 'medium',
            'admin_id' => $adminId,
        ]);
        if (! $created) {
            return;
        }

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => $userId,
            'action' => 'created',
            'description' => 'Lead created via import',
        ]);

        // Queued, and only once the import's transaction commits: the lead is
        // in the pipeline straight away and its messages follow from the queue,
        // instead of every row waiting on a WhatsApp / email call.
        RunLeadStageAutomation::dispatch($lead->id, $stageId)->afterCommit();
    }

    private function hasNote(Contact $contact, string $note): bool
    {
        return ! $contact->wasRecentlyCreated
            && Notes::where('contact_id', $contact->id)->where('note', $note)->exists();
    }

    private function hasCompany(Contact $contact, string $name): bool
    {
        return ! $contact->wasRecentlyCreated
            && $contact->companies()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
    }

    /**
     * Undo an import: hard-delete the contacts it created. Their phones, emails,
     * note and company rows follow through the foreign keys. Contacts that have
     * since been turned into a lead are kept, so a revert can never destroy work
     * done after the import.
     *
     * Master-list entries the import added (a new source, transport, …) stay —
     * they are shared settings, and other contacts may already use them.
     *
     * @return array{reverted: int, kept: int}
     */
    /** contact_import_batches.bulk_batch_id exists once the bulk gate migration has run. */
    private static function hasBulkBatchColumn(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('contact_import_batches', 'bulk_batch_id');
    }

    public function revert(ContactImportBatch $batch): array
    {
        if (! \App\BulkGate\Origin::isBulk()) {   // bulk gate: a revert is one bulk action
            return \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::BULK_ACTION, fn () => $this->revert($batch));
        }

        return DB::transaction(function () use ($batch) {
            $contacts = Contact::withTrashed()
                ->where('import_batch_id', $batch->id)
                ->withCount('leads')
                ->get();

            $reverted = 0;
            $kept = 0;

            foreach ($contacts as $contact) {
                if ($contact->leads_count > 0) {
                    $kept++;

                    continue;
                }

                $contact->allPhones()->delete();
                $contact->allEmails()->delete();
                $contact->brandings()->detach();
                $contact->tags()->detach();
                $contact->forceDelete();
                $reverted++;
            }

            $batch->update([
                'status' => 'reverted',
                'reverted_count' => $reverted,
                'reverted_at' => now(),
                'reverted_by' => auth()->id(),
            ]);

            return ['reverted' => $reverted, 'kept' => $kept];
        });
    }

    /**
     * Strip the label/country noise exported sheets carry and keep the plain
     * subscriber number: "p:+919993332224" → "9993332224".
     *
     * Returns null when nothing usable is left.
     */
    public function normalisePhone(string $raw): ?string
    {
        return $this->normalisePhones($raw)[0] ?? null;
    }

    /**
     * Every usable number in one cell, in the order they were written —
     * "6354731058, 9924473394" is two phones on the same contact.
     *
     * @return array<int, string>
     */
    public function normalisePhones(string $raw): array
    {
        $value = trim($raw);
        if ($value === '') {
            return [];
        }

        $phones = [];
        foreach (preg_split('/[,;\/|]| or /i', $value) as $part) {
            // Drop a leading channel label such as "p:", "m:", "w:", "tel:".
            $part = preg_replace('/^\s*[a-z]{1,4}\s*:\s*/i', '', $part);

            $digits = preg_replace('/\D+/', '', (string) $part);
            if ($digits === '') {
                continue;
            }

            $digits = ltrim($digits, '0');          // 0091..., 09993... → 91..., 9993...
            if (str_starts_with($digits, '91') && strlen($digits) === 12) {
                $digits = substr($digits, 2);       // +91 country code
            }

            // Below 7 digits it is an extension or junk, above 15 it breaks E.164.
            $length = strlen($digits);
            if ($length < 7 || $length > 15) {
                continue;
            }

            $phones[$digits] = $digits;             // keyed, so a repeat in one cell collapses
        }

        return array_values($phones);
    }

    /**
     * Every address in one cell, since sheets hold "a@b.com, c@d.com" too.
     *
     * @return array<int, string>|false false when the cell holds something that
     *                                  is not an address, so the row is reported
     *                                  rather than silently losing the email
     */
    private function normaliseEmails(string $raw)
    {
        $value = trim($raw);
        if ($value === '' || $value === '-') {
            return [];
        }

        $emails = [];
        foreach (preg_split('/[,;\s]+/', $value) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (! filter_var($part, FILTER_VALIDATE_EMAIL)) {
                return false;
            }
            $part = strtolower($part);
            $emails[$part] = $part;
        }

        return array_values($emails);
    }

    /**
     * The phone rows for one sheet row: each Phone column, each number inside it,
     * de-duplicated, with the type its column named — falling back to the
     * contact form's own defaults (first Personal, the rest Other).
     *
     * @param  array<int, array{index: int, type: ?string, type_index: ?int}>  $slots
     * @return array<int, array{phone: string, type: string}>
     */
    private function collectPhones(array $row, array $slots): array
    {
        $entries = [];
        $seen = [];

        foreach ($slots as $slot) {
            $type = $slot['type'] ?? $this->detailType($this->cell($row, $slot['type_index']));

            foreach ($this->normalisePhones($this->cell($row, $slot['index'])) as $phone) {
                if (isset($seen[$phone])) {
                    continue;
                }
                $seen[$phone] = true;
                $entries[] = ['phone' => $phone, 'type' => $type];
            }
        }

        return $this->applyDefaultTypes($entries);
    }

    /**
     * @param  array<int, array{index: int, type: ?string, type_index: ?int}>  $slots
     * @return array<int, array{email: string, type: string}>|false
     */
    private function collectEmails(array $row, array $slots)
    {
        $entries = [];
        $seen = [];

        foreach ($slots as $slot) {
            $emails = $this->normaliseEmails($this->cell($row, $slot['index']));
            if ($emails === false) {
                return false;
            }

            $type = $slot['type'] ?? $this->detailType($this->cell($row, $slot['type_index']));

            foreach ($emails as $email) {
                if (isset($seen[$email])) {
                    continue;
                }
                $seen[$email] = true;
                $entries[] = ['email' => $email, 'type' => $type];
            }
        }

        return $this->applyDefaultTypes($entries);
    }

    /**
     * Fill in the types no column named: the first row is the contact's own
     * number/address, the extras are Other — what the form does by hand.
     */
    private function applyDefaultTypes(array $entries): array
    {
        foreach ($entries as $position => $entry) {
            if ($entry['type'] === null) {
                $entries[$position]['type'] = $position === 0 ? 'Personal' : 'Other';
            }
        }

        return $entries;
    }

    /**
     * The company block of one row, or null when there is no company name to
     * hang it on — the contact form will not save a nameless company either.
     *
     * @return array<string, string>|null
     */
    private function collectCompany(array $values): ?array
    {
        $name = $this->squash($values['company.name'] ?? '');
        if ($name === '' || $name === '-') {
            return null;
        }

        $company = [];
        foreach (self::COMPANY_TEXT_FIELDS as $field => $maxLength) {
            $value = $this->squash($values['company.'.$field] ?? '');
            if ($value !== '' && $value !== '-') {
                $company[$field] = $this->limit($value, $maxLength);
            }
        }

        $emails = $this->normaliseEmails($values['company.email'] ?? '');
        if (is_array($emails) && $emails !== []) {
            $company['email'] = $emails[0];
        }

        $phones = $this->normalisePhones($values['company.phone'] ?? '');
        if ($phones !== []) {
            $company['phone'] = $phones[0];
        }

        return $company;
    }

    /**
     * Save the company under the contact. Its email/phone are stored the way the
     * contact form stores them — on the company, but stamped with the contact so
     * both sides of the panel can read them.
     *
     * @param  array<string, string>  $company
     */
    private function createCompany(Contact $contact, array $company): void
    {
        $record = $contact->companies()->create(
            array_intersect_key($company, self::COMPANY_TEXT_FIELDS)
        );

        if (isset($company['email'])) {
            $record->emails()->create([
                'email' => $company['email'],
                'contact_id' => $contact->id,
                'type' => 'Work',
            ]);
        }

        if (isset($company['phone'])) {
            $record->phones()->create([
                'phone' => $company['phone'],
                'contact_id' => $contact->id,
                'type' => 'Work',
            ]);
        }
    }

    /**
     * Guess what each column of the sheet's header row is — used only to
     * pre-fill the mapping step. The user's own column choices are what
     * import() actually acts on (see mapFromSelection()).
     *
     * @return array{fields: array<string, int>, phones: array<int, array{index: int, type: ?string, type_index: ?int}>, emails: array<int, array{index: int, type: ?string, type_index: ?int}>, company: array<string, int>}
     */
    private function detectColumns(array $header): array
    {
        $fields = [];
        $company = [];
        $slots = ['phone' => [], 'email' => []];
        $typeColumns = ['phone' => [], 'email' => []];

        foreach ($header as $index => $label) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower((string) $label));
            if ($key === '') {
                continue;
            }

            // "Phone 2", "Email 2 Type" — the digit says which slot it belongs to,
            // the rest of the label says what it is.
            $ordinal = preg_match('/\d/', $key, $digit) ? (int) $digit[0] : null;
            $bare = preg_replace('/\d+/', '', $key);

            // Company columns are checked first: "Company Email" is the company's,
            // not a second address for the contact.
            $companyField = $this->matchAlias($bare, self::COMPANY_ALIASES);
            if ($companyField !== null && ! isset($company[$companyField])) {
                $company[$companyField] = $index;

                continue;
            }

            $typeOf = $this->matchAlias($bare, self::DETAIL_TYPE_ALIASES);
            if ($typeOf !== null) {
                $typeColumns[$typeOf][$ordinal ?? count($typeColumns[$typeOf]) + 1] = $index;

                continue;
            }

            // A type word in the header itself wins over any Type column:
            // "Work Phone" needs no second column to say so.
            [$stripped, $type] = $this->splitTypeWord($bare);
            $detail = $this->matchAlias($stripped, self::DETAIL_ALIASES);
            if ($detail !== null) {
                $slots[$detail][] = [
                    'index' => $index,
                    'type' => $type,
                    'ordinal' => $ordinal ?? count($slots[$detail]) + 1,
                ];

                continue;
            }

            $field = $this->matchAlias($bare, self::HEADER_ALIASES);
            if ($field !== null && ! isset($fields[$field])) {
                $fields[$field] = $index;
            }
        }

        return [
            'fields' => $fields,
            'phones' => $this->attachTypeColumns($slots['phone'], $typeColumns['phone']),
            'emails' => $this->attachTypeColumns($slots['email'], $typeColumns['email']),
            'company' => $company,
        ];
    }

    /**
     * detectColumns()'s shape, flattened back to index => target key — the
     * form the mapping step speaks, so a well-known header ("Mobile No",
     * "Company GST") shows up pre-selected for the user to confirm.
     *
     * @return array<int, string>
     */
    private function flattenMap(array $map): array
    {
        $flat = [];

        foreach ($map['fields'] as $field => $index) {
            $flat[$index] = $field;
        }
        foreach ($map['company'] as $field => $index) {
            $flat[$index] = 'company_'.$field;
        }
        foreach ($map['phones'] as $ordinal => $slot) {
            $flat[$slot['index']] = 'phone_'.($ordinal + 1);
            if ($slot['type_index'] !== null) {
                $flat[$slot['type_index']] = 'phone_'.($ordinal + 1).'_type';
            }
        }
        foreach ($map['emails'] as $ordinal => $slot) {
            $flat[$slot['index']] = 'email_'.($ordinal + 1);
            if ($slot['type_index'] !== null) {
                $flat[$slot['type_index']] = 'email_'.($ordinal + 1).'_type';
            }
        }

        return $flat;
    }

    /**
     * Build the {fields, phones, emails, company} shape straight from the
     * column choices made in the mapping step — no header text is looked at,
     * so a sheet in any language or layout imports as long as its columns
     * are pointed at the right fields.
     *
     * @param  array<int|string, string>  $selection  header index => target field key
     * @return array{fields: array<string, int>, phones: array<int, array{index: int, type: ?string, type_index: ?int}>, emails: array<int, array{index: int, type: ?string, type_index: ?int}>, company: array<string, int>}
     */
    private function mapFromSelection(array $selection): array
    {
        $allowed = [];
        foreach (self::TARGET_FIELD_GROUPS as $group) {
            foreach ($group as $option) {
                $allowed[$option['key']] = true;
            }
        }

        $fields = [];
        $company = [];
        $phoneSlots = [];
        $phoneTypeSlots = [];
        $emailSlots = [];
        $emailTypeSlots = [];

        foreach ($selection as $index => $target) {
            if (! is_string($target) || $target === '' || ! isset($allowed[$target])) {
                continue; // "Don't import" and anything we don't recognise
            }
            $index = (int) $index;

            if (str_starts_with($target, 'company_')) {
                $company[substr($target, strlen('company_'))] = $index;
            } elseif (preg_match('/^phone_(\d+)_type$/', $target, $m)) {
                $phoneTypeSlots[(int) $m[1]] = $index;
            } elseif (preg_match('/^phone_(\d+)$/', $target, $m)) {
                $phoneSlots[(int) $m[1]] = $index;
            } elseif (preg_match('/^email_(\d+)_type$/', $target, $m)) {
                $emailTypeSlots[(int) $m[1]] = $index;
            } elseif (preg_match('/^email_(\d+)$/', $target, $m)) {
                $emailSlots[(int) $m[1]] = $index;
            } elseif (! isset($fields[$target])) {
                $fields[$target] = $index;
            }
        }

        if (! isset($fields['name'])) {
            throw new RuntimeException('Map a column to "Full Name" before importing.');
        }
        if ($phoneSlots === []) {
            throw new RuntimeException('Map a column to "Phone" before importing.');
        }

        ksort($phoneSlots);
        ksort($emailSlots);

        $phones = [];
        foreach ($phoneSlots as $ordinal => $index) {
            $phones[] = ['index' => $index, 'type' => null, 'type_index' => $phoneTypeSlots[$ordinal] ?? null];
        }

        $emails = [];
        foreach ($emailSlots as $ordinal => $index) {
            $emails[] = ['index' => $index, 'type' => null, 'type_index' => $emailTypeSlots[$ordinal] ?? null];
        }

        return [
            'fields' => $fields,
            'phones' => $phones,
            'emails' => $emails,
            'company' => $company,
        ];
    }

    /**
     * Pair each Phone/Email column with the Type column that shares its number,
     * so "Phone, Phone Type, Phone 2, Phone 2 Type" lines up either way round.
     *
     * @param  array<int, array{index: int, type: ?string, ordinal: int}>  $slots
     * @param  array<int, int>  $typeColumns  ordinal => header index
     * @return array<int, array{index: int, type: ?string, type_index: ?int}>
     */
    private function attachTypeColumns(array $slots, array $typeColumns): array
    {
        foreach ($slots as $position => $slot) {
            $slots[$position] = [
                'index' => $slot['index'],
                'type' => $slot['type'],
                'type_index' => $typeColumns[$slot['ordinal']] ?? null,
            ];
        }

        return $slots;
    }

    /**
     * Peel a leading/trailing type word off a header: "workphone" is a phone of
     * type Work, "phonepersonal" a personal one.
     *
     * @return array{0: string, 1: ?string} the header without the word, and the type
     */
    private function splitTypeWord(string $key): array
    {
        foreach (self::DETAIL_TYPES as $word => $type) {
            if (str_starts_with($key, $word) && strlen($key) > strlen($word)) {
                return [substr($key, strlen($word)), $type];
            }
            if (str_ends_with($key, $word) && strlen($key) > strlen($word)) {
                return [substr($key, 0, -strlen($word)), $type];
            }
        }

        return [$key, null];
    }

    /**
     * The Work/Personal/Other value of a Type cell. Both tables store an enum,
     * so anything we do not recognise becomes Other rather than an error.
     */
    private function detailType(string $raw): ?string
    {
        $value = preg_replace('/[^a-z]/', '', strtolower(trim($raw)));
        if ($value === '') {
            return null;
        }

        return self::DETAIL_TYPES[$value] ?? 'Other';
    }

    /**
     * The field whose alias list holds this header, if any.
     *
     * @param  array<string, array<int, string>>  $aliases
     */
    private function matchAlias(string $key, array $aliases): ?string
    {
        if ($key === '') {
            return null;
        }

        foreach ($aliases as $field => $spellings) {
            if (in_array($key, $spellings, true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Existing phone numbers for this admin as "number => contact id", normalised
     * the same way as the incoming rows so "+91 99253 06500" and "9925306500"
     * match. The oldest contact wins, which is the one a duplicate row belongs to.
     *
     * @return array<string, int>
     */
    private function existingPhones(int $adminId): array
    {
        $phones = [];

        // Runs on every sheet-sync block, so it has to be cheap. whereHas would
        // be a correlated EXISTS over every tenant's phones; this starts from
        // the tenant's own contacts (indexed by admin_id) and reaches their
        // phones through contact_id. toBase() skips building a model per row.
        ContactCompanyPhone::query()
            ->whereIn('contact_id', Contact::where('admin_id', $adminId)->select('id'))
            ->orderBy('contact_id')
            ->toBase()
            ->get(['phone', 'contact_id'])
            ->each(function ($row) use (&$phones) {
                $normalised = $this->normalisePhone((string) $row->phone);
                if ($normalised !== null && ! isset($phones[$normalised])) {
                    $phones[$normalised] = (int) $row->contact_id;
                }
            });

        return $phones;
    }

    /**
     * A tenant's master list as "lowercased name => id". First one wins, so a
     * list that already holds two rows of the same name keeps using the older.
     *
     * @param  class-string  $modelClass
     * @return array<string, int>
     */
    private function lookupIndex(string $modelClass, int $adminId): array
    {
        $index = [];

        foreach ($modelClass::where('admin_id', $adminId)->get(['id', 'name']) as $row) {
            $key = mb_strtolower($this->squash((string) $row->name));
            if ($key !== '' && ! isset($index[$key])) {
                $index[$key] = $row->id;
            }
        }

        return $index;
    }

    /**
     * Turn a master-list name from the sheet into its id, adding the entry to
     * the tenant's list when it is new.
     *
     * @param  class-string  $modelClass
     * @param  array<string, int>  $index  name => id, updated in place
     * @param  int  $created  how many entries this import added, updated in place
     */
    private function resolveLookup(string $modelClass, string $name, int $adminId, int $userId, array &$index, int &$created): ?int
    {
        $name = $this->squash($name);
        if ($name === '' || $name === '-') {
            return null;
        }

        $key = mb_strtolower($name);
        if (isset($index[$key])) {
            return $index[$key];
        }

        $row = $modelClass::create([
            'name' => $this->limit($name, 255),
            'admin_id' => $adminId,
            'created_by' => $userId,
        ]);
        $created++;

        return $index[$key] = $row->id;
    }

    /**
     * Split a multi-value cell such as the Branding column ("Retail, Wholesale").
     *
     * @return array<int, string>
     */
    private function splitList(string $raw): array
    {
        $names = [];

        foreach (preg_split('/[,;|]+/', $raw) as $part) {
            $part = $this->squash($part);
            if ($part !== '' && $part !== '-') {
                $names[mb_strtolower($part)] = $part;
            }
        }

        return array_values($names);
    }

    private function cell(array $row, ?int $index): string
    {
        return $index === null ? '' : trim((string) ($row[$index] ?? ''));
    }

    /** Collapse the line breaks and runs of spaces exported addresses carry. */
    private function squash(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    private function limit(string $value, int $maxLength): string
    {
        return mb_strlen($value) > $maxLength ? mb_substr($value, 0, $maxLength) : $value;
    }
}
