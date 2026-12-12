<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkActionLeadRequest;
use App\Http\Requests\Admin\StoreLeadRequest;
use App\Http\Requests\Admin\StoreNoteRequest;
use App\Http\Requests\Admin\UpdateLeadRequest;
use App\Http\Requests\Admin\UpdateLogRequest;
use App\Http\Requests\Admin\UpdateStageRequest;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\CallReport;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\LeadOrder;
use App\Models\LeadReminder;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappMessage;
use App\Services\WhatsappApiService;
use App\Services\WhatsappSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Events\LeadStageChanged;
use App\Events\ReportSubmitted;
use App\Events\LeadPriorityChanged;

class LeadController extends Controller
{
    /**
     * Abort 403 if the current (non-admin) user is not the assignee of this lead.
     * Admins always have full access to all their workspace leads.
     */
    private function authorizeLeadAccess(Lead $lead): void
    {
        $user    = auth()->user();
        $adminId = $user->admin_id ?? $user->id;

        // Ensure the lead belongs to this workspace at all
        if ($lead->admin_id !== $adminId) {
            abort(403);
        }

        // Privileged roles see all (Tenant Admin, Super Admin, Admin, Manager)
        $isPrivileged = ($user->id === $adminId) || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Super Admin', 'Admin', 'Manager']));
        if ($isPrivileged) {
            return;
        }

        // Lead assignee
        if ($lead->assigned_to === $user->id) {
            return;
        }

        // Pipeline responsibles
        if ($lead->pipeline && $lead->pipeline->responsibles()->where('responsible_id', $user->id)->exists()) {
            return;
        }

        // v5: shared with this person (fields, stage and owner stay with the owner unless the company allows edits)
        if (class_exists(\App\SetuGroups\Services\Shares::class) && \App\SetuGroups\Services\Shares::authorize($lead, $user)) {
            return;
        }

        // Data Source leads: everyone with the Data Source permission works on them, not only whoever opened them first.
        if ($lead->openableAsDatasourceBy($user)) {
            return;
        }

        abort(403, 'You do not have access to this lead.');
    }

    private function log(Lead $lead, string $action, string $description, array $meta = []): void
    {
        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => auth()->id(),
            'action'      => $action,
            'description' => $description,
            'meta'        => $meta ?: null,
        ]);
    }

    /**
     * When a lead is won/lost, mark its remaining active follow-ups
     * (pending / in_progress / missed) as completed.
     */
    private function completeFollowupsForClosedLead(Lead $lead): void
    {
        // Follow-ups are managed by the AI only for now (config/features.php → FOLLOWUPS_AI_ONLY).
        if (! \App\Support\AiContext::followupChangesAllowed()) {
            return;
        }
        Followup::where('lead_id', $lead->id)
            ->whereIn('status', ['pending', 'in_progress', 'missed'])
            ->update([
                'status'       => 'completed',
                'completed_at' => now(),
            ]);
    }

    /**
     * Find a non-master pipeline (within the tenant) where the given user
     * is listed as a responsible. Returns null if none found.
     */
    private function findResponsiblePipelineId(int $userId, int $adminId): ?int
    {
        $pipeline = Pipeline::where('admin_id', $adminId)
            ->where('is_master', false)
            ->whereHas('responsibles', fn($q) => $q->where('responsible_id', $userId))
            ->first();

        return $pipeline?->id;
    }

    /**
     * Map a stage from one pipeline to the equivalent stage in another
     * pipeline using the master_stage_id linkage. Falls back to the first
     * stage of the target pipeline if no equivalent is found.
     */
    private function mapStageToPipeline(?int $oldStageId, int $newPipelineId): ?int
    {
        if ($oldStageId) {
            $oldStage = PiplelineStages::find($oldStageId);
            if ($oldStage) {
                $masterStageId = $oldStage->master_stage_id ?? $oldStage->id;

                $newStage = PiplelineStages::where('pipeline_id', $newPipelineId)
                    ->where(function ($q) use ($masterStageId) {
                        $q->where('master_stage_id', $masterStageId)
                            ->orWhere('id', $masterStageId);
                    })
                    ->first();

                if ($newStage) {
                    return $newStage->id;
                }
            }
        }

        $fallback = PiplelineStages::where('pipeline_id', $newPipelineId)
            ->orderBy('position')
            ->first();

        return $fallback?->id;
    }

    /**
     * If the assigned user is not a responsible of the chosen pipeline,
     * switch to a pipeline where they ARE a responsible (and remap the
     * stage). Returns [pipeline_id, stage_id].
     */
    private function resolvePipelineForAssignee(int $assignedTo, int $adminId, ?int $pipelineId, ?int $stageId): array
    {
        if (!$pipelineId) {
            return [$pipelineId, $stageId];
        }

        $pipeline = Pipeline::find($pipelineId);
        if (!$pipeline || $pipeline->is_master) {
            return [$pipelineId, $stageId];
        }

        $isResponsible = $pipeline->responsibles()
            ->where('responsible_id', $assignedTo)
            ->exists();

        if ($isResponsible) {
            return [$pipelineId, $stageId];
        }

        $alternativeId = $this->findResponsiblePipelineId($assignedTo, $adminId);
        if (!$alternativeId) {
            return [$pipelineId, $stageId];
        }

        $newStageId = $this->mapStageToPipeline($stageId, $alternativeId) ?? $stageId;

        return [$alternativeId, $newStageId];
    }

    public function store(StoreLeadRequest $request)
    {
        if (!auth()->user()->can('lead.create')) {
            abort(403);
        }

        // One lead per mobile number / email in a project (any pipeline).
        {
            $guardAdminId = auth()->user()->admin_id ?? auth()->id();
            [$dup, $on] = \App\Services\LeadDuplicateGuard::find(
                (int) $guardAdminId,
                array_filter((array) $request->input('phones', [])),
                array_filter((array) $request->input('emails', []))
            );
            if ($dup) {
                return (new \App\Exceptions\DuplicateLeadException($dup, $on))->render($request);
            }
        }

        DB::beginTransaction();
        try {
            $currentUser = auth()->user();
            $adminId = $currentUser->admin_id ?? $currentUser->id;

            $phones = array_filter($request->input('phones', []), fn($p) => !empty($p));
            $emails = array_filter($request->input('emails', []), fn($e) => !empty($e));

            $contact = null;

            if (!empty($phones)) {
                $contact = Contact::where('admin_id', $adminId)
                    ->where(function ($q) use ($phones) {
                        $q->whereHas('phones', function ($pq) use ($phones) {
                            $pq->whereIn('phone', $phones);
                        });
                    })
                    ->first();
            }

            if (!$contact && !empty($emails)) {
                $contact = Contact::where('admin_id', $adminId)
                    ->where(function ($q) use ($emails) {
                        $q->whereHas('emails', function ($eq) use ($emails) {
                            $eq->whereIn('email', $emails);
                        });
                    })
                    ->first();
            }

            if (!$contact) {
                $contact = Contact::create([
                    'name' => $request->contact_name,
                    'position' => $request->position,
                    'pan_no' => $request->pan_no,
                    'adhaar_no' => $request->adhaar_no,
                    'source_id' => $request->source_id,
                    'contact_type_id' => $request->contact_type_id,
                    'address' => $request->contact_address,
                    'city' => $request->city,
                    'taluka' => $request->taluka,
                    'district' => $request->district,
                    'state' => $request->state,
                    'country' => $request->country,
                    'zip_code' => $request->zip_code,
                    'transport_id' => $request->transport_id,
                    'destination' => $request->destination,
                    'admin_id' => $adminId,
                    'created_by' => $currentUser->id,
                ]);

                $contact->brandings()->sync($request->branding_ids ?? []);

                $phoneTypes = $request->input('phone_types', []);
                foreach ($phones as $key => $phone) {
                    $contact->phones()->create([
                        'phone' => $phone,
                        'type' => $phoneTypes[$key] ?? 'Other',
                    ]);
                }

                $emailTypes = $request->input('email_types', []);
                foreach ($emails as $key => $email) {
                    $contact->emails()->create([
                        'email' => $email,
                        'type' => $emailTypes[$key] ?? 'Other',
                    ]);
                }

                if ($request->filled('company_name')) {
                    $company = $contact->companies()->create([
                        'name' => $request->company_name,
                        'address' => $request->company_address,
                        'city' => $request->company_city,
                        'state' => $request->company_state,
                        'country' => $request->company_country,
                        'zip_code' => $request->company_zip_code,
                        'gst_no' => $request->company_gst,
                        'website' => $request->company_website,
                    ]);

                    $companyPhones = array_filter($request->input('company_phones', []), fn($p) => !empty($p));
                    $companyPhoneTypes = $request->input('company_phone_types', []);
                    foreach ($companyPhones as $key => $phone) {
                        $company->phones()->create([
                            'phone' => $phone,
                            'contact_id' => $contact->id,
                            'type' => $companyPhoneTypes[$key] ?? 'Work',
                        ]);
                    }

                    $companyEmails = array_filter($request->input('company_emails', []), fn($e) => !empty($e));
                    $companyEmailTypes = $request->input('company_email_types', []);
                    foreach ($companyEmails as $key => $email) {
                        $company->emails()->create([
                            'email' => $email,
                            'contact_id' => $contact->id,
                            'type' => $companyEmailTypes[$key] ?? 'Work',
                        ]);
                    }
                }
            }

            $assignedTo = $request->assigned_to ?? $currentUser->id;
            [$resolvedPipelineId, $resolvedStageId] = $this->resolvePipelineForAssignee(
                (int) $assignedTo,
                (int) $adminId,
                $request->pipeline_id ? (int) $request->pipeline_id : null,
                $request->stage_id ? (int) $request->stage_id : null
            );

            $lead = Lead::create([
                'contact_id' => $contact->id,
                'source_id' => $contact->source_id, // Transfer source from contact
                'title' => $request->title,
                'assigned_to' => $assignedTo,
                'pipeline_id' => $resolvedPipelineId,
                'stage_id' => $resolvedStageId,
                'status' => 'open',
                'value' => $request->value ?? 0,
                'priority' => $request->priority ?? 'medium',
                'admin_id' => $adminId,
            ]);

            if ($request->has('tags')) {
                $tagIds = Tag::where('admin_id', $adminId)
                    ->whereIn('name', array_filter((array) $request->tags))
                    ->pluck('id')
                    ->toArray();
                $lead->tags()->sync($tagIds);
            }

            $contactMatched = !$contact->wasRecentlyCreated;
            $this->log($lead, 'created', 'Lead created' . ($contactMatched ? ' and linked to existing contact' : ''));

            // Trigger follow-up automation
            event(new LeadStageChanged($lead));

            if ($contactMatched) {
                $this->log($lead, 'contact_linked', 'Linked to existing contact: ' . $contact->name);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Lead created successfully',
                'lead' => $lead->load('contact', 'tags'),
                'contact_matched' => $contactMatched,
            ]);
        } catch (\App\Exceptions\DuplicateLeadException $e) {
            DB::rollBack();
            return $e->render($request);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create lead: ' . $e->getMessage()
            ], 500);
        }
    }

    public function searchContact(Request $request)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }

        $phone = trim($request->input('phone', ''));
        if (strlen($phone) < 3) {
            return response()->json(['contact' => null]);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $contact = Contact::where('admin_id', $adminId)
            ->whereHas('phones', fn($q) => $q->where('phone', 'like', '%' . $phone . '%'))
            ->with(['phones', 'emails', 'companies.phones', 'companies.emails', 'brandings'])
            ->first();

        if ($contact) {
            $contact->branding_ids = $contact->brandings->pluck('id')->toArray();
        }

        return response()->json(['contact' => $contact]);
    }

    public function ajaxSearchContact(Request $request)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }

        $q = trim($request->input('q', ''));
        $adminId = auth()->user()->admin_id ?? auth()->id();

        $contacts = Contact::where('admin_id', $adminId)
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhereHas('phones', function ($pq) use ($q) {
                        $pq->where('phone', 'like', "%{$q}%");
                    });
            })
            ->with(['phones', 'emails', 'companies.phones', 'companies.emails'])
            ->limit(10)
            ->get();

        $results = $contacts->map(function ($c) {
            $phone = $c->phones->first()->phone ?? 'No phone';
            return [
                'id' => $c->id,
                'text' => $c->name . " ($phone)",
                'contact' => $c
            ];
        });

        return response()->json(['results' => $results]);
    }

    public function searchCompany(Request $request)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }

        $phone = trim($request->input('phone', ''));
        if (strlen($phone) < 3) {
            return response()->json(['company' => null]);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $company = ContactCompany::whereHas('contact', fn($q) => $q->where('admin_id', $adminId))
            ->whereHas('phones', fn($q) => $q->where('phone', 'like', '%' . $phone . '%'))
            ->with(['phones', 'emails'])
            ->first();
        return response()->json(['company' => $company]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        // Pipeline picker in the lead panel: moving the lead to another pipeline.
        $transferStage = null;
        if ($request->filled('transfer_pipeline_id') && (int) $request->transfer_pipeline_id !== (int) $lead->pipeline_id) {
            $transferStage = $this->transferTargetStage((int) $request->transfer_pipeline_id, (int) $request->stage_id);
            if (!$transferStage) {
                return response()->json(['success' => false, 'message' => 'Choose a stage of a pipeline you have access to.'], 422);
            }
        }

        DB::beginTransaction();
        try {
            $currentUser = auth()->user();
            $adminId = $currentUser->admin_id ?? $currentUser->id;

            $old = $lead->only(['title', 'stage_id', 'assigned_to', 'value', 'status', 'priority', 'pipeline_id']);
            $updateData = $request->only(['title', 'stage_id', 'assigned_to', 'value', 'status', 'priority']);

            if ($transferStage) {
                $updateData['pipeline_id'] = $transferStage->pipeline_id;
                $updateData['stage_id'] = $transferStage->id;
            }

            // If the responsible user is being changed, ensure the lead lives
            // in a pipeline where the new assignee is actually a responsible.
            // Leads should not appear in pipelines whose responsibles do not
            // include the assignee (master pipelines are unaffected).
            if (array_key_exists('assigned_to', $updateData) && $updateData['assigned_to']
                && (int) $updateData['assigned_to'] !== (int) $lead->assigned_to) {
                $targetPipelineId = $updateData['pipeline_id'] ?? $lead->pipeline_id;
                $targetStageId = $updateData['stage_id'] ?? $lead->stage_id;

                [$resolvedPipelineId, $resolvedStageId] = $this->resolvePipelineForAssignee(
                    (int) $updateData['assigned_to'],
                    (int) $adminId,
                    $targetPipelineId ? (int) $targetPipelineId : null,
                    $targetStageId ? (int) $targetStageId : null
                );

                if ($resolvedPipelineId !== $targetPipelineId) {
                    $updateData['pipeline_id'] = $resolvedPipelineId;
                    $updateData['stage_id'] = $resolvedStageId;
                }
            }

            $lead->update($updateData);
            $lead->refresh();

            if ($transferStage && (int) $old['pipeline_id'] !== (int) $lead->pipeline_id) {
                $this->log(
                    $lead,
                    'pipeline_changed',
                    'Lead moved to pipeline: ' . ($lead->pipeline->name ?? $lead->pipeline_id),
                    ['from' => $old['pipeline_id'], 'to' => $lead->pipeline_id]
                );
            } elseif (isset($updateData['pipeline_id']) && $old['pipeline_id'] != $lead->pipeline_id) {
                $responsibleUser = \App\Models\User::find($lead->assigned_to);
                $responsibleName = $responsibleUser->name ?? 'Unassigned';
                $this->log(
                    $lead,
                    'pipeline_changed',
                    'Lead moved to pipeline of responsible user: ' . $responsibleName,
                    ['from' => $old['pipeline_id'], 'to' => $lead->pipeline_id, 'responsible_user' => $responsibleName]
                );
            }

            if ($old['priority'] != $lead->priority) {
                event(new LeadPriorityChanged($lead, $old['priority']));
            }

            if ($old['stage_id'] != $lead->stage_id) {
                $stage = $lead->stage;
                $this->log($lead, 'stage_changed', 'Stage changed to: ' . ($stage->name ?? $lead->stage_id), ['from' => $old['stage_id'], 'to' => $lead->stage_id]);

                // Trigger follow-up automation
                event(new LeadStageChanged($lead));
            }
            if ($old['status'] != $lead->status) {
                $this->log($lead, 'status_changed', 'Status changed to: ' . strtoupper($lead->status), ['from' => $old['status'], 'to' => $lead->status]);

                if (in_array($lead->status, ['won', 'lost'])) {
                    $this->completeFollowupsForClosedLead($lead);
                }
            }
            if ($old['value'] != $lead->value) {
                $this->log($lead, 'value_changed', 'Sale value changed to ₹' . number_format($lead->value, 2), ['from' => $old['value'], 'to' => $lead->value]);
            }
            if ($old['title'] != $lead->title) {
                $this->log($lead, 'title_changed', 'Title changed to: ' . $lead->title);
            }

            if ($request->has('tags')) {
                $tagIds = Tag::where('admin_id', $adminId)
                    ->whereIn('name', array_filter((array) $request->tags))
                    ->pluck('id')
                    ->toArray();
                $lead->tags()->sync($tagIds);
            }

            $contact = $lead->contact;
            if ($contact) {
                if ($request->filled('contact_name')) {
                    $contact->update([
                        'name' => $request->contact_name,
                        'position' => $request->position,
                        'pan_no' => $request->pan_no,
                        'adhaar_no' => $request->adhaar_no,
                        'source_id' => $request->source_id,
                        'contact_type_id' => $request->contact_type_id,
                        'address' => $request->contact_address,
                        'city' => $request->city,
                        'taluka' => $request->taluka,
                        'district' => $request->district,
                        'state' => $request->state,
                        'country' => $request->country,
                        'zip_code' => $request->zip_code,
                        'transport_id' => $request->transport_id,
                        'destination' => $request->destination,
                    ]);

                    $contact->brandings()->sync($request->branding_ids ?? []);
                }

                $phones = array_filter($request->input('phones', []), fn($p) => !empty($p));
                if (!empty($phones)) {
                    $contact->phones()->whereNull('company_id')->delete();
                    foreach ($phones as $phone) {
                        $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
                    }
                }

                $emails = array_filter($request->input('emails', []), fn($e) => !empty($e));
                if (!empty($emails)) {
                    $contact->emails()->whereNull('company_id')->delete();
                    foreach ($emails as $email) {
                        $contact->emails()->create(['email' => $email, 'type' => 'Other']);
                    }
                }

                if ($request->filled('company_name')) {
                    $company = $contact->companies()->first();
                    if ($company) {
                        $company->update([
                            'name' => $request->company_name,
                            'address' => $request->company_address ?? $company->address,
                            'city' => $request->company_city ?? $company->city,
                            'state' => $request->company_state ?? $company->state,
                            'country' => $request->company_country ?? $company->country,
                            'zip_code' => $request->company_zip_code ?? $company->zip_code,
                            'gst_no' => $request->company_gst ?? $company->gst_no,
                            'website' => $request->company_website ?? $company->website,
                        ]);
                    } else {
                        $company = $contact->companies()->create([
                            'name' => $request->company_name,
                            'address' => $request->company_address,
                            'city' => $request->company_city,
                            'state' => $request->company_state,
                            'country' => $request->company_country,
                            'zip_code' => $request->company_zip_code,
                            'gst_no' => $request->company_gst,
                            'website' => $request->company_website,
                        ]);
                    }

                    $companyPhones = array_filter($request->input('company_phones', []), fn($p) => !empty($p));
                    if (!empty($companyPhones)) {
                        \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($company->phones());
                        $company->phones()->delete();
                        foreach ($companyPhones as $phone) {
                            $company->phones()->create(['phone' => $phone, 'contact_id' => $contact->id, 'type' => 'Work']);
                        }
                    }

                    $companyEmails = array_filter($request->input('company_emails', []), fn($e) => !empty($e));
                    if (!empty($companyEmails)) {
                        \App\SetuSms\Sync\ChangeLog::beforeBulkDelete($company->emails());
                        $company->emails()->delete();
                        foreach ($companyEmails as $email) {
                            $company->emails()->create(['email' => $email, 'contact_id' => $contact->id, 'type' => 'Work']);
                        }
                    }
                }
            } elseif ($request->filled('contact_name')) {
                $phones = array_filter($request->input('phones', []), fn($p) => !empty($p));
                $emails = array_filter($request->input('emails', []), fn($e) => !empty($e));

                $contact = null;
                if (!empty($phones)) {
                    $contact = Contact::where('admin_id', $adminId)
                        ->whereHas('phones', fn($q) => $q->whereIn('phone', $phones))
                        ->first();
                }
                if (!$contact && !empty($emails)) {
                    $contact = Contact::where('admin_id', $adminId)
                        ->whereHas('emails', fn($q) => $q->whereIn('email', $emails))
                        ->first();
                }
                if (!$contact) {
                    $contact = Contact::create([
                        'name' => $request->contact_name,
                        'position' => $request->position,
                        'pan_no' => $request->pan_no,
                        'adhaar_no' => $request->adhaar_no,
                        'source_id' => $request->source_id,
                        'contact_type_id' => $request->contact_type_id,
                        'address' => $request->contact_address,
                        'city' => $request->city,
                        'taluka' => $request->taluka,
                        'district' => $request->district,
                        'state' => $request->state,
                        'country' => $request->country,
                        'zip_code' => $request->zip_code,
                        'transport_id' => $request->transport_id,
                        'destination' => $request->destination,
                        'admin_id' => $adminId,
                        'created_by' => $currentUser->id,
                    ]);
                    foreach ($phones as $phone) {
                        $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
                    }
                    foreach ($emails as $email) {
                        $contact->emails()->create(['email' => $email, 'type' => 'Other']);
                    }
                }
                $lead->update(['contact_id' => $contact->id]);
            }

            if ($lead->contact && $request->filled('contact_name')) {
                $this->log($lead, 'contact_updated', 'Contact info updated');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Lead updated successfully',
                'lead' => $lead->load('contact', 'tags'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update lead: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show(Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $lead->load([
            'contact' => function ($q) {
                $q->with([
                    'phones'   => fn($q) => $q->whereNull('company_id'),
                    'emails'   => fn($q) => $q->whereNull('company_id'),
                    'companies.phones',
                    'companies.emails',
                    'brandings',
                ]);
            },
            'tags',
            'assignee',
            'stage',
        ]);

        if ($lead->contact) {
            $lead->contact->branding_ids = $lead->contact->brandings->pluck('id')->toArray();
        }

        $lead->website_activity = $this->websiteActivity($lead);
        $lead->share_link = $lead->shareLink();

        return response()->json(['success' => true, 'lead' => $lead]);
    }

    /**
     * What the shopper's own website last told us about them, ready to render.
     *
     * The webhook stores whatever the site sent verbatim, which is the point —
     * nothing is discarded — but a raw JSON blob helps nobody on a call. This
     * flattens it into ordered label/value pairs, pulls the product out as its
     * own object, and hides the plumbing keys the salesperson has no use for.
     *
     * @return array<int, array<string, mixed>>
     */
    private function websiteActivity(Lead $lead): array
    {
        $websites = $lead->contact?->meta_detail['website'] ?? null;

        if (!is_array($websites)) {
            return [];
        }

        // Already shown elsewhere on the panel, or internal bookkeeping.
        $skip = ['name', 'phone', 'email', 'last_seen_at', 'product', 'products'];

        $out = [];

        foreach ($websites as $site => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $fields = [];

            foreach ($entry as $key => $value) {
                if (in_array($key, $skip, true) || is_array($value) || $value === null || $value === '') {
                    continue;
                }

                $fields[] = [
                    'label' => ucfirst(str_replace('_', ' ', $key)),
                    'value' => (string) $value,
                ];
            }

            // Everything they showed interest in, newest first — a shopper who
            // kept adding items after the lead stopped moving is still worth
            // seeing on the call.
            $products = is_array($entry['products'] ?? null)
                ? array_reverse(array_values(array_filter($entry['products'], 'is_array')))
                : [];

            if ($products === [] && is_array($entry['product'] ?? null)) {
                $products = [$entry['product']];
            }

            $out[] = [
                'website'   => $site,
                'last_seen' => isset($entry['last_seen_at'])
                    ? \Carbon\Carbon::parse($entry['last_seen_at'])->diffForHumans()
                    : null,
                'product'  => is_array($entry['product'] ?? null) ? $entry['product'] : null,
                'products' => $products,
                'fields'   => $fields,
            ];
        }

        return $out;
    }

    /** Messages the WhatsApp tab loads at a time, and per "Load older" click. */
    private const WHATSAPP_PAGE_SIZE = 30;

    /**
     * WhatsApp message timeline for a lead: every message sent to this lead
     * (bulk campaigns + stage-change automation) plus the customer's replies,
     * oldest first, for the WhatsApp tab in the lead panel.
     *
     * Only the newest slice is returned — a long-running thread can run to
     * thousands of messages. `limit` widens the window rather than selecting a
     * page, because the tab re-polls every 15s: a growing window lets one
     * request refresh everything on screen without collapsing what the user
     * already expanded, and without stitching pages together client-side.
     *
     * Also reports the 24-hour session window so the chat composer knows
     * whether a free-form reply may be sent right now.
     */
    public function whatsappMessages(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        // Opening the WhatsApp thread = the user has seen any reply for this lead,
        // so clear the unread WhatsApp notifications that drive the pipeline-card
        // highlight. Idempotent, so the tab's polling refresh is harmless.
        $viewer = auth()->user();
        $unreadNotifIds = \App\Models\Notification::where('channel', 'whatsapp')
            ->where('lead_id', $lead->id)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $viewer->id))
            ->pluck('id');
        foreach ($unreadNotifIds as $nid) {
            \App\Models\NotificationRead::updateOrCreate(
                ['notification_id' => $nid, 'user_id' => $viewer->id],
                ['read_at' => now()]
            );
        }

        // Clamped so a hand-edited URL can't ask for the whole table, and never
        // below one page so the thread is always usable.
        $limit = (int) $request->input('limit', self::WHATSAPP_PAGE_SIZE);
        $limit = max(self::WHATSAPP_PAGE_SIZE, min($limit, 1000));

        $total = WhatsappMessage::where('lead_id', $lead->id)->count();

        // Newest `limit` rows, then flipped back to oldest-first: the chat reads
        // top-to-bottom, but the slice has to be taken from the recent end.
        $messages = WhatsappMessage::where('lead_id', $lead->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($m) => $this->whatsappMessagePayload($m));

        $adminId = $viewer->admin_id ?? $viewer->id;
        $phone   = $this->leadWhatsappPhone($lead);

        return response()->json([
            'success'           => true,
            'messages'          => $messages,
            'total'             => $total,
            'limit'             => $limit,
            'has_more'          => $total > $limit,
            'page_size'         => self::WHATSAPP_PAGE_SIZE,
            'phone'             => $phone,
            'session'           => WhatsappSession::forPhone($adminId, $phone),
            'can_send'          => $viewer->can('lead.edit'),
            'account_connected' => WhatsAppAccount::where('admin_id', $adminId)
                ->where('is_active', true)
                ->whereNotNull('auth_key')
                ->whereNotNull('integrated_number')
                ->exists(),
        ]);
    }

    /**
     * Send a free-form WhatsApp message to the lead from the chat composer —
     * text, an image, or an image with a caption.
     *
     * Only allowed inside the 24-hour session window the customer's own reply
     * opens — outside it WhatsApp accepts nothing but an approved template, so
     * the window is re-checked here and not merely in the UI.
     */
    public function sendWhatsappMessage(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        // Either half may be omitted: an attachment alone is a valid message,
        // and so is text alone. With both, the text becomes the attachment's
        // caption. The attachment itself arrives as an upload or as a link to
        // one already hosted, and is either an image or a PDF document — both
        // capped at 2 MB, matching what the composer enforces client-side.
        $validated = $request->validate([
            'body'         => ['nullable', 'string', 'max:4096'],
            'image'        => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'image_url'    => ['nullable', 'url', 'max:2048'],
            'document'     => ['nullable', 'file', 'mimes:pdf', 'max:2048'],
            'document_url' => ['nullable', 'url', 'max:2048'],
        ], [
            'image.mimes'      => 'WhatsApp accepts JPG and PNG images only.',
            'image.max'        => 'The image must be 2 MB or smaller.',
            'image_url.url'    => 'Paste a full image link, starting with https://.',
            'document.mimes'   => 'WhatsApp accepts PDF documents only.',
            'document.max'     => 'The PDF must be 2 MB or smaller.',
            'document_url.url' => 'Paste a full document link, starting with https://.',
        ]);

        $body        = trim((string) ($validated['body'] ?? ''));
        $image       = $request->file('image');
        $imageUrl    = trim((string) ($validated['image_url'] ?? ''));
        $document    = $request->file('document');
        $documentUrl = trim((string) ($validated['document_url'] ?? ''));

        if ($body === '' && !$image && $imageUrl === '' && !$document && $documentUrl === '') {
            return response()->json([
                'success' => false,
                'message' => 'Type a message or attach a file.',
            ], 422);
        }

        $user    = auth()->user();
        $adminId = $user->admin_id ?? $user->id;

        $account = WhatsAppAccount::where('admin_id', $adminId)
            ->where('is_active', true)
            ->first();

        if (!$account || empty($account->auth_key) || empty($account->integrated_number)) {
            return response()->json([
                'success' => false,
                'message' => 'No active WhatsApp account with credentials is configured.',
            ], 422);
        }

        $phone = $this->leadWhatsappPhone($lead);
        if (!$phone) {
            return response()->json([
                'success' => false,
                'message' => 'This lead has no WhatsApp number to send to.',
            ], 422);
        }

        $whatsapp   = new WhatsappApiService($account->auth_key, $account->integrated_number);
        $normalized = $whatsapp->normalizePhone($phone);

        // Every response carrying a session also repeats the composer's other
        // preconditions, so the UI can re-render its whole state from one payload.
        $context = [
            'phone'             => $normalized,
            'can_send'          => true,
            'account_connected' => true,
        ];

        $session = WhatsappSession::forPhone($adminId, $normalized);
        if (!$session['open']) {
            return response()->json($context + [
                'success' => false,
                'session' => $session,
                'message' => 'The 24-hour reply window has closed. Send an approved template to start a new conversation.',
            ], 422);
        }

        // An upload wins over a pasted link, and an image wins over a document,
        // though the composer only ever stages one attachment at a time.
        $mediaType = null;
        $media     = null;
        if ($image) {
            $mediaType = 'image';
            $media     = $this->storeWhatsappMedia($image);
        } elseif ($imageUrl !== '') {
            $mediaType = 'image';
            $media     = ['url' => $imageUrl, 'name' => basename((string) parse_url($imageUrl, PHP_URL_PATH)) ?: 'Image'];
        } elseif ($document) {
            $mediaType = 'document';
            $media     = $this->storeWhatsappMedia($document);
        } elseif ($documentUrl !== '') {
            $mediaType = 'document';
            $media     = ['url' => $documentUrl, 'name' => basename((string) parse_url($documentUrl, PHP_URL_PATH)) ?: 'Document.pdf'];
        }

        // Meta downloads the link itself, so both paths get the same preflight:
        // an upload can still be unreachable when APP_URL points at localhost,
        // and a pasted link is far likelier to be a share page than a file.
        if ($media && ($reason = $whatsapp->verifyMediaUrl($media['url'], $mediaType))) {
            // Nothing was sent, so an upload that failed the check is dropped
            // rather than left behind in public/whatsapp-media.
            if (!empty($media['path']) && file_exists($media['path'])) {
                @unlink($media['path']);
            }

            // An upload is served from this install's own APP_URL, so a failure
            // there is almost always a stale or private public address rather
            // than a problem with the file — say so, or it reads as "the file
            // I just picked doesn't exist".
            if ($image || $document) {
                $reason = 'The upload saved, but WhatsApp could not download it from this server. ' . $reason
                    . ' Check that APP_URL (' . config('app.url') . ') is a public address this site answers on.';
            }

            return response()->json($context + [
                'success' => false,
                'session' => $session,
                'message' => $reason,
            ], 422);
        }

        $result = $media
            ? $whatsapp->sendMedia($normalized, $mediaType, $media['url'], $body, $mediaType === 'document' ? $media['name'] : null)
            : $whatsapp->sendText($normalized, $body);

        $ok    = (bool) ($result['ok'] ?? false);
        $error = $ok ? null : $whatsapp->errorFromResponse($result);

        // MSG91 reports its own failure to download the media as bare prose
        // ("Resolving timed out after 2000 milliseconds") that names neither the
        // URL nor the cause. Say which link it choked on and why that matters.
        if (!$ok && $media && $this->looksLikeMediaFetchFailure((string) $error)) {
            $error = 'WhatsApp could not download the ' . $mediaType . ' from ' . $media['url'] . ' — ' . $error
                . '. The link has to be publicly reachable and answer quickly; MSG91 gives up after 2 seconds.';
        }

        $meta = [
            'sent_by'      => $user->id,
            'sent_by_name' => $user->name,
            'session'      => true,
        ];
        if ($media) {
            $meta['media_type'] = $mediaType;
            $meta['media_url']  = $media['url'];
            $meta['media_name'] = $media['name'];
        }

        // Logged either way so a failed send still appears in the thread with
        // its error, exactly like campaign and automation sends do.
        $message = WhatsappMessage::logOutbound([
            'admin_id'            => $adminId,
            'lead_id'             => $lead->id,
            'contact_id'          => $lead->contact_id,
            'phone'               => $normalized,
            'source'              => 'manual',
            'body'                => $body,
            'status'              => $ok ? 'sent' : 'failed',
            'error'               => $error,
            'provider_message_id' => $whatsapp->messageIdFromResponse($result),
            'meta'                => $meta,
        ]);

        $payload = $context + [
            'success'     => $ok,
            'message_row' => $message ? $this->whatsappMessagePayload($message) : null,
            'session'     => WhatsappSession::forPhone($adminId, $normalized),
        ];

        if (!$ok) {
            $payload['message'] = $error ?: 'WhatsApp send failed.';
            return response()->json($payload, 502);
        }

        return response()->json($payload);
    }

    /**
     * Whether a send failure is MSG91 failing to fetch the media rather than
     * WhatsApp rejecting the message. Only consulted when a media URL was sent.
     */
    private function looksLikeMediaFetchFailure(string $error): bool
    {
        $error = strtolower($error);

        foreach (['resolv', 'timed out', 'timeout', 'download', 'media', 'fetch', 'url'] as $needle) {
            if (str_contains($error, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Park a composer attachment under public/whatsapp-media and hand back the
     * URL Meta will fetch it from, the name to show in the thread, and the local
     * path so a rejected send can clean up after itself.
     *
     * @return array{url:string, name:string, path:string}
     */
    private function storeWhatsappMedia(\Illuminate\Http\UploadedFile $file): array
    {
        $destDir = public_path('whatsapp-media');
        if (!file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $origName = $file->getClientOriginalName();
        $fileName = time() . '_' . mt_rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
        $file->move($destDir, $fileName);

        return [
            'url'  => asset('whatsapp-media/' . $fileName),
            'name' => $origName,
            'path' => $destDir . DIRECTORY_SEPARATOR . $fileName,
        ];
    }

    /**
     * Shape one WhatsApp message row for the lead panel's chat thread.
     */
    private function whatsappMessagePayload(WhatsappMessage $m): array
    {
        $when = $m->sent_at ?? $m->created_at;
        $meta = is_array($m->meta) ? $m->meta : [];

        return [
            'id'            => $m->id,
            'direction'     => $m->direction,
            'phone'         => $m->phone,
            'source'        => $m->source,
            'template_name' => $m->template_name,
            'body'          => $m->body,
            'status'        => $m->status,
            'error'         => $m->error,
            'customer_name' => $meta['customer_name'] ?? null,
            'sent_by_name'  => $meta['sent_by_name'] ?? null,
            // media_type falls back to the inbound content_type so a media reply
            // whose file could not be fetched still renders as "an image was
            // sent" rather than as bare placeholder text.
            'media_type'    => $meta['media_type'] ?? $meta['content_type'] ?? null,
            'media_url'     => $meta['media_url'] ?? null,
            'media_name'    => $meta['media_name'] ?? null,
            'date'          => $when->format('Y-m-d'),
            'date_label'    => $when->format('d M Y'),
            'time'          => $when->format('h:i A'),
            'datetime_full' => $when->toIso8601String(),
        ];
    }

    /**
     * The WhatsApp number to talk to for this lead.
     *
     * The number the customer actually replied from wins, because that is the
     * one holding the session; then the contact's stored primary phone; then
     * whatever number we last sent to on this lead.
     */
    private function leadWhatsappPhone(Lead $lead): ?string
    {
        $replied = WhatsappMessage::where('lead_id', $lead->id)
            ->where('direction', 'inbound')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->value('phone');

        if ($replied) {
            return $replied;
        }

        $contactPhone = $lead->contact?->phones()->whereNull('company_id')->value('phone');
        if ($contactPhone) {
            return $contactPhone;
        }

        return WhatsappMessage::where('lead_id', $lead->id)
            ->orderByDesc('id')
            ->value('phone');
    }

    public function bulkAction(BulkActionLeadRequest $request)
    {
        $permissionMap = [
            'done'            => 'lead.edit',
            'change_stage'    => 'lead.edit',
            'change_pipeline' => 'lead.edit',
            'reassign'        => 'lead.assign',
            'delete'          => 'lead.delete',
        ];

        $requiredPermission = $permissionMap[$request->action] ?? 'lead.edit';
        if (!auth()->user()->can($requiredPermission)) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId     = $currentUser->admin_id ?? $currentUser->id;

        // Change Pipeline can also hand the leads to someone, which is a reassign.
        $assignTo = $request->filled('assigned_to') ? (int) $request->assigned_to : null;
        if ($assignTo && $request->action === 'change_pipeline' && !$currentUser->can('lead.assign')) {
            abort(403);
        }

        if ($assignTo && !\App\Models\User::whereKey($assignTo)
            ->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
            ->exists()) {
            return response()->json(['success' => false, 'message' => 'Choose a user from your team.'], 422);
        }

        $targetStage = null;
        if (in_array($request->action, ['change_stage', 'change_pipeline'], true)) {
            $targetStage = PiplelineStages::with('pipeline')
                ->whereHas('pipeline', fn ($q) => $q->visibleTo($currentUser))
                ->find((int) $request->stage_id);

            if (!$targetStage
                || ($request->action === 'change_pipeline' && (int) $targetStage->pipeline_id !== (int) $request->pipeline_id)) {
                return response()->json(['success' => false, 'message' => 'Choose a stage from a pipeline you have access to.'], 422);
            }
        }

        // Bulk gate: a big selection runs in the bulk lane when bulk_lane.bulk_moves is on.
        if ($queued = \App\BulkGate\Bulk\Routed\BoardBulkAction::maybeQueue($request, $currentUser, (int) $adminId)) {
            return response()->json($queued);
        }

        $leads = Lead::visibleTo($currentUser)
            ->whereIn('id', $request->lead_ids)
            ->get();
        // v5: leads only shared with this person are left out of bulk changes (their owner decides)
        if (class_exists(\App\SetuGroups\Services\Shares::class) && ! \App\SetuGroups\Services\Groups::on((int) $adminId, 'shares.allow_edit')) {
            $leads = $leads->whereNotIn('id', \App\SetuGroups\Services\Shares::sharedOnlyIds($currentUser))->values();
        }

        if ($leads->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No leads found.'], 404);
        }

        // Leads in the same pipeline resolve to the same stage, so each lookup
        // is done once per pipeline (or pipeline + stage) rather than per lead.
        $linkedStages    = [];
        $assigneeTargets = [];

        DB::beginTransaction();
        try {
            foreach ($leads as $lead) {
                switch ($request->action) {
                    case 'done':
                    case 'lost':
                        $status    = $request->action === 'done' ? 'won' : 'lost';
                        $oldStatus = $lead->status;
                        $lead->update(['status' => $status]);
                        $this->log($lead, 'status_changed', 'Status changed to: ' . strtoupper($status) . ' (bulk action)', ['from' => $oldStatus, 'to' => $status]);
                        $this->completeFollowupsForClosedLead($lead);
                        break;
                    case 'reassign':
                        if ((int) $lead->assigned_to === $assignTo) {
                            break;
                        }

                        $lead->update(['assigned_to' => $assignTo]);
                        $this->log($lead, 'reassigned', 'Lead reassigned (bulk action)', ['to' => $assignTo]);

                        // Same rule as editing one lead: it follows the new
                        // assignee into a pipeline they are responsible for.
                        $key = $lead->pipeline_id . ':' . $lead->stage_id;
                        $assigneeTargets[$key] ??= $this->resolvePipelineForAssignee(
                            $assignTo,
                            (int) $adminId,
                            $lead->pipeline_id ? (int) $lead->pipeline_id : null,
                            $lead->stage_id ? (int) $lead->stage_id : null
                        );
                        [$pipelineId, $stageId] = $assigneeTargets[$key];

                        $stage = (int) $pipelineId !== (int) $lead->pipeline_id && $stageId
                            ? PiplelineStages::with('pipeline')->find($stageId)
                            : null;
                        if ($stage) {
                            $this->moveLeadToStage($lead, $stage);
                        }
                        break;
                    case 'change_stage':
                        // On a master pipeline's board the selection can include
                        // leads that live in an employee's sub-pipeline, since its
                        // columns also show the linked child stages. Those stay in
                        // their own pipeline, at the stage linked to the one picked.
                        if (!array_key_exists($lead->pipeline_id, $linkedStages)) {
                            $linkedStages[$lead->pipeline_id] = $this->linkedStageIn($targetStage, (int) $lead->pipeline_id);
                        }
                        $this->moveLeadToStage($lead, $linkedStages[$lead->pipeline_id] ?? $targetStage);
                        break;
                    case 'change_pipeline':
                        // Assign first: the stage-change automation creates the
                        // follow-ups for whoever the lead belongs to.
                        if ($assignTo && (int) $lead->assigned_to !== $assignTo) {
                            $lead->update(['assigned_to' => $assignTo]);
                            $this->log($lead, 'reassigned', 'Lead reassigned (bulk action)', ['to' => $assignTo]);
                        }
                        $this->moveLeadToStage($lead, $targetStage);
                        break;
                    case 'delete':
                        $lead->delete();
                        break;
                }
            }
            DB::commit();
            return response()->json(['success' => true, 'message' => 'Bulk action applied successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * PATCH /leads/{lead}/transfer — move one lead to another pipeline, at the
     * chosen stage of it (pipeline_id + stage_id). Fires the usual stage-change
     * automation for the new stage.
     */
    public function transferPipeline(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $request->validate([
            'pipeline_id' => 'required|integer',
            'stage_id'    => 'required|integer',
        ]);

        $stage = $this->transferTargetStage((int) $request->pipeline_id, (int) $request->stage_id);
        if (!$stage) {
            return response()->json(['success' => false, 'message' => 'Choose a stage of a pipeline you have access to.'], 422);
        }

        DB::transaction(fn () => $this->moveLeadToStage($lead, $stage, ''));

        return response()->json([
            'success'  => true,
            'message'  => 'Lead moved to ' . ($stage->pipeline->name ?? 'pipeline') . ' › ' . $stage->name . '.',
            'pipeline' => ['id' => $stage->pipeline_id, 'name' => $stage->pipeline->name ?? null],
            'stage'    => ['id' => $stage->id, 'name' => $stage->name],
        ]);
    }

    /** $stageId when it belongs to $pipelineId and the user can see that pipeline; else its first stage when $stageId is 0. */
    private function transferTargetStage(int $pipelineId, int $stageId): ?PiplelineStages
    {
        $pipeline = Pipeline::visibleTo(auth()->user())->find($pipelineId);
        if (!$pipeline) {
            return null;
        }

        $query = PiplelineStages::with('pipeline')->where('pipeline_id', $pipeline->id);

        return $stageId ? $query->find($stageId) : $query->orderBy('position')->first();
    }

    /**
     * The stage in $pipelineId that sits in the same master-board column as
     * $stage (linked through master_stage_id), or null if it has none.
     */
    private function linkedStageIn(PiplelineStages $stage, int $pipelineId): ?PiplelineStages
    {
        if ((int) $stage->pipeline_id === $pipelineId) {
            return $stage;
        }

        $masterStageId = $stage->master_stage_id ?? $stage->id;

        return PiplelineStages::with('pipeline')
            ->where('pipeline_id', $pipelineId)
            ->where(fn ($q) => $q->where('master_stage_id', $masterStageId)->orWhere('id', $masterStageId))
            ->first();
    }

    /**
     * Put a lead in $stage and in that stage's pipeline, so the two can never
     * disagree, then log it and fire the stage-change automation.
     */
    private function moveLeadToStage(Lead $lead, PiplelineStages $stage, string $suffix = ' (bulk action)'): void
    {
        $oldStageId    = (int) $lead->stage_id;
        $oldPipelineId = (int) $lead->pipeline_id;

        if ($oldStageId === (int) $stage->id && $oldPipelineId === (int) $stage->pipeline_id) {
            return;
        }

        $lead->update(['stage_id' => $stage->id, 'pipeline_id' => $stage->pipeline_id]);

        if ($oldPipelineId !== (int) $stage->pipeline_id) {
            $this->log($lead, 'pipeline_changed', 'Lead moved to pipeline: ' . ($stage->pipeline->name ?? $stage->pipeline_id) . $suffix, ['from' => $oldPipelineId, 'to' => $stage->pipeline_id]);
        }

        if ($oldStageId !== (int) $stage->id) {
            $this->log($lead, 'stage_changed', 'Stage changed to: ' . $stage->name . $suffix, ['from' => $oldStageId, 'to' => $stage->id]);
            event(new LeadStageChanged($lead));
        }
    }

    public function destroy(Lead $lead)
    {
        if (!auth()->user()->can('lead.delete')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $lead->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lead deleted successfully',
        ]);
    }

    public function getLogs(Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $query = LeadHistory::where('lead_id', $lead->id);

        if (request()->has('exclude_notes')) {
            $query->where('action', '!=', 'note_added');
        }

        $callActions = ['call_answered', 'call_missed', 'incoming_missed'];

        $logs = $query->with('user:id,name')
            ->oldest()
            ->get()
            ->map(function ($log) use ($callActions) {
                $entry = [
                    'id'              => $log->id,
                    'action'          => $log->action,
                    'description'     => $log->description,
                    'user'            => $log->user ? $log->user->name : 'System',
                    'meta'            => $log->meta,
                    'created_at'      => $log->created_at->diffForHumans(),
                    'created_at_full' => $log->created_at->toIso8601String(),
                    'call_report'     => null,
                ];

                if (in_array($log->action, $callActions)) {
                    $report = CallReport::where('lead_history_id', $log->id)->first();
                    if ($report) {
                        $entry['call_report'] = [
                            'outcome_type' => $report->outcome_type,
                            'notes'        => $report->notes,
                        ];
                    }
                }

                return $entry;
            });
        return response()->json(['success' => true, 'logs' => $logs]);
    }

    public function submitCallReport(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $request->validate([
            'lead_history_id' => 'required|integer|exists:lead_histories,id',
            'outcome_type'    => 'required|string|max:100',
            'notes'           => 'nullable|string|max:2000',
        ]);

        $historyEntry = LeadHistory::where('id', $request->lead_history_id)
            ->where('lead_id', $lead->id)
            ->firstOrFail();

        if (CallReport::where('lead_history_id', $historyEntry->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Report already submitted for this call.'], 422);
        }

        CallReport::create([
            'lead_history_id' => $historyEntry->id,
            'lead_id'         => $lead->id,
            'outcome_type'    => $request->outcome_type,
            'notes'           => $request->notes,
            'created_by'      => auth()->id(),
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Log a report against the lead without a followup behind it.
     *
     * Same shape as the outcome captured when a followup is completed — channel,
     * outcome type, note, date — so both land in followup_reports and read back
     * through getReports() as one list.
     */
    public function storeReport(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $request->validate([
            'channel'      => 'required|in:' . implode(',', FollowupReport::CHANNELS),
            'outcome_type' => 'required|string|max:100',
            'report_note'  => 'nullable|string|max:2000',
            'reported_at'  => 'nullable|date',
        ]);

        $reportedAt = $request->filled('reported_at')
            ? \Carbon\Carbon::parse($request->input('reported_at'))
            : now();

        $report = FollowupReport::create([
            'followup_id'  => null,
            'lead_id'      => $lead->id,
            'outcome_type' => $request->input('outcome_type'),
            'channel'      => $request->input('channel'),
            'source'       => FollowupReport::SOURCE_MANUAL,
            'report_note'  => $request->input('report_note'),
            'reported_at'  => $reportedAt,
            'created_by'   => auth()->id(),
        ]);

        $this->log(
            $lead,
            'report_added',
            $request->input('report_note') ?: $request->input('outcome_type'),
            [
                'report_id'    => $report->id,
                'channel'      => $report->channel,
                'outcome_type' => $report->outcome_type,
                'reported_at'  => $reportedAt->toIso8601String(),
            ]
        );

        // Submission rules count reports of a given type on a lead. A manually
        // logged report is one of those, so it has to be evaluated just like a
        // report produced by completing a followup.
        event(new ReportSubmitted($report));

        return response()->json([
            'success' => true,
            'message' => 'Report added successfully',
            'report'  => $this->presentReport($report->load('creator:id,name')),
        ]);
    }

    /**
     * Every report on the lead — call followups, WhatsApp followups and the
     * standalone ones — newest first, a page at a time.
     *
     * Filtering is done here rather than in the browser because the client only
     * holds the pages it has loaded; filtering those would silently hide older
     * matches. `channel` and `source` are also returned on each row so a caller
     * can tell how a report was produced.
     */
    public function getReports(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $perPage = 20;
        $page    = max(1, (int) $request->input('page', 1));

        $query = FollowupReport::timelineForLead($lead->id)
            ->with(['creator:id,name', 'followup:id,title,type']);

        if ($request->filled('channel')) {
            $query->channel($request->input('channel'));
        }
        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success'     => true,
            'reports'     => collect($paginator->items())->map(fn($r) => $this->presentReport($r))->values(),
            'page'        => $paginator->currentPage(),
            'has_more'    => $paginator->hasMorePages(),
            'total'       => $paginator->total(),
            // Unfiltered count, so the tab badge shows the lead's real total
            // rather than shrinking whenever a filter is applied.
            'grand_total' => FollowupReport::where('lead_id', $lead->id)->count(),
        ]);
    }

    private function presentReport(FollowupReport $report): array
    {
        $at = $report->reported_at ?: $report->created_at;

        return [
            'id'              => $report->id,
            'followup_id'     => $report->followup_id,
            'followup_title'  => $report->followup->title ?? null,
            'channel'         => $report->channel,
            'source'          => $report->source,
            'outcome_type'    => $report->outcome_type,
            'report_note'     => $report->report_note,
            'reported_at'     => $at?->toIso8601String(),
            'user'            => $report->creator->name ?? 'System',
            'created_at_full' => $report->created_at->toIso8601String(),
        ];
    }

    public function getNotes(Lead $lead)
    {
        if (!auth()->user()->can('lead.view')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $notes = Notes::where('lead_id', $lead->id)
            ->oldest()
            ->get()
            ->map(function ($note) {
                return [
                    'id'              => $note->id,
                    'note'            => $note->note,
                    'created_at'      => $note->created_at->diffForHumans(),
                    'created_at_full' => $note->created_at->toIso8601String(),
                ];
            });

        return response()->json(['success' => true, 'notes' => $notes]);
    }

    public function updateNote(Request $request, Lead $lead, Notes $note)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);
        if ($note->lead_id !== $lead->id) {
            abort(403);
        }

        $request->validate([
            'note' => 'required|string|max:5000',
        ]);

        $note->update(['note' => $request->note]);

        // Sync with LeadHistory
        LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'note_added')
            ->where('meta->note_id', $note->id)
            ->update(['description' => $request->note]);

        return response()->json(['success' => true]);
    }

    public function updateStage(UpdateStageRequest $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $oldStageId    = $lead->stage_id;
        $oldPipelineId = (int) $lead->pipeline_id;

        // A lead from an employee pipeline dragged on the Default (master) board lands in the master stage's column:
        // it stays in its own pipeline, in the stage linked to that column. Any other cross-pipeline drop moves the
        // pipeline with the stage, so stage and pipeline never disagree.
        $target = PiplelineStages::with('pipeline')->findOrFail($request->stage_id);
        if ((int) $target->pipeline_id !== $oldPipelineId && $oldPipelineId) {
            $target = $this->linkedStageIn($target, $oldPipelineId) ?? $target;
        }
        $newStageId = (int) $target->id;

        $lead->update([
            'stage_id'    => $newStageId,
            'pipeline_id' => $target->pipeline_id,
        ]);

        if ($oldPipelineId !== (int) $target->pipeline_id) {
            $this->log($lead, 'pipeline_changed', 'Lead moved to pipeline: ' . ($target->pipeline->name ?? $target->pipeline_id), ['from' => $oldPipelineId, 'to' => $target->pipeline_id]);
        }

        if ($oldStageId != $newStageId) {
            $lead->load('stage');
            $oldStage = \App\Models\PiplelineStages::find($oldStageId);
            $this->log($lead, 'stage_changed', 'Stage changed to: ' . ($lead->stage->name ?? $newStageId), [
                'from'      => $oldStageId,
                'from_name' => $oldStage ? $oldStage->name : null,
                'to'        => $newStageId,
            ]);

            // Trigger follow-up automation
            event(new LeadStageChanged($lead));
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead stage updated successfully',
        ]);
    }

    public function shiftPriority(Request $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $direction = $request->input('direction'); // 'up' or 'down'
        $oldPriority = $lead->priority;

        if ($lead->shiftPriority($direction)) {
            $newPriority = $lead->priority;
            $this->log($lead, 'priority_changed', 'Priority shifted to: ' . strtoupper(str_replace('_', ' ', $newPriority)), [
                'from' => $oldPriority,
                'to'   => $newPriority,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead priority updated successfully',
            'lead' => $lead,
        ]);
    }

    public function storeNote(StoreNoteRequest $request, Lead $lead)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        $content = $request->input('content', '');
        $meta    = [];

        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            $file      = $request->file('file');
            $origName  = $file->getClientOriginalName();
            $mimeType  = $file->getMimeType();
            $fileName  = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $destDir   = public_path('lead-notes');
            if (!file_exists($destDir)) {
                mkdir($destDir, 0755, true);
            }
            $file->move($destDir, $fileName);
            $meta['file_path'] = 'lead-notes/' . $fileName;
            $meta['file_name'] = $origName;
            $meta['file_mime'] = $mimeType;
            $meta['file_url']  = asset('lead-notes/' . $fileName);
            if (!$content) {
                $content = $origName;
            }
        }

        if (!$content && empty($meta)) {
            return response()->json(['success' => false, 'message' => 'Content or file is required.'], 422);
        }

        $type = $request->input('type');

        if ($type === 'note') {
            $note = Notes::create([
                'lead_id'     => $lead->id,
                'pipeline_id' => $lead->pipeline_id,
                'created_by'  => auth()->id(),
                'note'        => $content,
            ]);
            $meta['note_id'] = $note->id;
        }

        if ($type === 'reminder' && $request->filled('remind_at')) {
            $reminder = LeadReminder::create([
                'lead_id'     => $lead->id,
                'pipeline_id' => $lead->pipeline_id,
                'created_by'  => auth()->id(),
                'remind_at'   => $request->input('remind_at'),
                'details'     => $content ?: null,
                'status'      => 'pending',
            ]);
            $meta['remind_at']   = $request->input('remind_at');
            $meta['reminder_id'] = $reminder->id;
        }

        $this->log($lead, $type . '_added', $content, $meta);

        return response()->json([
            'success' => true,
            'message' => ucfirst($type) . ' added successfully',
        ]);
    }

    private function isAdminUser($user): bool
    {
        $adminId = $user->admin_id ?? $user->id;
        if ($user->id === $adminId) return true;
        return method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Super Admin', 'Admin', 'Manager']);
    }

    public function todayReminders(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $this->isAdminUser($user);

        $query = LeadReminder::with(['lead.contact', 'lead.pipeline'])
            ->whereDate('remind_at', now()->toDateString())
            ->where('status', 'pending')
            ->whereHas('lead', function ($q) use ($user) {
                $q->visibleTo($user);
            });

        // Non-admin users only see reminders they created
        if (!$isAdmin) {
            $query->where('created_by', $user->id);
        }

        $reminders = $query->orderBy('remind_at')->get()->map(function ($r) {
            $lead = $r->lead;
            return [
                'id'              => $r->id,
                'lead_id'         => $r->lead_id,
                'pipeline_id'     => $lead && $lead->pipeline ? $lead->pipeline->id   : null,
                'pipeline_name'   => $lead && $lead->pipeline ? $lead->pipeline->name : null,
                'contact_name'    => $lead && $lead->contact  ? $lead->contact->name  : ($lead->title ?? 'Lead'),
                'lead_title'      => $lead->title ?? null,
                'remind_at'       => $r->remind_at->format('Y-m-d H:i'),
                'remind_at_human' => $r->remind_at->format('h:i A'),
                'details'         => $r->details,
            ];
        });

        return response()->json(['success' => true, 'reminders' => $reminders]);
    }

    public function getReminders(Lead $lead)
    {
        $this->authorizeLeadAccess($lead);
        $user = auth()->user();
        $isAdmin = $this->isAdminUser($user);

        $query = LeadReminder::where('lead_id', $lead->id);

        // Non-admin users only see their own reminders
        if (!$isAdmin) {
            $query->where('created_by', $user->id);
        }

        $reminders = $query->orderBy('remind_at')->get()->map(function ($r) {
            return [
                'id'              => $r->id,
                'remind_at'       => $r->remind_at->format('Y-m-d H:i'),
                'remind_at_human' => $r->remind_at->format('d M Y, h:i A'),
                'details'         => $r->details,
                'status'          => $r->status,
                'created_at'      => $r->created_at->format('d M Y, h:i A'),
            ];
        });

        return response()->json(['success' => true, 'reminders' => $reminders]);
    }

    public function markReminderDone(Lead $lead, LeadReminder $reminder)
    {
        $this->authorizeLeadAccess($lead);
        $user = auth()->user();
        if ($reminder->lead_id !== $lead->id) abort(403);
        if (!$this->isAdminUser($user) && $reminder->created_by !== $user->id) abort(403);

        $reminder->update(['status' => 'done']);

        return response()->json(['success' => true]);
    }

    public function destroyReminder(Lead $lead, LeadReminder $reminder)
    {
        $this->authorizeLeadAccess($lead);
        $user = auth()->user();
        if ($reminder->lead_id !== $lead->id) abort(403);
        if (!$this->isAdminUser($user) && $reminder->created_by !== $user->id) abort(403);

        // Also delete the matching timeline (lead_histories) entry
        LeadHistory::where('lead_id', $lead->id)
            ->where('action', 'reminder_added')
            ->whereJsonContains('meta->reminder_id', $reminder->id)
            ->delete();

        $reminder->delete();

        return response()->json(['success' => true]);
    }

    public function updateLog(UpdateLogRequest $request, Lead $lead, LeadHistory $log)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        if ($log->lead_id !== $lead->id) abort(403);

        $log->update(['description' => $request->content]);

        // Sync with Notes table if applicable
        if ($log->action === 'note_added' && isset($log->meta['note_id'])) {
            \App\BulkGate\Changes\Raw::update(Notes::class, [(int) $log->meta['note_id']],
                fn () => Notes::where('id', $log->meta['note_id'])->update(['note' => $request->content]));
        }

        return response()->json(['success' => true]);
    }

    public function deleteLog(Lead $lead, LeadHistory $log)
    {
        if (!auth()->user()->can('lead.edit')) {
            abort(403);
        }
        $this->authorizeLeadAccess($lead);

        if ($log->lead_id !== $lead->id) abort(403);

        // Prevent note deletion
        if ($log->action === 'note_added') {
            return response()->json([
                'success' => false,
                'message' => 'Notes cannot be deleted.',
            ], 403);
        }

        // When deleting a reminder timeline entry, also delete the lead_reminders record
        if ($log->action === 'reminder_added') {
            $meta = is_array($log->meta) ? $log->meta : json_decode($log->meta, true);
            if (!empty($meta['reminder_id'])) {
                LeadReminder::where('id', $meta['reminder_id'])->where('lead_id', $lead->id)->delete();
            }
        }

        // Same for a standalone report, so it stops counting in the lead's reports.
        if ($log->action === 'report_added') {
            $meta = is_array($log->meta) ? $log->meta : json_decode($log->meta, true);
            if (!empty($meta['report_id'])) {
                FollowupReport::where('id', $meta['report_id'])->where('lead_id', $lead->id)->delete();
            }
        }

        $log->delete();
        return response()->json(['success' => true]);
    }

    public function storeOrder(Request $request, Lead $lead)
    {
        $request->validate([
            'invoice_id' => 'required|string|max:255',
            'order_value' => 'required|numeric|min:0',
            'date' => 'required|date',
        ]);

        $order = $lead->orders()->create([
            'contact_id' => $lead->contact_id,
            'invoice_id' => $request->invoice_id,
            'order_value' => $request->order_value,
            'date' => $request->date,
        ]);

        $total = $lead->orders()->sum('order_value');

        return response()->json([
            'success' => true,
            'total' => $total,
            'order' => [
                'id' => $order->id,
                'invoice_id' => $order->invoice_id,
                'order_value' => $order->order_value,
                'date' => $order->date->format('d M Y'),
            ],
        ]);
    }

    public function getOrders(Lead $lead)
    {
        $orders = $lead->orders()->orderBy('date', 'desc')->get()->map(function ($o) {
            return [
                'id' => $o->id,
                'invoice_id' => $o->invoice_id,
                'order_value' => $o->order_value,
                'date' => $o->date->format('d M Y'),
            ];
        });

        $total = $lead->orders()->sum('order_value');

        return response()->json([
            'success' => true,
            'orders' => $orders,
            'total' => $total,
        ]);
    }

    public function destroyOrder(Lead $lead, LeadOrder $order)
    {
        if ($order->lead_id !== $lead->id) {
            abort(403);
        }

        $order->delete();

        $total = $lead->orders()->sum('order_value');

        return response()->json(['success' => true, 'total' => $total]);
    }
}
