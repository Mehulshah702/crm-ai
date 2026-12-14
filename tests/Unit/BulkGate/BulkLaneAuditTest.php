<?php

namespace Tests\Unit\BulkGate;

use App\Services\Mcp\McpToolRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every source that can make many events at once must run through the bulk lane (a bulk batch). This audit lists every
 * scheduled command, every route and every MCP tool whose name says bulk / import / sync / mass / revert, and fails when
 * one appears that nobody has classified: a new one must be tagged (Origin::run / runBatch, Burst::within, the
 * bulkgate.bulk middleware or bulkgate.mcp_bulk_tools) or listed here with the reason it is not bulk.
 * The burst guard (App\BulkGate\Burst) is the safety net for anything this misses.
 */
class BulkLaneAuditTest extends TestCase
{
    /** Scheduled command => how it stays out of the live / normal / low lanes. */
    private const COMMANDS = [
        'followups-manage' => 'tagged: mark-missed step runs in Origin::run (followups-nightly batch)',
        'followups:plan' => 'tagged: --idle is one batch, the minute run turns bulk after 20 (Burst::within)',
        'telecaller:sync-followups' => 'tagged: Burst::within(20)',
        'pro:calls' => 'tagged: Burst::within(20)',
        'pro:nudges' => 'tagged: Burst::within(20)',
        'social:poll' => 'tagged: Burst::within(20)',
        'website:pump' => 'tagged: Burst::within(20)',
        'sync:google-sheets' => 'tagged: one batch per stage turn (Origin::runBatch SHEET_SYNC)',
        'sync:google-drive-sheets' => 'tagged: GoogleSheetSyncService::syncOne runs in Origin::runBatch SHEET_SYNC',
        'walite:automation-tick' => 'tagged: broadcasts run in Origin::run walite-broadcast:<id>; Salesbot replies stay live by design',
        'queue:work' => 'worker: jobs keep the context they were queued with (BulkGateServiceProvider)',
        'webhooks:work' => 'sends existing deliveries, creates no events',
        'webhooks:lag' => 'read only',
        'webhooks:prune' => 'deletes old delivery rows, no events',
        'changes:purge' => 'deletes old change events, no events',
        'txlog:purge' => 'deletes old transaction logs, no events',
        'bulk:work' => 'the bulk lane itself (BulkWorker runs each job in its batch)',
        'webhooks:v2-pump' => 'sends existing v2 items, creates no events except bulk.completed',
        'ops:delivery-health' => 'read only, emails',
        'walite:history-syncs' => 'sends one summary event per sync',
        'night:morning-alert' => 'bell alerts only (a few per company per day), no webhooks or change events',
    ];

    /** Routes that match the pattern but are not bulk, with the reason. */
    private const ROUTES_NOT_BULK = [
        'delivery-health.update' => 'super-admin settings',
        'product.sync' => 'catalogue sync: products have no webhooks / change events',
        'product.api-sources.sync' => 'catalogue sync: products have no webhooks / change events',
        'contact.import.preview' => 'read only',
        'contact.import.store' => 'tagged inside ContactImportService (Origin::run IMPORT)',
        'contact.google-drive.sync' => 'tagged inside GoogleSheetSyncService::syncOne',
        'whatsapp-api-templates.sync' => 'templates: no webhooks / change events',
        'notifications.read_all' => 'bell items only',
        'bulk-action.sms.preview' => 'read only', 'bulk-action.whatsapp.preview' => 'read only', 'bulk-action.email.preview' => 'read only',
        'bulk-action.sms.store' => 'only saves the campaign; sending starts at .start (tagged)',
        'bulk-action.whatsapp.store' => 'only saves the campaign; sending starts at .start (tagged)',
        'bulk-action.email.store' => 'only saves the campaign; sending starts at .start (tagged)',
        'bulk-action.whatsapp.media' => 'file upload',
        'bulk-action.sms.destroy' => 'deletes the campaign record', 'bulk-action.whatsapp.destroy' => 'deletes the campaign record',
        'bulk-action.email.destroy' => 'deletes the campaign record',
        'walite.broadcasts.audience' => 'read only (counts the audience)',
        'walite.broadcasts.store' => 'saves / schedules the broadcast; it is sent by walite:automation-tick (tagged per broadcast)',
        'walite.broadcasts.action' => 'start / pause / resume; the sending is done by walite:automation-tick (tagged per broadcast)',
        'api.v2.bulk.store' => 'the bulk lane API (jobs run in their own batch)',
        'api.v2.bulk.cancel' => 'the bulk lane API',
        'leadmail.send' => 'one lead',
    ];

    /** MCP tools that match the pattern but are not bulk, with the reason. */
    private const TOOLS_NOT_BULK = [
        'bulk_submit' => 'the bulk lane API: the job runs in its own batch',
        'bulk_cancel' => 'the bulk lane API',
        'delete_bulk_batch' => 'deletes a campaign record',
        'sync_changes' => 'read only',
        'sync_email_templates' => 'templates: no webhooks / change events',
        'sync_whatsapp_templates' => 'templates: no webhooks / change events',
        'sync_product_api_sources' => 'catalogue: no webhooks / change events',
        'walite_run_salesbot' => 'bulk when it gets more than one lead (bulkgate.mcp_bulk_tools_when_many)',
        'delete_google_sheet_import' => 'removes the sheet link only',
        'set_google_sheet_import_status' => 'pauses / resumes the sheet link only',
        'walite_delete_template' => 'one template', 'walite_delete_salesbot' => 'one bot', 'walite_delete_message' => 'one message',
        'walite_delete_group_message' => 'one message',
        'walite_broadcast_audience' => 'read only', 'walite_list_broadcasts' => 'read only', 'walite_get_broadcast' => 'read only',
        'walite_broadcast_status' => 'read only',
    ];

    private const PATTERN = '/(^|[._\/-])(bulk|import|sync|mass|revert|broadcast|delete_contacts)/i';

    public function test_every_scheduled_command_is_classified(): void
    {
        $unknown = [];
        foreach (app(Schedule::class)->events() as $event) {
            if (! preg_match("/artisan'?\s+([a-z0-9:_-]+)/i", (string) $event->command, $m)) {
                continue;
            }
            if (! isset(self::COMMANDS[$m[1]])) {
                $unknown[] = $m[1];
            }
        }
        $this->assertSame([], array_values(array_unique($unknown)),
            'A scheduled command is not classified. Tag it (Origin::runBatch / Burst::within) and list it in BulkLaneAuditTest::COMMANDS.');
    }

    public function test_every_mass_change_route_runs_as_a_bulk_batch(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $writes = array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']);
            $name = (string) $route->getName();
            if (! $writes || ! preg_match(self::PATTERN, $route->uri().' '.$name)) {
                continue;
            }
            $tagged = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'bulkgate.bulk'));
            $known = isset(self::ROUTES_NOT_BULK[$name]) || isset(self::ROUTES_NOT_BULK[preg_replace('/^admin\./', '', $name)]);
            if (! $tagged && ! $known) {
                $missing[] = implode('|', $writes).' '.$route->uri().' ('.$name.')';
            }
        }
        $this->assertSame([], $missing, 'Add ->middleware(\'bulkgate.bulk\') to these routes, or list them in ROUTES_NOT_BULK with the reason.');
    }

    public function test_every_bulk_mcp_tool_runs_as_a_bulk_batch(): void
    {
        $bulk = (array) config('bulkgate.mcp_bulk_tools', []);
        $missing = [];
        foreach (app(McpToolRegistry::class)->definitions(true) as $tool) {
            $name = $tool['name'];
            if (! preg_match(self::PATTERN, $name) || preg_match('/^(list_|get_|preview_|bulk_status|bulk_result)/', $name)) {
                continue;
            }
            if (! in_array($name, $bulk, true) && ! isset(self::TOOLS_NOT_BULK[$name])) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing, 'Add these tools to bulkgate.mcp_bulk_tools, or list them in TOOLS_NOT_BULK with the reason.');
    }

    public function test_the_tools_named_in_the_plan_are_bulk(): void
    {
        foreach (['set_stage_followups', 'remove_stage_followups', 'update_builtin_followup_rules', 'set_datasource_stage_connection',
            'update_datasource_pipeline', 'sync_google_sheet_import', 'walite_create_broadcast', 'walite_broadcast_action',
            'delete_automations', 'import_contacts'] as $tool) {
            $this->assertContains($tool, config('bulkgate.mcp_bulk_tools'), $tool);
        }
        $this->assertSame('lead_ids', config('bulkgate.mcp_bulk_tools_when_many.walite_run_salesbot'));
    }
}
