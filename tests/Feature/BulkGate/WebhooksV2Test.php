<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\BulkGate\Webhooks\Models\V2Item;
use App\BulkGate\Webhooks\Models\V2Send;
use App\BulkGate\Webhooks\V2Pump;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 7: webhooks v2 (fair per-company delivery, per-lead order, batches, retries, signing, summaries). */
class WebhooksV2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $pipeline;

    private PiplelineStages $new;

    private PiplelineStages $demo;

    /** What the fake receiver answers; a test may swap it. */
    private \Closure $respond;

    protected function setUp(): void
    {
        parent::setUp();
        Origin::reset();
        ChangeLog::reset();
        ChangeEvent::forgetAccounts();
        OpenWrites::$baseLevel = 1;
        OpenWrites::reset();
        config(['webhooks.allow_private_hosts' => true, 'queue.default' => 'sync',
            'bulkgate.flags.change_log' => true, 'bulkgate.flags.webhooks_v2' => true]);

        $perms = ['webhook.view', 'webhook.create', 'webhook.edit', 'webhook.delete'];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web'])->givePermissionTo($perms);
        $this->admin = $this->company('Unicrop Test');
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->new = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->demo = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Demo', 'position' => 2]);
        $this->respond = fn () => Http::response('ok', 200);
        Http::fake(fn ($request) => ($this->respond)($request));
    }

    protected function tearDown(): void
    {
        OpenWrites::reset();
        OpenWrites::$baseLevel = 0;
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function company(string $name): User
    {
        $u = User::factory()->create(['name' => $name]);
        $u->assignRole('Admin');
        Flags::set($u->id, 'change_log.enabled', true);
        Flags::set($u->id, 'webhooks_v2.enabled', true);

        return $u;
    }

    private function endpoint(?User $company = null, array $attrs = []): WebhookEndpoint
    {
        $company ??= $this->admin;

        return WebhookEndpoint::create($attrs + ['admin_id' => $company->id, 'name' => 'Spark', 'url' => "https://hooks.example.com/{$company->id}",
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true, 'api_version' => 2, 'delivery_mode' => 'single',
            'batch_interval_seconds' => 10, 'batch_max' => 50, 'bulk_events' => 'per_record', 'signature_scheme' => 'v2']);
    }

    private function lead(string $title, ?User $company = null): Lead
    {
        $company ??= $this->admin;
        $c = Contact::create(['name' => $title, 'admin_id' => $company->id, 'created_by' => $company->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id]);
    }

    private function tick(): array
    {
        return app(V2Pump::class)->tick();
    }

    /* ---------------- v1 and v2 side by side ---------------- */

    public function test_a_v2_endpoint_gets_no_legacy_deliveries_and_a_v1_endpoint_no_v2_items(): void
    {
        $v2 = $this->endpoint(null, ['events' => ['lead.created']]);
        $v1 = $this->endpoint(null, ['api_version' => 1, 'url' => 'https://hooks.example.com/v1', 'events' => ['*']]);
        $this->lead('Ravi');

        $this->assertSame([$v1->id], WebhookDelivery::distinct()->pluck('webhook_endpoint_id')->all());
        $this->assertSame([$v2->id], V2Item::distinct()->pluck('endpoint_id')->all());
        $this->assertSame(1, V2Item::count(), 'the event filter is applied');
    }

    public function test_nothing_is_queued_when_v2_is_off_for_the_company(): void
    {
        Flags::set($this->admin->id, 'webhooks_v2.enabled', false);
        $this->endpoint();
        $this->lead('Ravi');

        $this->assertSame(0, V2Item::count());
    }

    /* ---------------- one event per request ---------------- */

    public function test_single_mode_sends_the_v2_envelope_signed_with_both_signatures(): void
    {
        $this->endpoint(null, ['events' => ['lead.created']]);
        $lead = $this->lead('Ravi');
        $this->tick();

        $send = V2Send::sole();
        $this->assertSame([V2Send::SUCCESS, 'single', 'lead.created', 1], [$send->status, $send->kind, $send->event, (int) $send->attempts]);
        $this->assertSame([V2Item::DONE], V2Item::pluck('status')->unique()->values()->all());

        Http::assertSent(function (Request $r) use ($lead, $send) {
            $body = $r->body();
            $t = $r->header('X-Setu-Timestamp')[0];
            $hmac = hash_hmac('sha256', $t.'.'.$body, 'whsec_test');
            $json = json_decode($body, true);

            return $r->header('X-Setu-Signature')[0] === "t={$t},v1={$hmac}"
                && $r->header('X-Setu-Signature-Legacy')[0] === 'sha256='.$hmac
                && $r->header('X-Setu-Event-Id')[0] === $send->uuid
                && $r->header('X-Setu-Event')[0] === 'lead.created'
                && $json['event'] === 'lead.created'
                && $json['data']['lead']['id'] === $lead->id
                && array_keys($json) === ['id', 'event', 'account', 'created_at', 'sequence', 'origin', 'bulk_batch_id', 'data'];
        });
    }

    public function test_the_legacy_signature_scheme_on_a_v2_endpoint(): void
    {
        $this->endpoint(null, ['events' => ['lead.created'], 'signature_scheme' => 'legacy']);
        $this->lead('Ravi');
        $this->tick();

        Http::assertSent(fn (Request $r) => str_starts_with($r->header('X-Setu-Signature')[0], 'sha256=') && ! $r->hasHeader('X-Setu-Signature-Legacy'));
    }

    /* ---------------- retries and order ---------------- */

    public function test_a_failure_is_retried_on_schedule_with_the_same_body_and_id_and_2xx_is_never_retried(): void
    {
        $n = 0;
        $this->respond = function () use (&$n) {
            return ++$n === 1 ? Http::response('down', 503) : Http::response('ok', 200);
        };
        $this->endpoint(null, ['events' => ['lead.created']]);
        $this->lead('Ravi');
        $this->tick();

        $send = V2Send::sole();
        $this->assertSame(V2Send::RETRYING, $send->status);
        $this->assertEqualsWithDelta(now()->addSeconds(30)->timestamp, $send->next_attempt_at->timestamp, 2);
        $this->assertSame(V2Item::IN_FLIGHT, V2Item::sole()->status, 'still in flight while it waits');

        $this->tick();
        $this->assertSame(1, (int) $send->fresh()->attempts, 'not before its time');

        $this->travel(31)->seconds();
        $this->tick();
        $send->refresh();
        $this->assertSame([V2Send::SUCCESS, 2], [$send->status, (int) $send->attempts]);
        $this->assertSame(V2Item::DONE, V2Item::sole()->status);

        $sent = Http::recorded()->map(fn ($p) => [$p[0]->body(), $p[0]->header('X-Setu-Event-Id')[0]])->all();
        $this->assertCount(2, $sent);
        $this->assertSame($sent[0], $sent[1], 'identical body and event id on the retry');

        $this->travel(1)->hours();
        $this->tick();
        $this->assertCount(2, Http::recorded(), 'a delivered event is never sent again');
    }

    public function test_a_4xx_fails_at_once_and_retries_stop_after_the_last_wait(): void
    {
        $this->respond = fn () => Http::response('nope', 400);
        $this->endpoint(null, ['events' => ['lead.created']]);
        $this->lead('A');
        $this->tick();
        $this->assertSame([V2Send::FAILED, 1], [V2Send::sole()->status, (int) V2Send::sole()->attempts]);
        $this->assertSame(V2Item::FAILED, V2Item::sole()->status);

        V2Send::query()->delete();
        V2Item::query()->delete();
        $this->respond = fn () => Http::response('down', 500);
        $this->lead('B');
        foreach ([30, 120, 600, 1800, 7200, 21600] as $wait) {
            $this->tick();
            $this->travel($wait + 1)->seconds();
        }
        $this->tick();
        $send = V2Send::sole();
        $this->assertSame([V2Send::FAILED, 7], [$send->status, (int) $send->attempts]);
    }

    public function test_events_of_one_lead_wait_for_the_earlier_one_but_other_leads_go_on(): void
    {
        config(['bulkgate.webhooks_v2.endpoint_inflight' => 5]);
        $calls = 0;
        $this->respond = function () use (&$calls) {
            return ++$calls === 1 ? Http::response('down', 503) : Http::response('ok', 200);
        };
        $this->endpoint(null, ['events' => ['lead.created', 'lead.stage_changed']]);
        $a = $this->lead('A');                    // first send fails → retrying
        $this->tick();
        $a->update(['stage_id' => $this->demo->id]);
        $b = $this->lead('B');
        $this->tick();

        $sentLeads = Http::recorded()->map(fn ($p) => [json_decode($p[0]->body(), true)['event'], json_decode($p[0]->body(), true)['data']['lead']['id']])->all();
        $this->assertSame([['lead.created', $a->id], ['lead.created', $b->id]], $sentLeads, "A's stage change waits behind A's failed create");

        $this->travel(31)->seconds();
        $this->tick();   // A's create retried and delivered
        $this->tick();   // now A's stage change may go
        $events = Http::recorded()->map(fn ($p) => json_decode($p[0]->body(), true)['event'].'#'.json_decode($p[0]->body(), true)['data']['lead']['id'])->all();
        $this->assertSame(['lead.created#'.$a->id, 'lead.created#'.$b->id, 'lead.created#'.$a->id, 'lead.stage_changed#'.$a->id], $events);
    }

    /* ---------------- fairness ---------------- */

    public function test_a_company_with_thousands_waiting_does_not_hold_up_another(): void
    {
        Queue::fake();   // sends stay open, so the in-flight cap is what limits a company
        $busy = $this->company('Busy Co');
        $this->endpoint($busy, ['events' => ['lead.created']]);
        $this->endpoint(null, ['events' => ['lead.created']]);
        for ($i = 0; $i < 20; $i++) {
            $this->lead("Busy {$i}", $busy);
        }
        $this->lead('Mine');

        $this->tick();

        $this->assertSame(2, V2Send::where('company_id', $busy->id)->count(), 'capped at 2 in flight');
        $this->assertSame(1, V2Send::where('company_id', $this->admin->id)->count(), 'the other company is served in the same tick');
        $this->assertSame(18, V2Item::where('company_id', $busy->id)->where('status', V2Item::PENDING)->count());
    }

    /* ---------------- batches ---------------- */

    public function test_batch_mode_waits_for_the_interval_then_posts_one_batch(): void
    {
        $this->endpoint(null, ['events' => ['lead.created'], 'delivery_mode' => 'batch', 'batch_interval_seconds' => 10]);
        $a = $this->lead('A');
        $b = $this->lead('B');
        $this->tick();
        Http::assertNothingSent();

        $this->travel(11)->seconds();
        $this->tick();
        $send = V2Send::sole();
        $this->assertSame(['batch', 2, V2Send::SUCCESS], [$send->kind, (int) $send->item_count, $send->status]);
        Http::assertSent(function (Request $r) use ($a, $b, $send) {
            $json = json_decode($r->body(), true);

            return $r->header('X-Setu-Batch-Id')[0] === $send->uuid && $json['batch_id'] === $send->uuid
                && $json['account']['id'] === $this->admin->id
                && array_map(fn ($e) => $e['data']['lead']['id'], $json['events']) === [$a->id, $b->id];
        });
    }

    public function test_a_full_batch_goes_without_waiting(): void
    {
        $this->endpoint(null, ['events' => ['lead.created'], 'delivery_mode' => 'batch', 'batch_max' => 2]);
        $this->lead('A');
        $this->lead('B');
        $this->lead('C');
        $this->tick();

        $this->assertSame([2], V2Send::pluck('item_count')->map(fn ($n) => (int) $n)->all());
    }

    /* ---------------- bulk summary ---------------- */

    public function test_summary_mode_gets_one_bulk_completed_with_a_signed_result_file(): void
    {
        $summary = $this->endpoint(null, ['bulk_events' => 'summary', 'events' => ['lead.created', 'bulk.completed']]);
        $perRecord = $this->endpoint(null, ['url' => 'https://hooks.example.com/per-record', 'events' => ['lead.created']]);

        $batch = Origin::runBatch('import', function ($id) {
            $this->lead('Imp 1');
            $this->lead('Imp 2');

            return $id;
        });
        $this->lead('Live');
        $this->tick();

        $this->assertSame(2, V2Item::where('endpoint_id', $summary->id)->where('status', V2Item::SKIPPED)->count());
        $this->assertSame(3, V2Item::where('endpoint_id', $perRecord->id)->where('status', V2Item::DONE)->count());
        $this->assertSame(0, ChangeEvent::where('event_type', 'bulk.completed')->count(), 'not before the batch is quiet');

        $this->travel(61)->seconds();
        $this->tick();   // sums up the batch
        $this->tick();   // sends bulk.completed

        $done = ChangeEvent::where('event_type', 'bulk.completed')->sole();
        $this->assertSame($batch, $done->bulk_batch_id);
        $data = $done->payload['bulk'];
        $this->assertSame(['contact.created' => 2, 'lead.created' => 2], $data['counts']);
        $this->assertSame(4, $data['total']);
        $this->assertSame('import', $data['origin']);

        $sentToSummary = Http::recorded()->filter(fn ($p) => $p[0]->url() === $summary->url)->map(fn ($p) => json_decode($p[0]->body(), true)['event'])->values()->all();
        $this->assertSame(['lead.created', 'bulk.completed'], $sentToSummary, 'only the live lead, then the summary');

        $lines = array_filter(explode("\n", $this->get($data['result_file_url'])->assertOk()->streamedContent()));
        $this->assertCount(4, $lines);
        $this->assertSame($batch, json_decode($lines[0], true)['bulk_batch_id']);
        $this->get($data['result_file_url'].'x')->assertForbidden();
    }

    /* ---------------- admin screen ---------------- */

    public function test_the_admin_form_shows_and_saves_v2_only_when_it_is_switched_on(): void
    {
        $this->actingAs($this->admin)->get(route('admin.webhooks.create'))->assertOk()->assertSee('Webhooks v2');

        $this->actingAs($this->admin)->post(route('admin.webhooks.store'), [
            'name' => 'Spark', 'url' => 'https://hooks.example.com/spark', 'is_active' => 1,
            'api_version' => 2, 'delivery_mode' => 'batch', 'batch_interval_seconds' => 15, 'batch_max' => 40,
            'bulk_events' => 'summary', 'signature_scheme' => 'v2', 'events_v2' => ['lead.created', 'bulk.completed'],
        ])->assertRedirect();
        $ep = WebhookEndpoint::where('name', 'Spark')->sole();
        $this->assertSame([2, 'batch', 15, 40, 'summary', 'v2', ['lead.created', 'bulk.completed']],
            [$ep->api_version, $ep->delivery_mode, $ep->batch_interval_seconds, $ep->batch_max, $ep->bulk_events, $ep->signature_scheme, $ep->events]);

        Flags::set($this->admin->id, 'webhooks_v2.enabled', false);
        $this->actingAs($this->admin)->get(route('admin.webhooks.create'))->assertOk()->assertDontSee('Webhooks v2');
        $this->actingAs($this->admin)->post(route('admin.webhooks.store'), [
            'name' => 'No', 'url' => 'https://hooks.example.com/no', 'api_version' => 2, 'events_v2' => ['lead.created'],
        ])->assertSessionHasErrors('api_version');

        // The classic form still works exactly as before.
        $this->actingAs($this->admin)->post(route('admin.webhooks.store'), [
            'name' => 'Classic', 'url' => 'https://hooks.example.com/classic', 'is_active' => 1, 'events' => ['lead.created'],
        ])->assertRedirect();
        $classic = WebhookEndpoint::where('name', 'Classic')->sole();
        $this->assertSame([1, ['lead.created'], 'legacy'], [(int) $classic->api_version, $classic->events, $classic->signature_scheme]);
    }
}
