<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\DataSourceLeads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 2: the change log for leads, contacts, notes and follow-ups. */
class ChangeLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $pipeline;

    private PiplelineStages $new;

    private PiplelineStages $demo;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Origin::reset();
        ChangeLog::reset();
        ChangeEvent::forgetAccounts();

        $this->admin = User::factory()->create(['name' => 'Unicrop Test']);
        $perms = ['lead.view', 'lead.edit', 'pipeline.view'];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web'])->givePermissionTo($perms);
        $this->admin->assignRole('Admin');

        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->new = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->demo = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Demo', 'position' => 2]);

        $this->switchOn($this->admin);
    }

    protected function tearDown(): void
    {
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function switchOn(User $company): void
    {
        config(['bulkgate.flags.change_log' => true]);
        Flags::set($company->id, 'change_log.enabled', true);
    }

    private function contact(string $name = 'Ravi', ?User $company = null): Contact
    {
        $company ??= $this->admin;

        return Contact::create(['name' => $name, 'admin_id' => $company->id, 'created_by' => $company->id]);
    }

    private function lead(string $title = 'Ravi', ?User $company = null): Lead
    {
        $company ??= $this->admin;

        return Lead::create([
            'contact_id' => $this->contact($title, $company)->id, 'title' => $title,
            'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id,
        ]);
    }

    /** @return string[] event types in log order */
    private function types(?int $subjectId = null, string $subject = 'lead'): array
    {
        return ChangeEvent::query()
            ->when($subjectId, fn ($q) => $q->where('subject_type', $subject)->where('subject_id', $subjectId))
            ->orderBy('id')->pluck('event_type')->all();
    }

    private function last(string $type): ChangeEvent
    {
        return ChangeEvent::where('event_type', $type)->orderByDesc('id')->firstOrFail();
    }

    /* ---------------- switches ---------------- */

    public function test_nothing_is_written_while_the_global_switch_is_off(): void
    {
        config(['bulkgate.flags.change_log' => false]);
        $this->lead();

        $this->assertSame(0, ChangeEvent::count());
    }

    public function test_only_companies_with_the_change_log_on_get_rows(): void
    {
        $other = User::factory()->create();
        $this->lead('Mine');
        $this->lead('Theirs', $other);

        $this->assertSame([$this->admin->id], ChangeEvent::distinct()->pluck('company_id')->all());
    }

    /* ---------------- leads ---------------- */

    public function test_lead_created_has_the_full_v2_envelope(): void
    {
        $lead = $this->lead();

        $e = $this->last('lead.created');
        $this->assertSame('lead', $e->subject_type);
        $this->assertSame($lead->id, $e->lead_id);
        $env = $e->envelope();

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $env['id']);
        $this->assertSame('lead.created', $env['event']);
        $this->assertSame(['id' => $this->admin->id, 'name' => 'Unicrop Test'], $env['account']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}\+05:30$/', $env['created_at']);
        $this->assertSame($e->id, $env['sequence']);
        $this->assertSame('system', $env['origin']);
        $this->assertNull($env['bulk_batch_id']);

        $data = $env['data']['lead'];
        foreach (['id', 'title', 'status', 'priority', 'value', 'pipeline', 'stage', 'previous_stage', 'source', 'assigned_to', 'tags', 'contact', 'created_at', 'updated_at'] as $key) {
            $this->assertArrayHasKey($key, $data, $key);
        }
        $this->assertSame(['id' => $this->new->id, 'name' => 'New'], $data['stage']);
        $this->assertSame(['id' => $this->admin->id, 'name' => 'Unicrop Test', 'email' => $this->admin->email], $data['assigned_to']);
        $this->assertSame('Ravi', $data['contact']['name']);
    }

    public function test_origin_and_bulk_batch_come_from_the_context(): void
    {
        Origin::run('import', 'batch-42', fn () => $this->lead());

        $e = $this->last('lead.created');
        $this->assertSame('import', $e->origin);
        $this->assertSame('batch-42', $e->bulk_batch_id);
        $this->assertSame('import', $this->last('contact.created')->origin);
    }

    public function test_a_created_event_is_refreshed_with_details_saved_just_after(): void
    {
        // Like the lead screens: lead first, phones after, all in one transaction.
        DB::transaction(function () {
            $lead = $this->lead();
            ContactCompanyPhone::create(['contact_id' => $lead->contact_id, 'phone' => '919800000001']);

            $this->assertSame([], $this->last('lead.created')->payload['lead']['contact']['phones'], 'not yet refreshed');
        });

        // Refreshed on commit.
        $this->assertSame(['919800000001'], $this->last('lead.created')->payload['lead']['contact']['phones']);
        $this->assertSame(['919800000001'], $this->last('contact.created')->payload['contact']['phones']);
    }

    public function test_a_stage_move_logs_stage_changed_then_updated_with_previous_stage(): void
    {
        $lead = $this->lead();
        $lead->update(['stage_id' => $this->demo->id]);

        $this->assertSame(['lead.created', 'lead.stage_changed', 'lead.updated'], $this->types($lead->id));
        $moved = $this->last('lead.stage_changed')->payload;
        $this->assertSame(['id' => $this->demo->id, 'name' => 'Demo'], $moved['lead']['stage']);
        $this->assertSame(['id' => $this->new->id, 'name' => 'New'], $moved['lead']['previous_stage']);
        $this->assertSame($this->new->id, $moved['previous']['stage_id']);

        $updated = $this->last('lead.updated')->payload;
        $this->assertSame(['stage_id'], $updated['changed_fields']);
        $this->assertSame(['stage_id' => $this->new->id], $updated['previous']);
    }

    public function test_assignment_and_status_changes_have_their_own_events(): void
    {
        $lead = $this->lead();
        $ravi = User::factory()->create(['admin_id' => $this->admin->id, 'name' => 'Ravi Sales']);

        $lead->update(['assigned_to' => $ravi->id]);
        $assigned = $this->last('lead.assigned')->payload;
        $this->assertSame('Ravi Sales', $assigned['lead']['assigned_to']['name']);
        $this->assertSame($this->admin->id, $assigned['previous']['assigned_to']['id']);

        $lead->update(['status' => 'won']);
        $this->assertSame('won', $this->last('lead.status_changed')->payload['transition']);
        $lead->update(['status' => 'open']);
        $reopened = $this->last('lead.status_changed')->payload;
        $this->assertSame('reopened', $reopened['transition']);
        $this->assertSame(['status' => 'won'], $reopened['previous']);
        $lead->update(['status' => 'lost']);
        $this->assertSame('lost', $this->last('lead.status_changed')->payload['transition']);
    }

    public function test_activity_timestamps_alone_are_not_a_change(): void
    {
        $lead = $this->lead();
        $lead->update(['last_activity_at' => now()->addMinute()]);

        $this->assertSame(['lead.created'], $this->types($lead->id));
    }

    public function test_a_manual_edit_in_the_lead_panel_logs_lead_updated_with_changed_fields(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->admin)
            ->putJson("/leads/{$lead->id}", ['title' => 'Ravi Patel', 'value' => 25000])
            ->assertOk();

        $e = $this->last('lead.updated');
        $this->assertSame('user', $e->origin);
        $this->assertEqualsCanonicalizing(['title', 'value'], $e->payload['changed_fields']);
        $this->assertSame('Ravi', $e->payload['previous']['title']);
        $this->assertSame('Ravi Patel', $e->payload['lead']['title']);
        $this->assertEquals(25000, $e->payload['lead']['value']);
    }

    public function test_deleting_a_lead_logs_one_event_even_when_force_deleted_later(): void
    {
        $lead = $this->lead();
        $lead->delete();
        $lead->forceDelete();

        $this->assertSame(['lead.created', 'lead.deleted'], $this->types($lead->id));
        $this->assertFalse($this->last('lead.deleted')->payload['permanent']);
    }

    public function test_a_rolled_back_change_leaves_no_event(): void
    {
        try {
            DB::transaction(function () {
                $this->lead('Ghost');
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException $e) {
        }
        ChangeLog::flushPending();

        $this->assertSame(0, ChangeEvent::count());
    }

    public function test_data_source_leads_are_not_lead_created(): void
    {
        $lead = new Lead(['title' => 'DS']);
        if (! method_exists($lead, 'isDatasource')) {
            $this->markTestSkipped('no Data Source leads in this build');
        }
        $ds = DataSourcePipeline::create(['name' => 'Imports', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $st = DataSourceStage::create(['datasource_pipeline_id' => $ds->id, 'name' => 'Fresh', 'position' => 1]);
        $c = Contact::create(['name' => 'Farmer', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'datasource_stage_id' => $st->id]);
        [$dsLead] = DataSourceLeads::leadFor($c, $this->admin->id);

        $this->assertNotContains('lead.created', $this->types($dsLead->id));
    }

    /* ---------------- contacts ---------------- */

    public function test_contact_events_and_identity_numbers_stay_out(): void
    {
        $c = $this->contact();
        $c->update(['city' => 'Surat', 'pan_no' => 'ABCDE1234F']);
        $c->delete();

        $this->assertSame(['contact.created', 'contact.updated', 'contact.deleted'], $this->types($c->id, 'contact'));
        $updated = $this->last('contact.updated')->payload;
        $this->assertEqualsCanonicalizing(['city', 'pan_no'], $updated['changed_fields']);
        $this->assertArrayNotHasKey('pan_no', $updated['previous']);
        $this->assertArrayNotHasKey('pan_no', $updated['contact']);
        $this->assertStringNotContainsString('ABCDE1234F', json_encode(ChangeEvent::pluck('payload')->all()));
        $this->assertSame('Surat', $updated['contact']['city']);
    }

    /* ---------------- notes ---------------- */

    public function test_notes_carry_the_lead_and_edits_are_logged(): void
    {
        $lead = $this->lead();
        $note = Notes::create(['lead_id' => $lead->id, 'contact_id' => $lead->contact_id, 'created_by' => $this->admin->id, 'note' => 'Called, interested']);
        $note->update(['note' => 'Called, very interested']);

        $created = $this->last('note.created');
        $this->assertSame($lead->id, $created->lead_id);
        $this->assertSame($lead->id, $created->payload['note']['lead_id']);
        $this->assertSame('Called, interested', $created->payload['note']['note']);

        $updated = $this->last('note.updated')->payload;
        $this->assertSame(['note'], $updated['changed_fields']);
        $this->assertSame(['note' => 'Called, interested'], $updated['previous']);
    }

    public function test_a_note_of_a_company_with_the_log_off_is_not_logged(): void
    {
        $other = User::factory()->create();
        $lead = $this->lead('Other', $other);
        Notes::create(['lead_id' => $lead->id, 'created_by' => $other->id, 'note' => 'x']);

        $this->assertSame(0, ChangeEvent::where('event_type', 'note.created')->count());
    }

    /* ---------------- follow-ups ---------------- */

    public function test_followups_created_completed_missed_but_not_reschedule_copies(): void
    {
        $lead = $this->lead();
        $f = Followup::create(['lead_id' => $lead->id, 'stage_id' => $this->new->id, 'type' => 'call', 'title' => 'Call back',
            'followup_date' => now()->addDay(), 'status' => 'pending', 'priority' => 'medium']);
        Followup::create(['lead_id' => $lead->id, 'stage_id' => $this->new->id, 'type' => 'call', 'title' => 'Call back',
            'followup_date' => now()->addDays(2), 'status' => 'pending', 'priority' => 'medium', 'parent_followup_id' => $f->id]);
        $f->update(['status' => 'completed', 'completed_at' => now()]);

        $this->assertSame(['followup.created', 'followup.completed'], ChangeEvent::where('subject_type', 'followup')->orderBy('id')->pluck('event_type')->all());
        $done = $this->last('followup.completed');
        $this->assertSame($lead->id, $done->lead_id);
        $this->assertSame($lead->id, $done->payload['followup']['lead_id']);
        $this->assertSame(['status' => 'pending'], $done->payload['previous']);

        $f->update(['status' => 'missed']);
        $this->assertSame('missed', $this->last('followup.missed')->payload['followup']['status']);
    }

    /* ---------------- legacy webhooks untouched ---------------- */

    public function test_legacy_webhook_deliveries_are_unchanged_with_the_change_log_on(): void
    {
        WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Old', 'url' => 'https://hooks.example.com/x',
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true]);

        $lead = $this->lead();
        $lead->update(['stage_id' => $this->demo->id, 'status' => 'won']);

        $events = WebhookDelivery::orderBy('id')->pluck('event')->all();
        // v1 names only: no lead.status_changed, no v2 envelope fields.
        $this->assertSame(['contact.created', 'lead.created', 'lead.stage_changed', 'lead.updated'], $events);
        $payload = WebhookDelivery::where('event', 'lead.updated')->first()->payload;
        $this->assertSame(['id', 'event', 'created_at', 'account', 'data'], array_keys($payload));
        $this->assertSame(['id', 'name', 'domain'], array_keys($payload['account']));
        $this->assertArrayHasKey('changes', $payload['data']);
        $this->assertArrayNotHasKey('changed_fields', $payload['data']);
    }

    /* ---------------- order and MCP ---------------- */

    public function test_ids_give_a_strict_global_order(): void
    {
        $lead = $this->lead();
        $lead->update(['stage_id' => $this->demo->id]);
        Notes::create(['lead_id' => $lead->id, 'created_by' => $this->admin->id, 'note' => 'n']);

        $seq = ChangeEvent::orderBy('id')->get()->map(fn ($e) => $e->envelope()['sequence'])->all();
        $sorted = $seq;
        sort($sorted);
        $this->assertSame($sorted, $seq);
        $this->assertSame(count($seq), count(array_unique($seq)));
    }

    public function test_a_note_written_through_mcp_has_origin_mcp(): void
    {
        config(['mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);
        $lead = $this->lead();

        $res = $this->withToken('test-master')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'create_lead_note', 'arguments' => [
                'admin_email' => $this->admin->email, 'lead_id' => $lead->id, 'content' => 'From the agent',
            ]],
        ])->assertOk();
        $this->assertArrayNotHasKey('error', $res->json(), json_encode($res->json()));

        $e = $this->last('note.created');
        $this->assertSame('mcp', $e->origin);
        $this->assertSame('From the agent', $e->payload['note']['note']);
    }
}
