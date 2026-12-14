<?php

namespace Tests\Unit;

use App\CallFollowups\Telecaller\LeadPusher;
use App\CallFollowups\Telecaller\LeadStatusMap;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use App\Telecaller\Models\TelecallerSetting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SetuCRM → Telecaller lead sync (app/CallFollowups/Telecaller/LeadPusher, LeadStatusMap): a company's pipeline leads are sent
 * to POST /api/v1/crm/leads on the Telecaller server. docs/telecaller-lead-sync.md.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/TelecallerLeadSyncTest.php
 */
class TelecallerLeadSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $ravi;
    private Pipeline $pipeline;
    /** @var array<string, PiplelineStages> */
    private array $stages = [];
    private int $n = 0;
    /** What Telecaller answers instead of "created" for every lead (see setUp). */
    private ?\Closure $answer = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        Cache::flush();
        config(['telecaller.api_url' => 'https://tele.test', 'telecaller.api_token' => 'tcrm_token', 'telecaller.webhook_secret' => 'whsec_secret']);

        $this->admin = User::factory()->create(['name' => 'Unicrop IT', 'email' => 'admin@unicropit.test']);
        $this->ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->admin->id, 'phone' => '9000000001']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        foreach (['DATABASE', 'CNR', 'INITIAL CONTACT', 'DISCUSSION', 'NOT INTERESTED'] as $i => $name) {
            $this->stages[$name] = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => $name, 'position' => $i + 1]);
        }

        $this->switchOn();
        // Telecaller answers "created" for every lead it is sent. A test that needs another answer sets $this->answer
        // (a later Http::fake() cannot replace this one: the first stub that matches wins).
        Http::fake(['tele.test/api/v1/crm/leads' => fn (Request $r) => $this->answer
            ? ($this->answer)($r)
            : Http::response([
                'success' => true,
                'results' => collect($r->data()['leads'])->map(fn ($l) => ['id' => $l['id'], 'lead_id' => 9000 + $l['id'], 'result' => 'created', 'error' => null])->all(),
            ])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        LeadPusher::forgetCache();
        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------ helpers

    private function switchOn(bool $on = true): void
    {
        TelecallerSetting::forAdmin($this->admin->id)->forceFill(['enabled' => true, 'push_leads' => $on])->save();
        LeadPusher::forgetCache();
    }

    private function lead(array $over = [], bool $withPhone = true, string $stage = 'DATABASE'): Lead
    {
        $this->n++;
        $contact = Contact::create(['name' => 'Customer '.$this->n, 'city' => 'Pune', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        if ($withPhone) {
            ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+9198765'.str_pad((string) $this->n, 5, '0', STR_PAD_LEFT), 'type' => 'Personal']);
        }

        return Lead::create($over + [
            'contact_id' => $contact->id, 'title' => 'Lead '.$this->n, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stages[$stage]->id,
            'admin_id' => $this->admin->id, 'assigned_to' => $this->ravi->id, 'status' => 'open', 'priority' => 'medium',
        ]);
    }

    private function pushLeads(): array
    {
        return app(LeadPusher::class)->run();
    }

    /** @return array<int, array> every lead payload sent to Telecaller so far, in order */
    private function sent(): array
    {
        return collect(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/v1/crm/leads')))
            ->flatMap(fn ($pair) => $pair[0]->data()['leads'])->values()->all();
    }

    private function posts(): int
    {
        return count(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/v1/crm/leads')));
    }

    private function ledger(Lead $lead): ?object
    {
        return DB::table('telecaller_lead_sync')->where('lead_id', $lead->id)->first();
    }

    // ------------------------------------------------------------------------------- stage → status

    public function test_unicrops_stages_map_to_the_agreed_statuses(): void
    {
        $expected = [
            'DATABASE' => 'new', 'CNR' => 'new', 'INITIAL CONTACT' => 'contacted', 'DISCUSSION' => 'interested', 'SAMPLE REQUEST' => 'interested',
            'PI GENERATED' => 'interested', 'ORDER STARTED' => 'converted', 'REGULAR CUSTOMER' => 'converted', 'IRREGULAR CUSTOMER' => 'converted',
            'PURCHASE LATER' => 'follow_up', 'NOT INTERESTED' => 'lost', 'EXTRA DATABASE' => 'new',
        ];
        foreach ($expected as $stage => $status) {
            $this->assertSame($status, LeadStatusMap::forStage($stage), $stage);
        }
        $this->assertSame('contacted', LeadStatusMap::forStage('  Initial Contact '), 'case and spaces do not matter');
    }

    public function test_other_stage_names_use_keywords_and_a_stage_nothing_matches_leaves_the_status_alone(): void
    {
        $this->assertSame('lost', LeadStatusMap::forStage('Closed Lost'));
        $this->assertSame('lost', LeadStatusMap::forStage('Not interested at all'), '"not interested" must not read as "interested"');
        $this->assertSame('converted', LeadStatusMap::forStage('Closed Won'));
        $this->assertSame('follow_up', LeadStatusMap::forStage('Call back later'));
        $this->assertNull(LeadStatusMap::forStage('Warehouse border check'), '"order" is not in "border"');
        $this->assertNull(LeadStatusMap::forStage('Something else'));
        $this->assertNull(LeadStatusMap::forStage(null));
    }

    public function test_a_companys_own_choice_wins_and_keep_means_leave_it(): void
    {
        $custom = ['cnr' => 'contacted', 'discussion' => 'keep', 'weird stage' => 'lost'];

        $this->assertSame('contacted', LeadStatusMap::forStage('CNR', $custom));
        $this->assertNull(LeadStatusMap::forStage('Discussion', $custom));
        $this->assertSame('lost', LeadStatusMap::forStage('Weird stage', $custom));
        $this->assertSame('new', LeadStatusMap::forStage('Database', $custom), 'the rest follow the defaults');
        $this->assertNull(LeadStatusMap::forStage('Database', ['database' => 'nonsense']));
    }

    public function test_the_settings_table_lists_each_stage_name_once_across_pipelines_without_data_source_ones(): void
    {
        $second = Pipeline::create(['name' => 'Team A', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        PiplelineStages::create(['pipeline_id' => $second->id, 'name' => 'Discussion', 'position' => 1]);     // same name, other case
        PiplelineStages::create(['pipeline_id' => $second->id, 'name' => 'Sample Request', 'position' => 2]);

        $rows = collect(LeadStatusMap::table($this->admin->id, ['cnr' => 'keep']))->keyBy('key');

        $this->assertSame(6, $rows->count());   // 5 + "sample request"
        $this->assertSame('interested', $rows['sample request']['status']);
        $this->assertSame(['keep', true], [$rows['cnr']['status'], $rows['cnr']['custom']]);
        $this->assertFalse($rows['database']['custom']);
    }

    // ------------------------------------------------------------------------------- the push

    public function test_a_new_lead_is_queued_by_the_observer_and_sent_with_everything_telecaller_shows(): void
    {
        $source = Source::create(['name' => 'Website', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $lead = $this->lead(['source_id' => $source->id], true, 'INITIAL CONTACT');
        ContactCompanyEmail::create(['contact_id' => $lead->contact_id, 'email' => 'ravi@farm.test', 'type' => 'Personal']);
        ContactCompany::create(['contact_id' => $lead->contact_id, 'name' => 'Ravi Agro', 'position' => 1]);

        $this->assertSame('dirty', $this->ledger($lead)->status);
        $this->assertSame(['queued' => 0, 'sent' => 1, 'failed' => 0], $this->pushLeads());

        $payload = $this->sent()[0];
        $this->assertSame($lead->id, $payload['id']);
        $this->assertSame(['Customer 1', ['+919876500001'], 'ravi@farm.test', 'Ravi Agro', 'Pune', 'Website'],
            [$payload['name'], $payload['phones'], $payload['email'], $payload['company'], $payload['city'], $payload['source']]);
        $this->assertSame(['Sales', 'INITIAL CONTACT', 'contacted', false], [$payload['pipeline'], $payload['stage'], $payload['status'], $payload['deleted']]);
        $this->assertSame(['id' => $this->ravi->id, 'name' => 'Ravi', 'phone' => '9000000001'], $payload['assignee']);

        $row = $this->ledger($lead);
        $this->assertSame(['sent', $this->stages['INITIAL CONTACT']->id, 9000 + $lead->id], [$row->status, (int) $row->stage_id, (int) $row->telecaller_lead_id]);
        $this->assertNotNull($row->payload_hash);

        // Signed like every other push to Telecaller.
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Setu-Signature') && $r->hasHeader('X-Setu-Timestamp') && $r->hasHeader('Authorization')
            && $r->data()['company']['setucrm_admin_email'] === 'admin@unicropit.test');
    }

    public function test_nothing_is_queued_or_sent_while_the_company_has_lead_sync_off(): void
    {
        $this->switchOn(false);
        $lead = $this->lead();

        $this->assertNull($this->ledger($lead));
        $this->assertSame(['queued' => 0, 'sent' => 0, 'failed' => 0], $this->pushLeads());
        $this->assertSame(0, $this->posts());
    }

    public function test_a_lead_that_did_not_change_is_not_sent_again(): void
    {
        $lead = $this->lead();
        $this->pushLeads();

        $lead->update(['priority' => 'high']);       // something Telecaller does not show
        $this->assertSame(['queued' => 0, 'sent' => 0, 'failed' => 0], $this->pushLeads());

        $this->assertSame(1, $this->posts());
        $this->assertSame('sent', $this->ledger($lead)->status);
    }

    public function test_the_status_is_only_sent_when_the_stage_changed(): void
    {
        $lead = $this->lead(['assigned_to' => $this->ravi->id], true, 'DATABASE');
        $this->pushLeads();
        $this->assertSame('new', $this->sent()[0]['status']);

        // A name change: Telecaller keeps the status its callers chose.
        $lead->contact->update(['name' => 'Ravi Sharma']);
        $this->pushLeads();
        $this->assertSame(['Ravi Sharma', null], [$this->sent()[1]['name'], $this->sent()[1]['status']]);

        // A stage change: the status follows.
        $lead->update(['stage_id' => $this->stages['DISCUSSION']->id]);
        $this->pushLeads();
        $this->assertSame(['DISCUSSION', 'interested'], [$this->sent()[2]['stage'], $this->sent()[2]['status']]);

        // A company's own mapping is used.
        TelecallerSetting::forAdmin($this->admin->id)->forceFill(['lead_status_map' => ['not interested' => 'follow_up']])->save();
        $lead->update(['stage_id' => $this->stages['NOT INTERESTED']->id]);
        $this->pushLeads();
        $this->assertSame('follow_up', $this->sent()[3]['status']);
    }

    public function test_a_change_of_the_contacts_phone_or_owner_goes_out(): void
    {
        $lead = $this->lead();
        $this->pushLeads();
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:10:00'));
        $this->pushLeads();                                    // a quiet run: the catch-up window moves past the lead
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:20:00'));

        ContactCompanyPhone::where('contact_id', $lead->contact_id)->update(['phone' => '+919000011111']);
        $this->pushLeads();
        $this->assertSame(1, $this->posts(), 'a query update fires no event and does not touch the lead: only the nightly --full run finds it');

        ContactCompanyPhone::where('contact_id', $lead->contact_id)->first()->update(['phone' => '+919000022222']);
        $this->pushLeads();
        $this->assertSame(['+919000022222'], $this->sent()[1]['phones']);

        $asha = User::factory()->create(['name' => 'Asha', 'admin_id' => $this->admin->id, 'phone' => '9000000002']);
        $lead->update(['assigned_to' => $asha->id]);
        $this->pushLeads();
        $this->assertSame('9000000002', $this->sent()[2]['assignee']['phone']);
        $this->assertNull($this->sent()[2]['status'], 'the owner changed, the stage did not');
    }

    public function test_a_lead_with_no_phone_is_skipped_and_goes_out_once_it_has_one(): void
    {
        $lead = $this->lead([], false);
        $this->assertSame(['queued' => 0, 'sent' => 0, 'failed' => 0], $this->pushLeads());
        $this->assertSame(0, $this->posts());
        $this->assertSame('skipped', $this->ledger($lead)->status);

        ContactCompanyPhone::create(['contact_id' => $lead->contact_id, 'phone' => '9876500099', 'type' => 'Personal']);
        $this->pushLeads();

        $this->assertSame(1, $this->posts());
        $this->assertSame('sent', $this->ledger($lead)->status);
    }

    public function test_a_deleted_lead_is_reported_and_one_deleted_before_it_was_sent_is_not(): void
    {
        $sent = $this->lead();
        $this->pushLeads();
        $sent->delete();
        $this->pushLeads();
        $this->assertSame([true, $sent->id], [$this->sent()[1]['deleted'], $this->sent()[1]['id']]);

        $never = $this->lead();
        $never->delete();
        $this->pushLeads();
        $this->assertSame(2, $this->posts(), 'Telecaller never had it: nothing to say');
        $this->assertSame('skipped', $this->ledger($never)->status);

        // Restored: it comes back as a normal lead.
        $sent->restore();
        $this->pushLeads();
        $this->assertFalse($this->sent()[2]['deleted']);
    }

    public function test_a_lead_deleted_for_good_is_reported_too(): void
    {
        $lead = $this->lead();
        $this->pushLeads();

        $lead->forceDelete();
        $this->pushLeads();

        $this->assertSame([true, $lead->id], [$this->sent()[1]['deleted'], $this->sent()[1]['id']]);
    }

    public function test_data_source_leads_are_not_sent(): void
    {
        $mirror = Pipeline::create(['name' => 'Data Source', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        DB::table('pipelines')->where('id', $mirror->id)->update(['datasource_pipeline_id' => DB::table('data_source_pipelines')->insertGetId([
            'name' => 'Website forms', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ])]);
        $stage = PiplelineStages::create(['pipeline_id' => $mirror->id, 'name' => 'contact form', 'position' => 1]);
        $this->lead(['pipeline_id' => $mirror->id, 'stage_id' => $stage->id]);
        $normal = $this->lead();

        $this->pushLeads();

        $this->assertSame([$normal->id], collect($this->sent())->pluck('id')->all());
    }

    // ------------------------------------------------------------------------------- the catch-up

    public function test_the_catch_up_finds_leads_made_or_changed_without_a_model_event(): void
    {
        $known = $this->lead();
        $this->pushLeads();
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00'));

        // A bulk insert (an import) and a bulk update: neither fires an observer.
        $contactId = Contact::create(['name' => 'Imported', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id])->id;
        ContactCompanyPhone::create(['contact_id' => $contactId, 'phone' => '9876500777', 'type' => 'Personal']);
        $importedId = DB::table('leads')->insertGetId(['contact_id' => $contactId, 'title' => 'Imported', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stages['CNR']->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium', 'created_at' => now(), 'updated_at' => now()]);
        Lead::withoutGlobalScopes()->whereKey($known->id)->update(['stage_id' => $this->stages['DISCUSSION']->id, 'updated_at' => now()]);

        $r = $this->pushLeads();

        $this->assertSame(2, $r['queued']);
        $sent = collect($this->sent())->skip(1)->keyBy('id');
        $this->assertSame(['interested', 'new'], [$sent[$known->id]['status'], $sent[$importedId]['status']]);
    }

    public function test_switching_the_sync_on_sends_the_leads_that_were_already_there(): void
    {
        $this->switchOn(false);
        $a = $this->lead();
        $b = $this->lead();
        $this->assertSame(0, $this->pushLeads()['sent']);

        $this->switchOn(true);
        $r = $this->pushLeads();

        $this->assertSame([2, 2], [$r['queued'], $r['sent']]);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], collect($this->sent())->pluck('id')->all());
    }

    public function test_a_hundred_leads_go_in_one_request_and_the_rest_in_the_next(): void
    {
        foreach (range(1, 150) as $i) {
            $this->lead();
        }

        $r = $this->pushLeads();

        $this->assertSame(150, $r['sent']);
        $this->assertSame([100, 50], collect(Http::recorded(fn (Request $q) => str_ends_with($q->url(), '/crm/leads')))->map(fn ($p) => count($p[0]->data()['leads']))->all());
    }

    public function test_only_one_sender_runs_at_a_time(): void
    {
        $this->lead();
        $lock = Cache::lock('telecaller_lead_push', 60);
        $this->assertTrue($lock->get());     // another run (the nightly --full, say) is sending

        $this->assertSame(0, $this->pushLeads()['sent']);
        $this->assertSame(0, $this->posts());

        $lock->release();
        $this->assertSame(1, $this->pushLeads()['sent']);
    }

    // ------------------------------------------------------------------------------- failures

    public function test_a_failed_send_is_retried_later_with_a_back_off_and_keeps_the_status_to_send(): void
    {
        $lead = $this->lead([], true, 'DISCUSSION');
        $this->answer = fn () => Http::response(['message' => 'down'], 500);

        $this->assertSame(['queued' => 0, 'sent' => 0, 'failed' => 1], $this->pushLeads());
        $row = $this->ledger($lead);
        $this->assertSame(['failed', 1, 500], [$row->status, (int) $row->attempts, (int) $row->response_status]);
        $this->assertNull($row->stage_id, 'Telecaller never heard of the stage: the status is still to be sent');

        $this->assertSame(0, $this->pushLeads()['failed'], 'not before its time');

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:02:00'));
        $this->answer = null;                                  // Telecaller is back
        $this->assertSame(1, $this->pushLeads()['sent']);
        $this->assertSame('interested', collect($this->sent())->last()['status']);
        $this->assertSame('sent', $this->ledger($lead)->status);
    }

    public function test_a_lead_telecaller_skips_is_not_retried_until_it_changes(): void
    {
        $lead = $this->lead();
        $this->answer = fn () => Http::response(['success' => true, 'results' => [['id' => $lead->id, 'lead_id' => null, 'result' => 'skipped', 'error' => 'The number already belongs to SetuCRM lead #7 here.']]]);

        $this->pushLeads();

        $row = $this->ledger($lead);
        $this->assertSame('skipped', $row->status);
        $this->assertStringContainsString('already belongs', $row->last_error);
        $this->assertSame(0, $this->pushLeads()['sent']);
        $this->assertSame(1, $this->posts());
    }

    // ------------------------------------------------------------------------------- the command

    public function test_the_resend_option_sends_every_lead_again_with_its_status(): void
    {
        $lead = $this->lead([], true, 'DISCUSSION');
        $this->pushLeads();
        $this->assertSame(1, $this->posts());

        $this->artisan('telecaller:sync-leads', ['--resend' => true])->assertExitCode(0);

        $this->assertSame(2, $this->posts());
        $this->assertSame(['interested', $lead->id], [$this->sent()[1]['status'], $this->sent()[1]['id']]);
    }

    public function test_the_follow_up_command_sends_leads_before_follow_ups(): void
    {
        $lead = $this->lead();

        $this->artisan('telecaller:sync-followups')->assertExitCode(0);

        $this->assertSame([$lead->id], collect($this->sent())->pluck('id')->all());
    }

    public function test_the_command_says_so_when_no_company_has_lead_sync_on(): void
    {
        $this->switchOn(false);

        $this->artisan('telecaller:sync-leads')->expectsOutputToContain('switched on')->assertExitCode(0);
    }

    // ------------------------------------------------------------------------------- settings page

    public function test_the_settings_page_shows_the_switch_the_counts_and_every_stage_with_its_status(): void
    {
        $lead = $this->lead([], true, 'DISCUSSION');
        $this->pushLeads();
        TelecallerSetting::forAdmin($this->admin->id)->forceFill(['lead_status_map' => ['cnr' => 'contacted']])->save();

        $this->actingAs($this->admin)->get(route('telecaller.settings'))->assertOk()
            ->assertSee('Send pipeline leads to Telecaller')->assertSee('Which Telecaller status each stage shows as')
            ->assertSee('name="push_leads"', false)->assertSee('sent: 1')->assertSee('admin@unicropit.test')
            ->assertSee('INITIAL CONTACT')->assertSee('changed');       // CNR is marked as changed from the default
        $this->assertSame(5, substr_count($this->actingAs($this->admin)->get(route('telecaller.settings'))->getContent(), '[key]" value="'));
    }

    public function test_saving_the_settings_page_switches_the_sync_on_and_keeps_only_the_changed_statuses(): void
    {
        $this->switchOn(false);
        $rows = LeadStatusMap::table($this->admin->id);
        $form = [];
        foreach ($rows as $i => $row) {
            $form[$i] = ['key' => $row['key'], 'status' => $row['key'] === 'cnr' ? 'contacted' : $row['status']];
        }

        $this->actingAs($this->admin)->post(route('telecaller.settings.update'), ['enabled' => 1, 'push_leads' => 1, 'lead_status' => $form])
            ->assertRedirect(route('telecaller.settings'));

        $setting = TelecallerSetting::where('admin_id', $this->admin->id)->first();
        $this->assertTrue($setting->push_leads);
        $this->assertSame(['cnr' => 'contacted'], $setting->lead_status_map);
        $this->assertTrue(LeadPusher::enabledFor($this->admin->id));

        // Unticked and back to the defaults: off, and no map kept.
        $form[array_search('cnr', array_column($rows, 'key'))]['status'] = 'new';
        $this->actingAs($this->admin)->post(route('telecaller.settings.update'), ['enabled' => 1, 'push_leads' => 0, 'lead_status' => $form])->assertRedirect();
        $setting->refresh();
        $this->assertFalse($setting->push_leads);
        $this->assertNull($setting->lead_status_map);
    }
}
