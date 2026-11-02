<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\DataSourcePipeline;
use App\Models\CallFollowupType;
use App\Models\EmailMarketingTemplate;
use App\Models\Lead;
use App\Models\Tag;
use App\Models\Pipeline;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Models\WhatsappApiTemplate;
use App\Services\WhatsappApiService;

/**
 * Read-only lookups a caller needs before it can use the write tools: which
 * pipeline/stage ids exist, and which template ids the bulk-send tools accept.
 */
class CatalogTools
{
    public function listPipelines(User $admin): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        $salesPipelines = Pipeline::where('admin_id', $adminId)
            ->with('stages')
            ->orderBy('name')
            ->get()
            ->map(fn (Pipeline $p) => [
                'id'        => $p->id,
                'name'      => $p->name,
                'is_master' => (bool) $p->is_master,
                'stages'    => $p->stages->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'position' => $s->position,
                ])->values(),
            ])->values();

        $dataSources = DataSourcePipeline::where('admin_id', $adminId)
            ->with('stages')
            ->orderBy('name')
            ->get()
            ->map(fn (DataSourcePipeline $p) => [
                'id'     => $p->id,
                'name'   => $p->name,
                'stages' => $p->stages->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'position' => $s->position,
                ])->values(),
            ])->values();

        return [
            // Use these stage ids with source_type "sales" (create_lead, send_bulk_*).
            'sales_pipelines' => $salesPipelines,
            // Use these stage ids with source_type "datasource" in send_bulk_*.
            'data_sources' => $dataSources,
        ];
    }

    public function listTemplates(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;
        $channel = $args['channel'] ?? null;

        return match ($channel) {
            'sms' => [
                'templates' => SmsTemplate::where('admin_id', $adminId)
                    ->orderBy('name')
                    ->get(['id', 'name', 'provider'])
                    ->values(),
            ],
            'whatsapp' => [
                'templates' => WhatsappApiTemplate::where('admin_id', $adminId)
                    ->orderBy('name')
                    ->get()
                    ->map(fn (WhatsappApiTemplate $t) => [
                        'id'                    => $t->id,
                        'name'                  => $t->name,
                        'requires_header_media' => (bool) (new WhatsappApiService('', ''))->headerMediaFormat(
                            is_array($t->template_components) ? $t->template_components : []
                        ),
                    ])->values(),
            ],
            'email' => [
                'templates' => EmailMarketingTemplate::where('admin_id', $adminId)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->values(),
            ],
            default => throw new McpToolException('channel must be one of: sms, whatsapp, email.'),
        };
    }

    /** Ids the rule and lead tools accept: users, tags, follow-up types, priorities. */
    public function listRuleOptions(User $admin): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        return [
            'users' => User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
                ->orderBy('name')->get(['id', 'name', 'email'])->values(),
            'tags'  => Tag::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name'])->values(),
            // Submission rules match on the type's name.
            'followup_types' => CallFollowupType::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name'])->values(),
            'priorities'     => Lead::PRIORITIES,
        ];
    }
}
