<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use Illuminate\Http\Request;

/**
 * Read-only leads API for outside systems. Public on purpose (no auth):
 * returns every tenant's leads unless narrowed with ?admin_id=.
 */
class LeadApiController extends Controller
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /**
     * GET /api/v1/leads?page=1&per_page=25&admin_id=41
     * All leads with their full contact, newest created first.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'admin_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $leads = Lead::query()
            ->when($validated['admin_id'] ?? null, fn ($q, $adminId) => $q->where('admin_id', $adminId))
            ->with([
                'source', 'pipeline', 'stage', 'assignee', 'tags', 'orders',
                'contact.phones', 'contact.emails',
                'contact.companies.phones', 'contact.companies.emails',
                'contact.source', 'contact.contactType', 'contact.transport',
                'contact.brandings', 'contact.tags', 'contact.datasourceStage', 'contact.creator',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id') // stable order for leads created in the same second
            ->paginate($validated['per_page'] ?? self::DEFAULT_PER_PAGE)
            ->withQueryString();

        return LeadResource::collection($leads);
    }
}
