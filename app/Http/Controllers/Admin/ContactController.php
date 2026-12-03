<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ExportsListCsv;
use App\Http\Requests\Admin\ContactRequest;
use App\Models\Branding;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\ContactFormSetting;
use App\Models\ContactImportBatch;
use App\Models\ContactType;
use App\Models\GoogleDriveConnection;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\Source;
use App\Models\Tag;
use App\Models\Transport;
use App\Models\User;
use App\Events\LeadStageChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    use ExportsListCsv;

    /**
     * Export the filtered contact list to CSV. The client posts the ids of the
     * currently-filtered DataTable rows, so the file matches what is on screen.
     */
    public function export(Request $request)
    {
        if (! auth()->user()->can('contact.view')) {
            abort(403);
        }
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;

        $ids = $this->parseExportIds($request->input('ids'));

        $query = Contact::with(['emails', 'phones', 'source', 'contactType', 'transport', 'brandings', 'creator'])
            ->where('admin_id', $adminId)
            ->whereIn('id', $ids);
        if ($user->id !== $adminId) {
            $query->where('created_by', $user->id);
        }

        $contacts = $this->orderByIds($query->get(), $ids);

        return $this->streamContactsCsv($contacts, 'contacts');
    }

    public function index()
    {
        if (! auth()->user()->can('contact.view')) {
            abort(403);
        }
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $query = Contact::with(['creator', 'emails', 'phones', 'leads', 'source', 'contactType', 'tags', 'brandings'])->where('admin_id', $adminId);
        if ($user->id !== $adminId) {
            $query->where('created_by', $user->id);
        }
        $contacts = $query->latest()->get();

        // Reference lists for the "Refine Audience" list filters.
        $sources       = Source::where('admin_id', $adminId)->orderBy('name')->get();
        $contact_types = ContactType::where('admin_id', $adminId)->orderBy('name')->get();
        $transports    = Transport::where('admin_id', $adminId)->orderBy('name')->get();
        $brandings     = Branding::where('admin_id', $adminId)->orderBy('name')->get();
        $tags          = Tag::where('admin_id', $adminId)->orderBy('name')->get();

        // Drives the "Revert Last Import" button in the Import dialog.
        $lastImport = ContactImportBatch::lastRevertable($adminId);

        // Drives the "Google Sheets Import" dialog: connection status + the
        // sheets already connected for auto-sync.
        $driveConnection = GoogleDriveConnection::where('admin_id', $adminId)->first();
        $sheetImports = $driveConnection ? $driveConnection->sheetImports()->latest()->get() : collect();

        // Lets a connected sheet optionally also drop each imported contact into
        // a Pipeline/Stage — same "Lead Information" picker the Add Contact form uses.
        $pipelines = Pipeline::visibleTo(auth()->user())->orderBy('name')->with('stages')->get();

        return view('admin.contact.index', compact('contacts', 'sources', 'contact_types', 'transports', 'brandings', 'tags', 'lastImport', 'driveConnection', 'sheetImports', 'pipelines'));
    }

    public function create()
    {
        if (! auth()->user()->can('contact.create')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $sources = Source::where('admin_id', $adminId)->orderBy('name')->get();
        $contact_types = ContactType::where('admin_id', $adminId)->orderBy('name')->get();
        $transports = Transport::where('admin_id', $adminId)->orderBy('name')->get();
        $brandings = Branding::where('admin_id', $adminId)->orderBy('name')->get();
        $users = User::where(function ($q) use ($adminId) {
            $q->where('id', $adminId)->orWhere('admin_id', $adminId);
        })->orderBy('name')->get();
        $pipelines = Pipeline::visibleTo(auth()->user())->orderBy('name')->with('stages')->get();
        $hiddenFields = ContactFormSetting::getHiddenFields($adminId);

        return view('admin.contact.create', compact('sources', 'contact_types', 'transports', 'brandings', 'users', 'pipelines', 'hiddenFields'));
    }

    public function store(ContactRequest $request)
    {
        if (! auth()->user()->can('contact.create')) {
            abort(403);
        }
        DB::beginTransaction();
        try {
            $currentUser = auth()->user();
            $data = [
                'name' => $request->name,
                'pan_no' => $request->pan_no,
                'adhaar_no' => $request->adhaar_no,
                'source_id' => $request->source_id ?: null,
                'contact_type_id' => $request->contact_type_id ?: null,
                'address' => $request->address,
                'city' => $request->city,
                'taluka' => $request->taluka,
                'district' => $request->district,
                'state' => $request->state,
                'country' => $request->country,
                'zip_code' => $request->zip_code,
                'transport_id' => $request->transport_id ?: null,
                'destination' => $request->destination,
                'created_by' => $currentUser->id,
            ];
            $data['admin_id'] = $currentUser->admin_id ?? $currentUser->id;

            $contact = Contact::create($data);

            $contact->brandings()->sync($request->branding_ids ?? []);

            if ($request->filled('note')) {
                Notes::create([
                    'contact_id' => $contact->id,
                    'created_by' => $currentUser->id,
                    'note' => $request->input('note'),
                ]);
            }

            if ($request->has('emails')) {
                foreach ($request->emails as $key => $email) {
                    if (! empty($email)) {
                        $contact->emails()->create([
                            'email' => $email,
                            'type' => $request->email_type[$key] ?? 'Other',
                        ]);
                    }
                }
            }

            if ($request->has('phones')) {
                foreach ($request->phones as $key => $phone) {
                    if (! empty($phone)) {
                        $contact->phones()->create([
                            'phone' => $phone,
                            'type' => $request->phone_type[$key] ?? 'Other',
                        ]);
                    }
                }
            }

            if ($request->has('companies')) {
                foreach ($request->companies as $companyData) {
                    if (! empty($companyData['name'])) {
                        $company = $contact->companies()->create([
                            'name' => $companyData['name'],
                            'address' => $companyData['address'] ?? null,
                            'city' => $companyData['city'] ?? null,
                            'state' => $companyData['state'] ?? null,
                            'country' => $companyData['country'] ?? 'India',
                            'zip_code' => $companyData['zip_code'] ?? null,
                            'gst_no' => $companyData['gst_no'] ?? null,
                            'website' => $companyData['website'] ?? null,
                            'position' => $companyData['position'] ?? null,
                        ]);

                        if (isset($companyData['emails'])) {
                            foreach ($companyData['emails'] as $idx => $cEmail) {
                                if (! empty($cEmail)) {
                                    $company->emails()->create([
                                        'email' => $cEmail,
                                        'contact_id' => $contact->id,
                                        'type' => $companyData['email_types'][$idx] ?? 'Work',
                                    ]);
                                }
                            }
                        }

                        if (isset($companyData['phones'])) {
                            foreach ($companyData['phones'] as $idx => $cPhone) {
                                if (! empty($cPhone)) {
                                    $company->phones()->create([
                                        'phone' => $cPhone,
                                        'contact_id' => $contact->id,
                                        'type' => $companyData['phone_types'][$idx] ?? 'Work',
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            if ($request->filled('lead_pipeline_id') && $request->filled('lead_stage_id')) {
                $lead = Lead::create([
                    'contact_id' => $contact->id,
                    'title' => $request->lead_title ?: ($contact->name.' Lead'),
                    'assigned_to' => $request->lead_assigned_to ?: null,
                    'pipeline_id' => $request->lead_pipeline_id,
                    'stage_id' => $request->lead_stage_id,
                    'value' => $request->lead_value ?: null,
                    'status' => 'open',
                    'priority' => 'medium',
                    'admin_id' => $data['admin_id'],
                ]);

                LeadHistory::create([
                    'lead_id' => $lead->id,
                    'user_id' => auth()->id(),
                    'action' => 'created',
                    'description' => 'Lead created via contact creation',
                ]);

                event(new LeadStageChanged($lead));
            }

            DB::commit();

            return redirect()->route('admin.contact.index')->with('success', 'Contact created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Error creating contact: '.$e->getMessage());
        }
    }

    public function edit($id)
    {
        if (! auth()->user()->can('contact.edit')) {
            abort(403);
        }
        $contact = Contact::with(['emails', 'phones', 'brandings'])->findOrFail($id);
        $adminId = auth()->user()->admin_id ?? auth()->id();

        if ($contact->admin_id !== $adminId) {
            abort(403);
        }

        $sources = Source::where('admin_id', $adminId)->orderBy('name')->get();
        $contact_types = ContactType::where('admin_id', $adminId)->orderBy('name')->get();
        $transports = Transport::where('admin_id', $adminId)->orderBy('name')->get();
        $brandings = Branding::where('admin_id', $adminId)->orderBy('name')->get();
        $users = User::where(function ($q) use ($adminId) {
            $q->where('id', $adminId)->orWhere('admin_id', $adminId);
        })->orderBy('name')->get();
        $pipelines = Pipeline::visibleTo(auth()->user())->orderBy('name')->with('stages')->get();
        $lead = $contact->leads()->latest()->first();
        $hiddenFields = ContactFormSetting::getHiddenFields($adminId);

        return view('admin.contact.edit', compact('contact', 'sources', 'contact_types', 'transports', 'brandings', 'users', 'pipelines', 'lead', 'hiddenFields'));
    }

    public function update(ContactRequest $request, $id)
    {
        if (! auth()->user()->can('contact.edit')) {
            abort(403);
        }
        $contact = Contact::findOrFail($id);
        $adminId = auth()->user()->admin_id ?? auth()->id();

        if ($contact->admin_id !== $adminId) {
            abort(403);
        }

        DB::beginTransaction();
        try {
            $contact->update([
                'name' => $request->name,
                'pan_no' => $request->pan_no,
                'adhaar_no' => $request->adhaar_no,
                'source_id' => $request->source_id ?: null,
                'contact_type_id' => $request->contact_type_id ?: null,
                'address' => $request->address,
                'city' => $request->city,
                'taluka' => $request->taluka,
                'district' => $request->district,
                'state' => $request->state,
                'country' => $request->country,
                'zip_code' => $request->zip_code,
                'transport_id' => $request->transport_id ?: null,
                'destination' => $request->destination,
            ]);

            $contact->brandings()->sync($request->branding_ids ?? []);

            // Sync emails
            \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($contact->emails());   // a relation delete fires no model events: Setu-SMS's change log is told what goes
            $contact->emails()->delete();
            if ($request->has('emails')) {
                foreach ($request->emails as $key => $email) {
                    if (! empty($email)) {
                        $contact->emails()->create([
                            'email' => $email,
                            'type' => $request->email_type[$key] ?? 'Other',
                        ]);
                    }
                }
            }

            // Sync phones
            \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($contact->phones());
            $contact->phones()->delete();
            if ($request->has('phones')) {
                foreach ($request->phones as $key => $phone) {
                    if (! empty($phone)) {
                        $contact->phones()->create([
                            'phone' => $phone,
                            'type' => $request->phone_type[$key] ?? 'Other',
                        ]);
                    }
                }
            }

            // Sync companies
            $contact->companies()->each(function ($company) {
                \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($company->emails());
                \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($company->phones());
                $company->emails()->delete();
                $company->phones()->delete();
                $company->delete();
            });

            if ($request->has('companies')) {
                foreach ($request->companies as $companyData) {
                    if (! empty($companyData['name'])) {
                        $company = $contact->companies()->create([
                            'name' => $companyData['name'],
                            'address' => $companyData['address'] ?? null,
                            'city' => $companyData['city'] ?? null,
                            'state' => $companyData['state'] ?? null,
                            'country' => $companyData['country'] ?? 'India',
                            'zip_code' => $companyData['zip_code'] ?? null,
                            'gst_no' => $companyData['gst_no'] ?? null,
                            'website' => $companyData['website'] ?? null,
                            'position' => $companyData['position'] ?? null,
                        ]);

                        if (isset($companyData['emails'])) {
                            foreach ($companyData['emails'] as $idx => $cEmail) {
                                if (! empty($cEmail)) {
                                    $company->emails()->create([
                                        'email' => $cEmail,
                                        'contact_id' => $contact->id,
                                        'type' => $companyData['email_types'][$idx] ?? 'Work',
                                    ]);
                                }
                            }
                        }

                        if (isset($companyData['phones'])) {
                            foreach ($companyData['phones'] as $idx => $cPhone) {
                                if (! empty($cPhone)) {
                                    $company->phones()->create([
                                        'phone' => $cPhone,
                                        'contact_id' => $contact->id,
                                        'type' => $companyData['phone_types'][$idx] ?? 'Work',
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            if ($request->filled('lead_pipeline_id') && $request->filled('lead_stage_id')) {
                $existingLead = $contact->leads()->latest()->first();
                $leadData = [
                    'title' => $request->lead_title ?: ($contact->name.' Lead'),
                    'assigned_to' => $request->lead_assigned_to ?: null,
                    'pipeline_id' => $request->lead_pipeline_id,
                    'stage_id' => $request->lead_stage_id,
                    'status' => 'open',
                    'priority' => 'medium',
                    'admin_id' => $contact->admin_id,
                ];
                if ($existingLead) {
                    $oldStageId = $existingLead->stage_id;
                    $existingLead->update($leadData);

                    if ($oldStageId != $request->lead_stage_id) {
                        LeadHistory::create([
                            'lead_id' => $existingLead->id,
                            'user_id' => auth()->id(),
                            'action' => 'stage_changed',
                            'description' => 'Stage changed via contact update',
                            'meta' => ['from' => $oldStageId, 'to' => $request->lead_stage_id],
                        ]);

                        event(new LeadStageChanged($existingLead));
                    }
                } else {
                    $leadData['contact_id'] = $contact->id;
                    $lead = Lead::create($leadData);

                    LeadHistory::create([
                        'lead_id' => $lead->id,
                        'user_id' => auth()->id(),
                        'action' => 'created',
                        'description' => 'Lead created via contact update',
                    ]);

                    event(new LeadStageChanged($lead));
                }
            }

            DB::commit();

            return redirect()->route('admin.contact.index')->with('success', 'Contact updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Error updating contact: '.$e->getMessage());
        }
    }

    public function destroy($id)
    {
        if (! auth()->user()->can('contact.delete')) {
            abort(403);
        }
        $contact = Contact::findOrFail($id);
        $adminId = auth()->user()->admin_id ?? auth()->id();

        if ($contact->admin_id !== $adminId) {
            abort(403);
        }

        $contact->delete();

        return redirect()->route('admin.contact.index')->with('success', 'Contact deleted successfully.');
    }

    /**
     * Delete the contacts ticked on the list — the same soft delete as
     * destroy(), for many rows at once. The ids arrive comma-joined in one
     * field (thousands of separate inputs would hit max_input_vars), and only
     * contacts this user can see on the list are touched: their company's,
     * and for staff only the ones they created — the same rule as index().
     */
    public function bulkDestroy(Request $request)
    {
        if (! auth()->user()->can('contact.delete')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;

        $ids = $this->parseExportIds($request->input('contact_ids'));
        if ($ids === []) {
            return response()->json(['success' => false, 'message' => 'Select at least one contact to delete.'], 422);
        }

        $deletedIds = DB::transaction(function () use ($ids, $user, $adminId) {
            $deleted = [];
            foreach (array_chunk($ids, 1000) as $chunk) {
                $query = Contact::where('admin_id', $adminId)->whereIn('id', $chunk);
                if ($user->id !== $adminId) {
                    $query->where('created_by', $user->id);
                }
                $allowed = $query->pluck('id')->all();
                if ($allowed !== []) {
                    \App\BulkGate\Changes\Raw::update(Contact::class, $allowed, fn () => Contact::whereIn('id', $allowed)->delete());
                    $deleted = array_merge($deleted, $allowed);
                }
            }

            return $deleted;
        });

        $count = count($deletedIds);

        return response()->json([
            'success' => true,
            'deleted_ids' => $deletedIds,
            'message' => $count.' contact'.($count === 1 ? '' : 's').' deleted.',
        ]);
    }

    public function storeNote(Request $request, Contact $contact)
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($contact->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'note' => 'required|string|max:5000',
        ]);

        $note = Notes::create([
            'contact_id' => $contact->id,
            'lead_id' => $request->input('lead_id') ?: null,
            'created_by' => auth()->id(),
            'note' => $request->input('note'),
        ]);

        return response()->json([
            'success' => true,
            'note' => [
                'id' => $note->id,
                'note' => $note->note,
                'created_at' => $note->created_at->diffForHumans(),
                'created_at_full' => $note->created_at->toIso8601String(),
            ],
        ]);
    }

    public function getNotes(Contact $contact)
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($contact->admin_id !== $adminId) {
            abort(403);
        }

        $notes = Notes::where('contact_id', $contact->id)
            ->oldest()
            ->get()
            ->map(function ($note) {
                return [
                    'id' => $note->id,
                    'note' => $note->note,
                    'created_at' => $note->created_at->diffForHumans(),
                    'created_at_full' => $note->created_at->toIso8601String(),
                ];
            });

        return response()->json(['success' => true, 'notes' => $notes]);
    }

    public function updateNote(Request $request, Contact $contact, Notes $note)
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($contact->admin_id !== $adminId) {
            abort(403);
        }
        if ($note->contact_id !== $contact->id) {
            abort(403);
        }

        $request->validate([
            'note' => 'required|string|max:5000',
        ]);

        $note->update(['note' => $request->note]);

        return response()->json(['success' => true]);
    }

    public function checkPhoneDuplicate(Request $request)
    {
        $raw = (string) $request->query('phone', '');
        $digits = preg_replace('/\D+/', '', $raw);

        if (strlen($digits) < 8) {
            return response()->json(['duplicates' => []]);
        }

        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $excludeId = $request->query('exclude_id');

        $matches = ContactCompanyPhone::query()
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE ?", ['%'.$digits.'%'])
            ->whereHas('contact', function ($q) use ($adminId, $excludeId) {
                $q->where('admin_id', $adminId);
                if ($excludeId) {
                    $q->where('id', '!=', $excludeId);
                }
            })
            ->with(['contact:id,name'])
            ->get()
            ->unique('contact_id')
            ->map(function ($p) {
                return [
                    'contact_id' => $p->contact_id,
                    'name' => optional($p->contact)->name ?? 'Unknown',
                    'phone' => $p->phone,
                ];
            })
            ->values();

        return response()->json(['duplicates' => $matches]);
    }

    public function formSettings()
    {
        if (! auth()->user()->hasRole('Admin')) {
            abort(403);
        }
        $adminId = auth()->id();
        $allFields = ContactFormSetting::getAllFields();
        $hiddenFields = ContactFormSetting::getHiddenFields($adminId);

        return view('admin.contact.form_settings', compact('allFields', 'hiddenFields'));
    }

    public function updateFormSettings(Request $request)
    {
        if (! auth()->user()->hasRole('Admin')) {
            abort(403);
        }
        $adminId = auth()->id();
        $allFields = array_keys(ContactFormSetting::getAllFields());
        $hiddenFields = [];

        foreach ($allFields as $field) {
            if (! $request->boolean($field)) {
                $hiddenFields[] = $field;
            }
        }

        ContactFormSetting::updateOrCreate(
            ['admin_id' => $adminId],
            ['hidden_fields' => $hiddenFields]
        );

        return redirect()->route('admin.contact.form-settings')->with('success', 'Contact form settings saved successfully.');
    }
}
