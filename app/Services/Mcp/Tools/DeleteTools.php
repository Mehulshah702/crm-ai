<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\PiplelineStages;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Contact deletion. Both tools soft-delete — Contact and Lead both use
 * SoftDeletes, so nothing here is unrecoverable — and cascade: deleting a
 * contact also soft-deletes every lead attached to it, so nothing is left
 * pointing at a gone contact.
 */
class DeleteTools
{
    private const ALLOWED_FILTERS = [
        'source_id', 'contact_type_id', 'transport_id', 'branding_id',
        'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination',
    ];

    public function deleteContact(User $admin, array $args): array
    {
        $adminId   = $admin->admin_id ?? $admin->id;
        $contactId = (int) ($args['contact_id'] ?? 0);

        if (!$contactId) {
            throw new McpToolException('contact_id is required.');
        }

        $contact = Contact::where('admin_id', $adminId)->find($contactId);
        if (!$contact) {
            throw new McpToolException("Contact {$contactId} was not found for this tenant.");
        }

        $leadCount = DB::transaction(function () use ($contact) {
            $leadIds = Lead::where('contact_id', $contact->id)->pluck('id');
            if ($leadIds->isNotEmpty()) {
                \App\BulkGate\Changes\Raw::update(Lead::class, $leadIds, fn () => Lead::whereIn('id', $leadIds)->delete());
            }
            $contact->delete();

            return $leadIds->count();
        });

        return [
            'deleted_contact_id' => $contact->id,
            'deleted_leads'      => $leadCount,
        ];
    }

    public function deleteContacts(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('Set confirm=true to run this delete — it can remove many contacts (and their leads) at once.');
        }

        $sourceType = $args['source_type'] ?? null;
        $stageIds   = array_values(array_filter((array) ($args['stage_ids'] ?? []), fn ($id) => is_numeric($id)));

        if (!in_array($sourceType, ['sales', 'datasource'], true) || empty($stageIds)) {
            throw new McpToolException('source_type (sales|datasource) and a non-empty stage_ids array are required.');
        }

        $filters    = $this->sanitizeFilters($args['filters'] ?? []);
        $contactIds = $this->audienceQuery($adminId, $sourceType, $stageIds, $filters)->pluck('id');

        if ($contactIds->isEmpty()) {
            return ['deleted_contacts' => 0, 'deleted_leads' => 0];
        }

        $leadCount = DB::transaction(function () use ($contactIds) {
            $leadIds = Lead::whereIn('contact_id', $contactIds)->pluck('id');
            if ($leadIds->isNotEmpty()) {
                \App\BulkGate\Changes\Raw::update(Lead::class, $leadIds, fn () => Lead::whereIn('id', $leadIds)->delete());
            }
            \App\BulkGate\Changes\Raw::update(Contact::class, $contactIds, fn () => Contact::whereIn('id', $contactIds)->delete());

            return $leadIds->count();
        });

        return [
            'deleted_contacts' => $contactIds->count(),
            'deleted_leads'    => $leadCount,
        ];
    }

    private function audienceQuery(int $adminId, string $sourceType, array $stageIds, array $filters): Builder
    {
        if ($sourceType === 'sales') {
            // A selected stage may be a master stage; expand it to its linked
            // child stages too, matching how bulk send resolves its audience.
            $childStageIds = PiplelineStages::whereIn('master_stage_id', $stageIds)->pluck('id')->all();
            $allStageIds   = array_values(array_unique(array_merge($stageIds, $childStageIds)));

            return Contact::where('admin_id', $adminId)
                ->whereHas('leads', fn ($q) => $q->whereIn('stage_id', $allStageIds))
                ->when(!empty($filters), fn ($q) => $this->applyFilters($q, $filters));
        }

        return Contact::where('admin_id', $adminId)
            ->whereIn('datasource_stage_id', $stageIds)
            ->whereDoesntHave('leads')
            ->when(!empty($filters), fn ($q) => $this->applyFilters($q, $filters));
    }

    private function sanitizeFilters(array $filters): array
    {
        $clean = [];
        foreach (self::ALLOWED_FILTERS as $key) {
            if (!empty($filters[$key])) {
                $clean[$key] = $filters[$key];
            }
        }

        return $clean;
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        foreach (['source_id', 'contact_type_id', 'transport_id', 'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination'] as $col) {
            if (!empty($filters[$col])) {
                $query->where($col, $filters[$col]);
            }
        }

        if (!empty($filters['branding_id'])) {
            $query->whereHas('brandings', fn ($b) => $b->where('brandings.id', $filters['branding_id']));
        }

        return $query;
    }
}
