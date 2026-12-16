<?php

namespace Tests\Unit;

use App\Exceptions\McpToolException;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notification;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\McpToolRegistry;
use App\Services\Mcp\Tools\NightAiTools;
use App\Telecaller\Models\TelecallerCall;
use App\Telecaller\Models\TelecallerLink;
use App\Telecaller\Models\TelecallerSetting;
use App\Telecaller\Services\NightAlerts;
use App\Telecaller\Services\NightCalls;
use App\Telecaller\Services\NightSettings;
use App\Telecaller\Services\NightTextSender;
use App\Telecaller\Services\Receiver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Night AI, SetuCRM side: the settings (saved here, pushed to Telecaller), the Night calls list, the 9 am and "phone not ready" bell
 * alerts, the text to the caller (default OFF, never twice) and the MCP tools. Nothing real is sent: Telecaller is faked with
 * Http::fake and the WhatsApp / SMS senders are replaced by a fake.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/TelecallerNightAiTest.php
 */
class TelecallerNightAiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ravi;

    private FakeNightTextSender $texts;

    private bool $telecallerUp = true;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:00:00'));
        config(['telecaller.api_url' => 'http://tc.test', 'telecaller.api_token' => 'tok', 'telecaller.webhook_secret' => 'sec']);
        Http::preventStrayRequests();

        $this->admin = User::factory()->create(['name' => 'Unicrop IT', 'email' => 'admin@unicropit.test']);
        $this->ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->admin->id, 'phone' => '9000000001']);
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'NEW', 'position' => 1]);
        TelecallerSetting::forAdmin($this->admin->id)->forceFill([
            'enabled' => true, 'pipeline_id' => $pipeline->id, 'new_lead_stage_id' => $stage->id, 'default_assignee_id' => $this->ravi->id,
        ])->save();

        $this->texts = new FakeNightTextSender();
        $this->app->instance(NightTextSender::class, $this->texts);
        LeadAi::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------ helpers

    private function setting(): TelecallerSetting
    {
        return TelecallerSetting::forAdmin($this->admin->id)->fresh();
    }

    private function nightCall(int $id = 901, string $number = '9825012345', array $over = [], ?array $message = null, array $night = []): array
    {
        return array_replace_recursive([
            'id' => $id, 'callyzer_id' => 'tc-'.$id, 'source' => 'sim', 'type' => 'INCOMING', 'callyzer_type' => 'Incoming',
            'direction' => 'incoming', 'status' => 'answered', 'connected' => true,
            'customer' => ['number' => $number, 'number_raw' => '+91'.$number, 'country_code' => '91', 'name' => null],
            'agent' => ['id' => 5, 'name' => 'Ravi', 'phone' => '9000000001'],
            'started_at' => '2026-12-09T20:15:00+05:30', 'ended_at' => '2026-12-09T20:16:10+05:30', 'date' => '2026-12-09', 'time' => '20:15:00',
            'duration_sec' => 70, 'duration_text' => '01:10', 'outcome' => null, 'notes' => null, 'summary' => null,
            'recording' => ['url' => 'https://tc.test/r/'.$id, 'audio_url' => 'https://tc.test/a/'.$id],
            'answered_by' => 'ai',
            'night_ai' => $night + ['outcome' => 'complete', 'outcome_label' => 'Greeting played, call ended normally', 'has_recording' => true, 'message' => $message],
            'updated_at' => '2026-12-09T20:17:00+05:30',
        ], $over);
    }

    private function said(array $over = []): array
    {
        return $over + ['message_captured' => true, 'caller_name' => 'Ramesh Patel', 'need' => 'Bio fertiliser for cotton', 'town' => 'Rajkot',
            'best_time' => 'morning', 'urgency' => 'high', 'summary' => 'Ramesh Patel from Rajkot wants a bio fertiliser for cotton.'];
    }

    private function send(array $call, string $event = 'call.created'): array
    {
        return (new Receiver(['event' => $event, 'company' => ['name' => 'Unicrop', 'setucrm_admin_email' => $this->admin->email], 'data' => ['call' => $call]]))->handle();
    }

    private function notReady(array $devices): array
    {
        return (new Receiver(['event' => 'night.not_ready', 'company' => ['name' => 'Unicrop', 'setucrm_admin_email' => $this->admin->email],
            'data' => ['devices' => $devices, 'checked_at' => now()->toIso8601String()]]))->handle();
    }

    private function device(string $id = 'd1', string $name = 'Redmi 9A', array $problems = ['Phone permission is off']): array
    {
        return ['device_id' => $id, 'name' => $name, 'agent_phone' => '9000000001', 'model' => 'M2006C3MII', 'problems' => $problems, 'checked_at' => now()->toIso8601String()];
    }

    private function textsOn(array $extra = []): void
    {
        NightSettings::save($this->setting(), true, ['text_caller' => true] + $extra);
    }

    // ------------------------------------------------------------------------------------ settings

    public function test_defaults_and_validation_ranges(): void
    {
        $s = NightSettings::for($this->setting());
        $this->assertFalse($s['night_ai']);
        $this->assertSame(['19:00', '09:00', 18, 40, 90, '09:00', false], [$s['window_start'], $s['window_end'], $s['ring_seconds'], $s['listen_seconds'], $s['hard_stop_seconds'], $s['followup_time'], $s['text_caller']]);

        $v = fn (array $d) => validator($d, NightSettings::rules())->fails();
        $this->assertFalse($v(['ring_seconds' => 6, 'listen_seconds' => 80, 'hard_stop_seconds' => 180, 'window_start' => '23:59']));
        foreach ([['ring_seconds' => 5], ['ring_seconds' => 41], ['listen_seconds' => 9], ['listen_seconds' => 81], ['hard_stop_seconds' => 29], ['hard_stop_seconds' => 181], ['window_start' => '24:00'], ['followup_time' => '9am']] as $bad) {
            $this->assertTrue($v($bad), json_encode($bad).' must be refused');
        }
        $this->assertNotNull(NightSettings::check(['window_start' => '19:00', 'window_end' => '19:00', 'listen_seconds' => 40, 'hard_stop_seconds' => 90]));
        $this->assertNotNull(NightSettings::check(['window_start' => '19:00', 'window_end' => '09:00', 'listen_seconds' => 80, 'hard_stop_seconds' => 90]), 'hard stop must outlast the speaking time');
        $this->assertNull(NightSettings::check(NightSettings::for($this->setting())));
    }

    public function test_blocked_numbers_are_kept_as_their_last_ten_digits_and_the_limit_stays_in_range(): void
    {
        $this->assertSame(['9825012345', '9000000001'], NightSettings::numbers("+91 98250 12345\n09825012345, 9000000001;12"));
        $this->assertSame([], NightSettings::numbers(null));
        $this->assertTrue(validator(['max_answers_per_number_per_night' => 21], NightSettings::rules())->fails());
        $this->assertFalse(validator(['max_answers_per_number_per_night' => 0, 'blocked_numbers' => ['9825012345']], NightSettings::rules())->fails());

        NightSettings::save($this->setting(), null, ['max_answers_per_number_per_night' => 5, 'blocked_numbers' => ['+91 9825012345', '9825012345']]);
        $s = NightSettings::for($this->setting());
        $this->assertSame([5, ['9825012345']], [$s['max_answers_per_number_per_night'], $s['blocked_numbers']]);
        $p = NightSettings::payload($this->setting());
        $this->assertSame([5, ['9825012345']], [$p['settings']['max_answers_per_number_per_night'], $p['settings']['blocked_numbers']]);

        // Telecaller keeps its own list in any order: only a real difference is flagged
        $remote = ['ok' => true, 'night_ai' => false, 'night_ai_ready' => false, 'settings' => ['max_answers_per_number_per_night' => 5, 'blocked_numbers' => ['9825012345']], 'devices' => []];
        $this->assertSame([], NightSettings::differences($this->setting(), $remote));
        $remote['settings']['blocked_numbers'] = ['9825012345', '9000000001'];
        $this->assertSame(['blocked_numbers'], NightSettings::differences($this->setting(), $remote));
    }

    public function test_save_keeps_what_was_not_sent_and_an_empty_text_goes_back_to_the_standard_wording(): void
    {
        NightSettings::save($this->setting(), true, ['ring_seconds' => 25, 'greeting_en' => 'Hello from us']);
        NightSettings::save($this->setting(), null, ['listen_seconds' => 50]);
        $s = NightSettings::for($this->setting());
        $this->assertTrue($s['night_ai']);
        $this->assertSame([25, 50, 'Hello from us'], [$s['ring_seconds'], $s['listen_seconds'], $s['greeting_en']]);

        NightSettings::save($this->setting(), null, ['greeting_en' => '  ']);
        $this->assertNull(NightSettings::for($this->setting())['greeting_en']);
    }

    public function test_the_push_is_a_signed_put_with_the_documented_body_and_leaves_out_text_to_caller_and_empty_greetings(): void
    {
        Http::fake(['tc.test/*' => Http::response(['night_ai' => true, 'settings' => []], 200)]);
        NightSettings::save($this->setting(), true, ['ring_seconds' => 20, 'greeting_en' => 'Hi', 'text_caller' => true]);

        $r = NightSettings::push($this->setting());

        $this->assertTrue($r['ok']);
        Http::assertSent(function (HttpRequest $req) {
            $body = $req->body();
            $ts = $req->header('X-Setu-Timestamp')[0] ?? '';
            $json = json_decode($body, true);

            return $req->method() === 'PUT' && $req->url() === 'http://tc.test/api/v1/crm/night-settings'
                && $req->hasHeader('Authorization', 'Bearer tok')
                && ($req->header('X-Setu-Signature')[0] ?? '') === 'sha256='.hash_hmac('sha256', $ts.'.'.$body, 'sec')
                && $json['company']['setucrm_admin_email'] === 'admin@unicropit.test' && $json['night_ai'] === true
                && $json['settings']['ring_seconds'] === 20 && $json['settings']['greeting_en'] === 'Hi' && $json['settings']['window_start'] === '19:00'
                && $json['settings']['max_answers_per_number_per_night'] === 2 && $json['settings']['blocked_numbers'] === []
                && ! array_key_exists('greeting_hi', $json['settings']) && ! array_key_exists('text_caller', $json['settings']) && ! array_key_exists('text_template', $json['settings']);
        });
        $s = $this->setting();
        $this->assertNotNull($s->night_pushed_at);
        $this->assertNull($s->night_push_error);
    }

    public function test_when_telecaller_is_down_the_values_stay_saved_and_the_error_is_kept_for_the_next_try(): void
    {
        $this->telecallerUp = false;
        Http::fake(['tc.test/*' => fn () => $this->telecallerUp ? Http::response(['ok' => true], 200) : Http::response(['error' => 'boom'], 500)]);
        NightSettings::save($this->setting(), true, ['ring_seconds' => 22]);

        $r = NightSettings::push($this->setting());

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('HTTP 500', $r['error']);
        $s = $this->setting();
        $this->assertSame(22, NightSettings::for($s)['ring_seconds']);
        $this->assertStringContainsString('HTTP 500', $s->night_push_error);
        $this->assertNull($s->night_pushed_at);

        $this->telecallerUp = true;
        $this->assertTrue(NightSettings::push($this->setting())['ok']);
        $this->assertNull($this->setting()->night_push_error);
        $this->assertNotNull($this->setting()->night_pushed_at);
    }

    public function test_without_a_telecaller_connection_nothing_is_called_and_the_reason_is_saved(): void
    {
        config(['telecaller.api_url' => '', 'telecaller.api_token' => '']);
        $r = NightSettings::push($this->setting());
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('TELECALLER_API_URL', $r['error']);
        $this->assertSame(['ok' => false], ['ok' => NightSettings::remote($this->admin->id)['ok']]);
        Http::assertNothingSent();
    }

    public function test_remote_reads_the_phones_and_flags_settings_edited_in_telecaller(): void
    {
        Http::fake(['tc.test/*' => Http::response(['night_ai' => true, 'settings' => ['ring_seconds' => 30, 'window_start' => '19:00'], 'devices' => [
            ['id' => 7, 'name' => 'Redmi 9A', 'agent' => 'Ravi', 'model' => 'M2006C3MII', 'night_enabled' => true, 'ready' => false, 'problems' => ['No clips'], 'checked_at' => '2026-12-09T18:30:00+05:30'],
        ]], 200)]);
        NightSettings::save($this->setting(), true, ['ring_seconds' => 18]);

        $remote = NightSettings::remote($this->admin->id);

        $this->assertTrue($remote['ok']);
        $this->assertSame('Redmi 9A', $remote['devices'][0]['name']);
        $this->assertFalse($remote['devices'][0]['ready']);
        $this->assertSame(['No clips'], $remote['devices'][0]['problems']);
        $this->assertSame(['ring_seconds'], NightSettings::differences($this->setting(), $remote));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && str_contains($r->url(), '/api/v1/crm/night-settings?company=admin%40unicropit.test'));
    }

    // ------------------------------------------------------------------------------------ pages

    public function test_the_settings_page_shows_the_values_and_the_phone_list_and_saving_pushes_to_telecaller(): void
    {
        Http::fake(['tc.test/*' => Http::response(['night_ai' => false, 'night_ai_ready' => false, 'settings' => [], 'devices' => [
            ['id' => 1, 'name' => 'Redmi 9A', 'agent' => 'Ravi', 'model' => 'M2006C3MII', 'night_enabled' => true, 'ready' => false, 'problems' => ['Speaker test not done'], 'checked_at' => null],
        ]], 200)]);

        $this->actingAs($this->admin)->get(route('telecaller.night'))
            ->assertOk()->assertSee('Night AI')->assertSee('Redmi 9A')->assertSee('Speaker test not done')->assertSee('Not ready');

        $this->actingAs($this->admin)->post(route('telecaller.night.update'), [
            'night_ai' => '1', 'window_start' => '20:00', 'window_end' => '08:00', 'ring_seconds' => '20', 'listen_seconds' => '45', 'hard_stop_seconds' => '100',
            'followup_time' => '09:30', 'greeting_en' => 'Hello', 'greeting_hi' => '', 'text_caller' => '1', 'text_template' => 'Thanks {company}',
            'max_answers_per_number_per_night' => '3', 'blocked_numbers' => "+91 98250 12345\n9000000009\n",
        ])->assertRedirect(route('telecaller.night'))->assertSessionHas('success');

        $s = NightSettings::for($this->setting());
        $this->assertSame([true, '20:00', 20, 45, 100, '09:30', 'Hello', null, true, 'Thanks {company}', 3, ['9825012345', '9000000009']],
            [$s['night_ai'], $s['window_start'], $s['ring_seconds'], $s['listen_seconds'], $s['hard_stop_seconds'], $s['followup_time'], $s['greeting_en'], $s['greeting_hi'], $s['text_caller'], $s['text_template'], $s['max_answers_per_number_per_night'], $s['blocked_numbers']]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && json_decode($r->body(), true)['settings']['ring_seconds'] === 20);
    }

    public function test_saving_while_telecaller_is_down_keeps_the_values_and_warns(): void
    {
        Http::fake(['tc.test/*' => Http::response('down', 503)]);

        $this->actingAs($this->admin)->post(route('telecaller.night.update'), ['night_ai' => '1', 'ring_seconds' => '21'])
            ->assertRedirect(route('telecaller.night'))->assertSessionHas('warning');

        $this->assertSame(21, NightSettings::for($this->setting())['ring_seconds']);
        $this->assertNotNull($this->setting()->night_push_error);
    }

    public function test_a_hard_stop_that_cannot_fit_the_speaking_time_is_refused_and_nothing_is_saved(): void
    {
        Http::fake();
        $this->actingAs($this->admin)->post(route('telecaller.night.update'), ['listen_seconds' => '80', 'hard_stop_seconds' => '90'])->assertSessionHasErrors('hard_stop_seconds');
        $this->assertSame(40, NightSettings::for($this->setting())['listen_seconds']);
        Http::assertNothingSent();
    }

    public function test_the_night_calls_page_lists_night_calls_only_newest_first_within_the_dates(): void
    {
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        $this->send($this->nightCall(902, '9825099999', ['started_at' => '2026-12-08T22:00:00+05:30', 'date' => '2026-12-08'], null, ['has_recording' => false]));
        $normal = $this->nightCall(903, '9825011111', ['answered_by' => null, 'night_ai' => null]);
        $this->send($normal);

        $this->assertSame(2, TelecallerCall::where('answered_by', 'ai')->count(), 'only the calls the phone answered itself are marked');
        $this->assertNull(TelecallerCall::where('telecaller_call_id', 903)->value('answered_by'));

        $res = $this->actingAs($this->admin)->get(route('telecaller.night.calls', ['from' => '2026-12-09', 'to' => '2026-12-09']));
        $res->assertOk()->assertSee('Ramesh Patel')->assertSee('Rajkot')->assertSee('Urgent')->assertSee('https://tc.test/a/901', false)
            ->assertDontSee('9825099999')->assertDontSee('9825011111');

        $all = $this->actingAs($this->admin)->get(route('telecaller.night.calls', ['from' => '2026-12-01', 'to' => '2026-12-31']));
        $all->assertOk()->assertSee('9825099999')->assertSee('No recording of the call was found.');
        $body = $all->getContent();
        $this->assertLessThan(strpos($body, '9825099999'), strpos($body, '9825012345'), 'newest first');
    }

    public function test_an_employee_sees_only_the_night_calls_of_leads_they_may_see(): void
    {
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));   // default assignee Ravi
        $this->send($this->nightCall(902, '9825077777', [], $this->said(['caller_name' => 'Somebody Else'])));
        $other = User::factory()->create(['name' => 'Meena', 'admin_id' => $this->admin->id, 'phone' => '9000000002']);
        Lead::where('admin_id', $this->admin->id)->orderByDesc('id')->first()->forceFill(['assigned_to' => $other->id])->saveQuietly();

        $mine = NightCalls::query($this->admin->id, now()->subDay(), now(), $this->ravi)->get();
        $this->assertSame([901], $mine->pluck('telecaller_call_id')->map(fn ($i) => (int) $i)->all());
        $this->assertCount(2, NightCalls::query($this->admin->id, now()->subDay(), now(), $this->admin)->get(), 'the admin sees all');
    }

    // ------------------------------------------------------------------------------------ 9 am alert

    public function test_the_morning_alert_comes_at_the_morning_time_once_per_person_with_the_count(): void
    {
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        $this->send($this->nightCall(902, '9825077777', [], $this->said(['caller_name' => 'Sita Shah'])));

        Carbon::setTestNow('2026-12-10 08:30:00');
        $this->assertSame(0, NightAlerts::morning(), 'before 09:00 nothing is raised');

        Carbon::setTestNow('2026-12-10 09:05:00');
        $this->assertSame(1, NightAlerts::morning());
        $n = Notification::where('type', 'night_calls')->firstOrFail();
        $this->assertSame('2 night calls to answer first', $n->title);
        $this->assertSame([$this->ravi->id], $n->meta['notify_user_ids']);
        $this->assertStringContainsString('telecaller/night-calls', $n->meta['url']);
        $this->assertSame($n->meta['url'], $n->deepLinkUrl());
        $this->assertSame(1, Notification::visibleTo($this->ravi)->where('type', 'night_calls')->count());

        $this->assertSame(0, NightAlerts::morning(), 'again the same morning: nothing new');
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->assertSame(0, NightAlerts::morning());
        $this->assertSame(1, Notification::where('type', 'night_calls')->count());
    }

    public function test_the_morning_time_is_the_companys_and_a_done_follow_up_is_not_alerted(): void
    {
        NightSettings::save($this->setting(), true, ['followup_time' => '10:30']);
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        $f = Followup::where('source', Followup::SOURCE_NIGHT)->firstOrFail();
        $this->assertSame('2026-12-10 10:30:00', $f->followup_date->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-10 09:30:00');
        $this->assertSame(0, NightAlerts::morning());
        Carbon::setTestNow('2026-12-10 10:31:00');
        $f->update(['status' => 'completed']);
        $this->assertSame(0, NightAlerts::morning(), 'someone already called');
        $f->update(['status' => 'in_progress']);
        $this->assertSame(1, NightAlerts::morning());
    }

    public function test_the_command_runs_the_alert(): void
    {
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        Carbon::setTestNow('2026-12-10 09:10:00');

        $this->artisan('night:morning-alert')->expectsOutputToContain('Raised 1 night-call alert')->assertSuccessful();
        $this->artisan('night:morning-alert')->expectsOutputToContain('Nothing to alert')->assertSuccessful();
    }

    // ------------------------------------------------------------------------------------ phone not ready

    public function test_phones_not_ready_raise_one_bell_alert_per_day_per_set_of_phones(): void
    {
        $r = $this->notReady([$this->device('d1', 'Redmi 9A'), $this->device('d2', 'Samsung A14', ['Clips missing'])]);

        $this->assertSame('processed', $r['status']);
        $n = Notification::where('type', 'night_not_ready')->firstOrFail();
        $this->assertSame('Night answering: 2 phones are not ready', $n->title);
        $this->assertStringContainsString('Redmi 9A: Phone permission is off', $n->body);
        $this->assertStringContainsString('Samsung A14: Clips missing', $n->body);
        $this->assertNull($n->meta['notify_user_ids'] ?? null, 'the admin sees it');

        $this->notReady([$this->device('d2', 'Samsung A14'), $this->device('d1', 'Redmi 9A')]);
        $this->assertSame(1, Notification::where('type', 'night_not_ready')->count(), 'same phones, same day: once');

        $this->notReady([$this->device('d1', 'Redmi 9A')]);
        $this->assertSame(2, Notification::where('type', 'night_not_ready')->count(), 'another set of phones is a new alert');

        Carbon::setTestNow('2026-12-10 18:30:00');
        $this->notReady([$this->device('d1', 'Redmi 9A')]);
        $this->assertSame(3, Notification::where('type', 'night_not_ready')->count(), 'the next day alerts again');
    }

    public function test_an_empty_not_ready_event_raises_nothing(): void
    {
        $this->assertSame('processed', $this->notReady([])['status']);
        $this->assertSame(0, Notification::count());
    }

    // ------------------------------------------------------------------------------------ text to the caller

    public function test_no_text_is_sent_unless_the_switch_is_on(): void
    {
        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        $this->assertSame([], $this->texts->sent);
        $this->assertNull(TelecallerLink::lookup('night_text', 901));
    }

    public function test_one_whatsapp_text_per_call_even_when_the_call_event_arrives_again(): void
    {
        $this->textsOn();
        $r = $this->send($this->nightCall(901, '9825012345'));   // first event: recording not read yet
        $this->assertStringContainsString('Night AI text sent by WhatsApp', $r['message']);
        $this->send($this->nightCall(901, '9825012345', [], $this->said()), 'call.updated');   // the recording has been read
        $this->send($this->nightCall(901, '9825012345', [], $this->said()), 'call.updated');

        $this->assertCount(1, $this->texts->sent);
        [$channel, $number, $text] = $this->texts->sent[0];
        $this->assertSame('whatsapp', $channel);
        $this->assertSame('9825012345', $number);
        $this->assertStringContainsString('Thank you for calling Unicrop.', $text);
        $this->assertStringContainsString('धन्यवाद', $text);
        $lead = Lead::where('admin_id', $this->admin->id)->firstOrFail();
        $this->assertSame(1, LeadHistory::where('lead_id', $lead->id)->where('action', 'night_text_sent')->count());
        $this->assertNotNull(TelecallerLink::lookup('night_text', 901));
    }

    public function test_sms_is_the_fallback_and_carries_only_the_first_paragraph(): void
    {
        $this->textsOn();
        $this->texts->whatsappError = 'No connected WhatsApp Lite number.';

        $r = $this->send($this->nightCall(901, '9825012345'));

        $this->assertStringContainsString('sent by SMS', $r['message']);
        $this->assertCount(1, $this->texts->sent);
        [$channel, , $text, $ref] = $this->texts->sent[0];
        $this->assertSame('sms', $channel);
        $this->assertStringStartsWith('Thank you for calling Unicrop.', $text);
        $this->assertStringNotContainsString('धन्यवाद', $text);
        $this->assertSame('night:901', $ref, 'the same call sends the SMS once');
    }

    public function test_when_both_channels_fail_nothing_is_marked_sent_and_the_failure_is_noted_once(): void
    {
        $this->textsOn();
        $this->texts->whatsappError = 'WhatsApp is logged out';
        $this->texts->smsError = 'Setu-SMS is not linked.';

        $r = $this->send($this->nightCall(901, '9825012345'));
        $this->assertStringContainsString('Night text not sent', $r['message']);
        $this->send($this->nightCall(901, '9825012345', [], $this->said()), 'call.updated');

        $this->assertNull(TelecallerLink::lookup('night_text', 901));
        $lead = Lead::where('admin_id', $this->admin->id)->firstOrFail();
        $this->assertSame(1, LeadHistory::where('lead_id', $lead->id)->where('action', 'night_text_failed')->count());
        $this->assertSame(0, LeadHistory::where('lead_id', $lead->id)->where('action', 'night_text_sent')->count());

        // a later event can still succeed once a channel works
        $this->texts->whatsappError = null;
        $this->send($this->nightCall(901, '9825012345', [], $this->said()), 'call.updated');
        $this->assertCount(1, $this->texts->sent);
    }

    public function test_a_text_never_goes_to_a_lead_with_ai_off_our_own_people_or_a_call_a_person_took_over(): void
    {
        $this->textsOn();

        // a lead that already exists, with its AI switch OFF
        $this->send($this->nightCall(950, '9825066666', ['answered_by' => null, 'night_ai' => null]));
        $lead = Lead::where('admin_id', $this->admin->id)->firstOrFail();
        LeadAi::set($lead, false);
        $r = $this->send($this->nightCall(951, '9825066666'));
        $this->assertSame([], $this->texts->sent);
        $this->assertStringContainsString('AI switch is off', $r['message']);
        $this->assertNull(TelecallerLink::lookup('night_text', 951));

        // one of our own people calling the night line
        $r = $this->send($this->nightCall(952, '9000000001'));
        $this->assertSame([], $this->texts->sent);
        $this->assertStringContainsString('own people', $r['message']);

        // a person took the call over from the greeting
        $this->send($this->nightCall(953, '9825088888', [], null, ['outcome' => 'handed_over', 'outcome_label' => 'A person took over']));
        $this->assertSame([], $this->texts->sent);

        // and an ordinary caller is texted
        $this->send($this->nightCall(954, '9825012345'));
        $this->assertCount(1, $this->texts->sent);
    }

    public function test_a_caller_who_rings_many_times_in_a_night_is_texted_once(): void
    {
        $this->textsOn();
        $this->send($this->nightCall(901, '9825012345'));
        $this->send($this->nightCall(902, '9825012345', ['started_at' => '2026-12-09T20:40:00+05:30']));
        $this->send($this->nightCall(903, '9825012345', ['started_at' => '2026-12-09T20:55:00+05:30']));

        $this->assertCount(1, $this->texts->sent);
        $this->assertNotNull(TelecallerLink::lookup('night_text', 902), 'the later calls are closed, never retried');
    }

    public function test_the_text_wording_fills_the_company_and_can_be_changed(): void
    {
        $this->textsOn(['text_template' => "Hello from {company}.\n\nNamaste."]);
        $this->send($this->nightCall(901, '9825012345'));
        $this->assertSame("Hello from Unicrop.\n\nNamaste.", $this->texts->sent[0][2]);
    }

    public function test_a_failing_sender_never_undoes_the_filing_of_the_call(): void
    {
        $this->textsOn();
        $this->app->instance(NightTextSender::class, new class implements NightTextSender
        {
            public function whatsapp(Lead $lead, string $number, string $text): ?string
            {
                throw new \RuntimeException('gateway exploded');
            }

            public function sms(Lead $lead, string $text, string $ref): ?string
            {
                return 'never reached';
            }
        });

        $r = $this->send($this->nightCall(901, '9825012345'));

        $this->assertSame('processed', $r['status']);
        $this->assertStringContainsString('Night text failed', $r['message']);
        $this->assertSame(1, Followup::where('source', Followup::SOURCE_NIGHT)->count());
    }

    // ------------------------------------------------------------------------------------ MCP

    public function test_the_mcp_tools_are_registered(): void
    {
        $names = collect(app(McpToolRegistry::class)->definitions())->pluck('name')->all();
        foreach (['get_night_ai_settings', 'update_night_ai_settings', 'list_night_calls'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }

    public function test_the_mcp_tools_read_update_validate_and_list(): void
    {
        Http::fake(['tc.test/*' => fn (HttpRequest $r) => $r->method() === 'PUT'
            ? Http::response(['ok' => true], 200)
            : Http::response(['night_ai' => true, 'settings' => [], 'devices' => []], 200)]);
        $tools = (new NightAiTools())->tools();

        $r = $tools['update_night_ai_settings']['handler']($this->admin, ['night_ai' => true, 'ring_seconds' => 25, 'greeting_en' => 'Hi there']);
        $this->assertTrue($r['saved']);
        $this->assertTrue($r['pushed_to_telecaller']);
        $this->assertSame(25, $r['settings']['ring_seconds']);
        $this->assertSame('Hi there', $r['settings']['greeting_en']);
        $this->assertSame(40, $r['settings']['listen_seconds'], 'what was not sent keeps its value');
        $this->assertTrue($r['telecaller']['reachable']);

        $got = $tools['get_night_ai_settings']['handler']($this->admin, []);
        $this->assertSame(25, $got['settings']['ring_seconds']);
        $this->assertNotNull($got['last_pushed_to_telecaller_at']);

        foreach ([['ring_seconds' => 3], ['hard_stop_seconds' => 40, 'listen_seconds' => 40], ['window_start' => 'noon']] as $bad) {
            try {
                $tools['update_night_ai_settings']['handler']($this->admin, $bad);
                $this->fail('should have been refused: '.json_encode($bad));
            } catch (McpToolException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(25, NightSettings::for($this->setting())['ring_seconds'], 'a refused change saves nothing');

        $this->send($this->nightCall(901, '9825012345', [], $this->said()));
        $list = $tools['list_night_calls']['handler']($this->admin, ['from' => '2026-12-09', 'to' => '2026-12-09']);
        $this->assertSame(1, $list['count']);
        $this->assertSame('Ramesh Patel', $list['calls'][0]['caller_name']);
        $this->assertSame('https://tc.test/a/901', $list['calls'][0]['recording_url']);
        $this->assertTrue($list['calls'][0]['urgent']);
        try {
            $tools['list_night_calls']['handler']($this->admin, ['from' => 'not a date']);
            $this->fail('a bad date must be refused');
        } catch (McpToolException $e) {
            $this->assertStringContainsString('dates', $e->getMessage());
        }
    }

    public function test_the_mcp_update_reports_a_telecaller_that_is_down_but_keeps_the_values(): void
    {
        Http::fake(['tc.test/*' => Http::response('nope', 502)]);
        $r = (new NightAiTools())->tools()['update_night_ai_settings']['handler']($this->admin, ['night_ai' => true, 'ring_seconds' => 30]);

        $this->assertTrue($r['saved']);
        $this->assertFalse($r['pushed_to_telecaller']);
        $this->assertStringContainsString('502', $r['push_error']);
        $this->assertFalse($r['telecaller']['reachable']);
        $this->assertSame(30, NightSettings::for($this->setting())['ring_seconds']);
    }
}

/** Stands in for WhatsApp Lite and Setu-SMS: records what would have been sent. */
class FakeNightTextSender implements NightTextSender
{
    /** @var list<array{0: string, 1: string, 2: string, 3: ?string}> */
    public array $sent = [];

    public ?string $whatsappError = null;

    public ?string $smsError = null;

    public function whatsapp(Lead $lead, string $number, string $text): ?string
    {
        if ($this->whatsappError !== null) {
            return $this->whatsappError;
        }
        $this->sent[] = ['whatsapp', $number, $text, null];

        return null;
    }

    public function sms(Lead $lead, string $text, string $ref): ?string
    {
        if ($this->smsError !== null) {
            return $this->smsError;
        }
        $this->sent[] = ['sms', (string) $lead->id, $text, $ref];

        return null;
    }
}
