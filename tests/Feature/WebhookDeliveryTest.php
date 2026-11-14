<?php

namespace Tests\Feature;

use App\Jobs\SendWebhookJob;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WhatsappMessage;
use App\Services\Webhooks\WaLiteWebhooks;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookSender;
use App\Services\Webhooks\WebhookUrlGuard;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests post to fake URLs; skip the DNS / private-IP check.
        config(['webhooks.allow_private_hosts' => true]);

        // Jobs are not run; each test sends with WebhookSender itself.
        Queue::fake();
    }

    private function endpoint(int $adminId, array $events = ['*']): WebhookEndpoint
    {
        return WebhookEndpoint::create([
            'admin_id' => $adminId,
            'name' => 'Test',
            'url' => "https://hooks.example.com/company-{$adminId}",
            'secret' => 'whsec_test',
            'events' => $events,
            'is_active' => true,
        ]);
    }

    public function test_an_event_only_goes_to_the_company_that_owns_the_record(): void
    {
        $companyA = User::factory()->create();
        $companyB = User::factory()->create();
        $this->endpoint($companyA->id);
        $this->endpoint($companyB->id);

        Contact::create(['name' => 'Ravi', 'admin_id' => $companyA->id]);

        $this->assertSame(1, WebhookDelivery::count());
        $this->assertSame($companyA->id, (int) WebhookDelivery::first()->admin_id);
        $this->assertSame('contact.created', WebhookDelivery::first()->event);
    }

    public function test_unsubscribed_events_are_not_sent(): void
    {
        $company = User::factory()->create();
        $this->endpoint($company->id, ['lead.created']);

        Contact::create(['name' => 'Ravi', 'admin_id' => $company->id]);

        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_request_is_signed_and_marked_delivered(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $company = User::factory()->create();
        $this->endpoint($company->id);

        Contact::create(['name' => 'Ravi', 'admin_id' => $company->id]);
        $delivery = app(WebhookSender::class)->claimAndSend(WebhookDelivery::first()->id);

        $this->assertSame(WebhookDelivery::SUCCESS, $delivery->status);

        Http::assertSent(function (Request $request) {
            $expected = 'sha256='.hash_hmac(
                'sha256',
                $request->header('X-Setu-Timestamp')[0].'.'.$request->body(),
                'whsec_test'
            );

            return $request->header('X-Setu-Signature')[0] === $expected
                && $request->header('X-Setu-Event')[0] === 'contact.created'
                && $request['data']['contact']['name'] === 'Ravi';
        });
    }

    public function test_server_error_is_retried_later(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('down', 503)]);
        $company = User::factory()->create();
        $this->endpoint($company->id);

        Contact::create(['name' => 'Ravi', 'admin_id' => $company->id]);
        $delivery = app(WebhookSender::class)->claimAndSend(WebhookDelivery::first()->id);

        $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
        $this->assertNotNull($delivery->next_attempt_at);
    }

    public function test_a_delivery_is_never_sent_twice(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        $company = User::factory()->create();
        $this->endpoint($company->id);

        Contact::create(['name' => 'Ravi', 'admin_id' => $company->id]);
        $id = WebhookDelivery::first()->id;

        app(WebhookSender::class)->claimAndSend($id);
        $second = app(WebhookSender::class)->claimAndSend($id);

        $this->assertNull($second);
        Http::assertSentCount(1);
    }

    public function test_a_company_cannot_open_another_companys_webhook(): void
    {
        $companyA = User::factory()->create();
        $companyB = User::factory()->create();
        $endpoint = $this->endpoint($companyB->id);

        $companyA->givePermissionTo(Permission::firstOrCreate(['name' => 'webhook.view', 'guard_name' => 'web']));

        $this->actingAs($companyA)
            ->get(route('admin.webhooks.show', $endpoint->id))
            ->assertForbidden();
    }

    // ---- behaviour checks ----
    public function test_stage_change_payload_has_previous_and_new(): void
    {
        $a = User::factory()->create();
        $this->endpoint($a->id, ['lead.stage_changed']);
        $p = Pipeline::create(['name' => 'Sales', 'admin_id' => $a->id]);
        $s1 = PiplelineStages::create(['pipeline_id' => $p->id, 'name' => 'New']);
        $s2 = PiplelineStages::create(['pipeline_id' => $p->id, 'name' => 'Won']);
        $lead = Lead::create(['title' => 'L', 'admin_id' => $a->id, 'pipeline_id' => $p->id, 'stage_id' => $s1->id]);
        $lead->stage; // relation loaded by app code
        $lead->update(['stage_id' => $s2->id]);
        $d = WebhookDelivery::where('event', 'lead.stage_changed')->firstOrFail();
        $this->assertSame('New', $d->payload['data']['previous']['stage']['name']);
        $this->assertSame('Won', $d->payload['data']['lead']['stage']['name']);
        $this->assertSame($s1->id, $lead->stage->id, 'observer must not replace relations loaded by app code');
        $this->assertSame(1, WebhookDelivery::count());
    }

    public function test_lead_updated_lists_changes(): void
    {
        $a = User::factory()->create();
        $this->endpoint($a->id, ['lead.updated', 'lead.priority_changed']);
        $lead = Lead::create(['title' => 'L', 'admin_id' => $a->id, 'priority' => 'low']);
        $lead->update(['priority' => 'high']);
        $u = WebhookDelivery::where('event', 'lead.updated')->firstOrFail();
        $this->assertSame(['from' => 'low', 'to' => 'high'], $u->payload['data']['changes']['priority']);
        $this->assertSame('low', WebhookDelivery::where('event', 'lead.priority_changed')->first()->payload['data']['previous']['priority']);
    }

    public function test_created_payload_refreshed_with_phone_saved_after(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $a = User::factory()->create();
        $this->endpoint($a->id, ['contact.created']);
        $c = Contact::create(['name' => 'Ravi', 'admin_id' => $a->id]);
        ContactCompanyPhone::create(['phone' => '9999', 'contact_id' => $c->id]);
        $d = app(WebhookSender::class)->claimAndSend(WebhookDelivery::first()->id);
        $this->assertSame(['9999'], $d->payload['data']['contact']['phones']);
        Http::assertSent(fn ($r) => $r['data']['contact']['phones'] === ['9999']);
    }

    public function test_rolled_back_transaction_sends_nothing(): void
    {
        $a = User::factory()->create();
        $this->endpoint($a->id);
        try {
            DB::transaction(function () use ($a) {
                Contact::create(['name' => 'X', 'admin_id' => $a->id]);
                throw new \RuntimeException('x');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, WebhookDelivery::count());
        DB::transaction(fn () => Contact::create(['name' => 'Y', 'admin_id' => $a->id]));
        $this->assertSame(1, WebhookDelivery::count());
    }

    public function test_4xx_fails_at_once_and_endpoint_auto_disables(): void
    {
        Http::fake(['*' => Http::response('nope', 404)]);
        config(['webhooks.disable_after_failures' => 2]);
        $a = User::factory()->create();
        $e = $this->endpoint($a->id, ['contact.created']);
        foreach (['A', 'B'] as $n) {
            Contact::create(['name' => $n, 'admin_id' => $a->id]);
        }
        foreach (WebhookDelivery::pluck('id') as $id) {
            $d = app(WebhookSender::class)->claimAndSend($id);
            $this->assertSame('failed', $d->status);
        }
        $e->refresh();
        $this->assertFalse($e->is_active);
        $this->assertNotNull($e->disabled_reason);
        Contact::create(['name' => 'C', 'admin_id' => $a->id]);
        $this->assertSame(2, WebhookDelivery::count(), 'disabled endpoint gets no new deliveries');
    }

    public function test_retry_schedule_and_work_command(): void
    {
        Http::fake(['*' => Http::sequence()->push('down', 503)->push('ok', 200)]);
        $a = User::factory()->create();
        $this->endpoint($a->id, ['contact.created']);
        Contact::create(['name' => 'A', 'admin_id' => $a->id]);
        $id = WebhookDelivery::first()->id;
        $d = app(WebhookSender::class)->claimAndSend($id);
        $this->assertSame('retrying', $d->status);
        $this->travel(2)->minutes();
        Artisan::call('webhooks:work');
        Queue::assertPushedOn('webhooks', SendWebhookJob::class);
        $d = app(WebhookSender::class)->claimAndSend($id);
        $this->assertSame('success', $d->status);
        $this->assertSame(2, $d->attempts);
    }

    public function test_followup_completed_uses_lead_company(): void
    {
        $a = User::factory()->create();
        $this->endpoint($a->id, ['followup.completed']);
        $lead = Lead::create(['title' => 'L', 'admin_id' => $a->id]);
        $f = Followup::create(['lead_id' => $lead->id, 'title' => 'Call', 'status' => 'pending']);
        $f->update(['status' => 'completed']);
        $d = WebhookDelivery::firstOrFail();
        $this->assertSame('followup.completed', $d->event);
        $this->assertSame($a->id, (int) $d->admin_id);
        $this->assertSame('pending', $d->payload['data']['previous']['status']);
    }

    public function test_url_guard_blocks_private(): void
    {
        config(['webhooks.allow_private_hosts' => false]);
        $g = new WebhookUrlGuard;
        foreach (['http://example.com', 'https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://localhost/x', 'https://169.254.169.254/latest', 'https://[::1]/'] as $u) {
            try {
                $g->assertSafe($u);
                $this->fail("allowed $u");
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $g->assertSafe('https://8.8.8.8/hook');
        $this->assertTrue(true);
    }

    // ---- WhatsApp and WALite ----

    public function test_whatsapp_reply_fires_message_received_with_lead(): void
    {
        $company = User::factory()->create();
        $this->endpoint($company->id, ['whatsapp.message.received']);
        $contact = Contact::create(['name' => 'Ravi', 'admin_id' => $company->id]);
        $lead = Lead::create(['title' => 'Ravi lead', 'contact_id' => $contact->id, 'admin_id' => $company->id]);

        WhatsappMessage::create([
            'admin_id' => $company->id, 'lead_id' => $lead->id, 'contact_id' => $contact->id,
            'phone' => '919876543210', 'direction' => 'inbound', 'source' => 'reply',
            'body' => 'Price please', 'status' => 'received', 'provider_message_id' => 'wamid.1',
            'meta' => ['customer_name' => 'Ravi'], 'sent_at' => now(),
        ]);

        $delivery = WebhookDelivery::sole();
        $this->assertSame('whatsapp.message.received', $delivery->event);
        $this->assertSame('Price please', $delivery->payload['data']['message']['body']);
        $this->assertSame('inbound', $delivery->payload['data']['message']['direction']);
        $this->assertSame($lead->id, $delivery->payload['data']['message']['lead']['id']);
    }

    public function test_outbound_whatsapp_fires_sent_but_backfill_does_not(): void
    {
        $company = User::factory()->create();
        $this->endpoint($company->id, ['whatsapp.message.sent', 'whatsapp.message.received']);

        WhatsappMessage::logOutbound(['admin_id' => $company->id, 'phone' => '919800000000', 'source' => 'bulk', 'body' => 'Hi', 'status' => 'sent']);
        WhatsappMessage::create(['admin_id' => $company->id, 'phone' => '919800000001', 'direction' => 'outbound', 'status' => 'sent', 'meta' => ['backfilled' => true]]);

        $this->assertSame(['whatsapp.message.sent'], WebhookDelivery::pluck('event')->all());
    }

    public function test_walite_group_event_via_dispatch_data_reaches_only_its_company(): void
    {
        $companyA = User::factory()->create();
        $companyB = User::factory()->create();
        $this->endpoint($companyA->id, ['walite.group.message.received']);
        $this->endpoint($companyB->id, ['walite.group.message.received']);
        $built = 0;

        DB::transaction(function () use ($companyA, &$built) {
            app(WebhookDispatcher::class)->dispatchData($companyA->id, 'walite.group.message.received', function () use (&$built) {
                $built++;

                return ['group' => ['id' => '1203@g.us', 'name' => 'Dealers'], 'message' => ['body' => 'Stock update']];
            });
            $this->assertSame(0, WebhookDelivery::count(), 'nothing is written before the commit');
        });

        $delivery = WebhookDelivery::sole();
        $this->assertSame($companyA->id, (int) $delivery->admin_id);
        $this->assertSame('Dealers', $delivery->payload['data']['group']['name']);
        $this->assertFalse($delivery->refresh_on_send);
        $this->assertSame(1, $built);

        // No URL for the event: the closure is never even run.
        app(WebhookDispatcher::class)->dispatchData($companyB->id, 'walite.message.received', function () use (&$built) {
            $built++;

            return [];
        });
        $this->assertSame(1, $built);
    }

    // ---- WhatsApp Lite chats and groups ----

    private function waliteNumber(int $adminId): WaLiteAccount
    {
        return WaLiteAccount::create(['admin_id' => $adminId, 'name' => 'Sales 1', 'phone' => '919800000000']);
    }

    public function test_walite_chat_message_fires_for_its_company_but_history_does_not(): void
    {
        $companyA = User::factory()->create();
        $companyB = User::factory()->create();
        $this->endpoint($companyA->id, ['walite.message.received', 'walite.message.sent']);
        $this->endpoint($companyB->id);
        $number = $this->waliteNumber($companyA->id);
        $lead = Lead::create(['title' => 'Ravi', 'admin_id' => $companyA->id]);
        $chat = WaLiteChat::create(['account_id' => $number->id, 'jid' => '919876543210@s.whatsapp.net', 'phone' => '919876543210', 'name' => 'Ravi', 'lead_id' => $lead->id]);

        WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'A1', 'from_me' => false, 'type' => 'text', 'body' => 'Is 50 kg available?', 'sent_at' => now()]);
        WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'A2', 'from_me' => true, 'type' => 'text', 'body' => 'Yes', 'sent_at' => now()]);
        WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'OLD', 'from_me' => false, 'type' => 'text', 'body' => 'old', 'is_history' => true, 'sent_at' => now()]);

        $this->assertSame(['walite.message.received', 'walite.message.sent'], WebhookDelivery::orderBy('id')->pluck('event')->all());
        $received = WebhookDelivery::where('event', 'walite.message.received')->sole();
        $this->assertSame($companyA->id, (int) $received->admin_id);
        $this->assertSame('Is 50 kg available?', $received->payload['data']['message']['body']);
        $this->assertSame('inbound', $received->payload['data']['message']['direction']);
        $this->assertSame('919876543210', $received->payload['data']['chat']['phone']);
        $this->assertSame('Sales 1', $received->payload['data']['number']['name']);
        $this->assertSame($lead->id, $received->payload['data']['lead']['id']);
    }

    public function test_walite_group_message_fires_received_and_sent_but_not_history(): void
    {
        $company = User::factory()->create();
        $other = User::factory()->create();
        $this->endpoint($company->id, ['walite.group.message.received', 'walite.group.message.sent']);
        $this->endpoint($other->id);
        $number = $this->waliteNumber($company->id);
        $groupId = DB::table('walite_groups')->insertGetId(['admin_id' => $company->id, 'jid' => '120363@g.us', 'subject' => 'Dealers Gujarat', 'size' => 48, 'created_at' => now(), 'updated_at' => now()]);
        $row = fn (string $id, bool $fromMe, bool $history = false) => DB::table('walite_group_messages')->insertGetId([
            'group_id' => $groupId, 'wa_message_id' => $id, 'account_id' => $number->id, 'sender_phone' => '919811111111', 'sender_name' => 'Amit',
            'from_me' => $fromMe, 'type' => 'text', 'body' => 'Stock update', 'is_history' => $history, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        WaLiteWebhooks::groupMessage($row('G1', false));
        WaLiteWebhooks::groupMessage($row('G2', true));
        WaLiteWebhooks::groupMessage($row('G3', false, true));
        WaLiteWebhooks::groupMessage(999999);   // unknown id: ignored, no error

        $this->assertSame(['walite.group.message.received', 'walite.group.message.sent'], WebhookDelivery::orderBy('id')->pluck('event')->all());
        $received = WebhookDelivery::where('event', 'walite.group.message.received')->sole();
        $this->assertSame($company->id, (int) $received->admin_id);
        $this->assertSame('Dealers Gujarat', $received->payload['data']['group']['name']);
        $this->assertSame('Amit', $received->payload['data']['message']['sender']['name']);
        $this->assertSame('Sales 1', $received->payload['data']['number']['name']);
    }
}
