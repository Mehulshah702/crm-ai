<?php

namespace Tests\Feature\TransactionLog;

use App\Models\User;
use App\TransactionLog\Models\TransactionLog;
use App\TransactionLog\TraceContext;
use App\TransactionLog\Writer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Super admin → Transaction logs: who can open it, every filter, the detail page, the export and the purge. */
class PageTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private User $alpha;

    private User $beta;

    private User $a1;

    private User $a2;

    private User $b1;

    protected function setUp(): void
    {
        parent::setUp();
        Writer::reset();
        TraceContext::reset();
        Writer::$baseLevel = 1;

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->super = User::factory()->create(['is_super_admin' => true, 'name' => 'Boss']);
        $this->alpha = User::factory()->create(['name' => 'Alpha Co']);
        $this->beta = User::factory()->create(['name' => 'Beta Co']);
        $this->alpha->assignRole('Admin');
        $this->beta->assignRole('Admin');
        $this->a1 = User::factory()->create(['name' => 'Asha Alpha', 'admin_id' => $this->alpha->id]);
        $this->a2 = User::factory()->create(['name' => 'Arun Alpha', 'admin_id' => $this->alpha->id]);
        $this->b1 = User::factory()->create(['name' => 'Bela Beta', 'admin_id' => $this->beta->id]);

        $this->seed_();
    }

    protected function tearDown(): void
    {
        Writer::reset();
        Writer::$baseLevel = 0;
        TraceContext::reset();
        parent::tearDown();
    }

    /** One row; anything not given gets a harmless default. */
    private function row(array $o = [], ?array $body = null): int
    {
        $id = DB::table('transaction_logs')->insertGetId($o + [
            'trace_id' => strtoupper(substr(md5(uniqid('', true)), 0, 26)), 'is_root' => 1, 'company_id' => null,
            'actor_type' => 'system', 'actor_id' => null, 'actor_label' => 'SetuCRM (automatic)',
            'direction' => 'in', 'kind' => 'api', 'integration' => 'api', 'method' => 'POST', 'host' => 'crm.test',
            'path' => '/api/x', 'status_code' => 200, 'outcome' => 'ok', 'duration_ms' => 50,
            'has_body' => $body !== null, 'started_at' => now()->subMinutes(10)->format('Y-m-d H:i:s.v'), 'created_at' => now(),
        ]);
        if ($body !== null) {
            DB::table('transaction_log_bodies')->insert(['log_id' => $id] + $body);
        }

        return $id;
    }

    private function seed_(): void
    {
        $trace = '01TRACEAAAAAAAAAAAAAAAAAAA';

        $this->row(['summary' => 'MARK-A1-save', 'kind' => 'ui', 'integration' => 'web-ui', 'company_id' => $this->alpha->id, 'actor_type' => 'user',
            'actor_id' => $this->a1->id, 'actor_label' => 'Asha Alpha <a1@x.test>', 'trace_id' => $trace, 'started_at' => now()->subMinutes(20)->format('Y-m-d H:i:s.v')]);
        $this->row(['summary' => 'MARK-A-telecaller', 'kind' => 'webhook', 'integration' => 'telecaller', 'company_id' => $this->alpha->id, 'actor_type' => 'external',
            'actor_label' => 'Telecaller', 'status_code' => 401, 'outcome' => 'client_error', 'signature_valid' => 0]);
        $this->row(['summary' => 'MARK-A2-meta-out', 'direction' => 'out', 'kind' => 'http', 'integration' => 'meta', 'company_id' => $this->alpha->id, 'actor_type' => 'user',
            'actor_id' => $this->a2->id, 'actor_label' => 'Arun Alpha <a2@x.test>', 'host' => 'graph.facebook.com', 'path' => '/v18/messages', 'status_code' => 500,
            'outcome' => 'server_error', 'duration_ms' => 3500, 'trace_id' => $trace, 'is_root' => 0, 'started_at' => now()->subMinutes(19)->format('Y-m-d H:i:s.v')]);
        $this->row(['summary' => 'MARK-B-mcp', 'kind' => 'mcp', 'integration' => 'mcp', 'company_id' => $this->beta->id, 'actor_type' => 'external', 'actor_label' => 'MCP master token']);
        $this->row(['summary' => 'MARK-B-webhook-out', 'direction' => 'out', 'kind' => 'webhook', 'integration' => 'customer-webhook', 'company_id' => $this->beta->id,
            'status_code' => null, 'outcome' => 'failed', 'error' => 'cURL error 28: timed out']);
        $this->row(['summary' => 'MARK-NOCOMPANY', 'integration' => 'api', 'actor_type' => 'external', 'actor_label' => 'Other API', 'method' => 'GET', 'status_code' => 404, 'outcome' => 'client_error']);
        $this->row(['summary' => 'MARK-OLD', 'company_id' => $this->alpha->id, 'started_at' => now()->subDays(3)->format('Y-m-d H:i:s.v')]);
        $this->row(['summary' => 'MARK-JOB', 'direction' => 'internal', 'kind' => 'job', 'integration' => 'queue', 'company_id' => $this->alpha->id, 'status_code' => null,
            'outcome' => 'failed', 'method' => null, 'host' => 'default', 'path' => 'App\\Jobs\\SendThing']);
    }

    /** Which of the MARK-… rows a page shows. */
    private function marks($response): array
    {
        preg_match_all('/MARK-[A-Za-z0-9\-]+/', $response->getContent(), $m);

        return collect($m[0])->unique()->sort()->values()->all();
    }

    private function list(array $query = [])
    {
        return $this->actingAs($this->super)->get(route('superadmin.transaction-logs.index', $query))->assertOk();
    }

    /* ---------------- who may open it ---------------- */

    public function test_only_a_super_admin_can_open_the_pages(): void
    {
        $id = TransactionLog::first()->id;
        $urls = [route('superadmin.transaction-logs.index'), route('superadmin.transaction-logs.show', $id), route('superadmin.transaction-logs.export')];

        // actingAs() keeps the user signed in for every later request of the test, so each kind of visitor gets its own pass
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect();                                   // not signed in: sent to the login page
        }
        foreach ($urls as $url) {
            $this->actingAs($this->alpha)->get($url)->assertForbidden();         // a company admin
        }
        foreach ($urls as $url) {
            $this->actingAs($this->a1)->get($url)->assertForbidden();            // an employee
        }
        foreach ($urls as $url) {
            $this->actingAs($this->super)->get($url)->assertOk();
        }
    }

    public function test_it_tells_you_when_logging_is_switched_off(): void
    {
        config(['transactionlog.enabled' => false]);
        $this->list()->assertSee('Transaction logging is switched off')->assertSee('TXLOG_ENABLED=true');

        config(['transactionlog.enabled' => true]);
        $this->list()->assertDontSee('Transaction logging is switched off');
    }

    /* ---------------- filters ---------------- */

    public function test_it_lists_the_last_24_hours_by_default_newest_first(): void
    {
        $res = $this->list();

        $this->assertSame(['MARK-A-telecaller', 'MARK-A1-save', 'MARK-A2-meta-out', 'MARK-B-mcp', 'MARK-B-webhook-out', 'MARK-JOB', 'MARK-NOCOMPANY'], $this->marks($res));
        $res->assertSee('Asha Alpha')->assertSee('Alpha Co')->assertSee('Beta Co');   // names, not ids
        $this->assertSame(7, (int) $res->viewData('stats')->total);
    }

    public function test_company_wise_logs(): void
    {
        $this->assertSame(['MARK-A-telecaller', 'MARK-A1-save', 'MARK-A2-meta-out', 'MARK-JOB'], $this->marks($this->list(['company_id' => $this->alpha->id])));
        $this->assertSame(['MARK-B-mcp', 'MARK-B-webhook-out'], $this->marks($this->list(['company_id' => $this->beta->id])));
        $this->assertSame(['MARK-NOCOMPANY'], $this->marks($this->list(['company_id' => 'none'])), 'requests that belong to no company (unknown sender, bad token)');
    }

    public function test_employee_wise_logs(): void
    {
        $this->assertSame(['MARK-A1-save'], $this->marks($this->list(['actor_id' => $this->a1->id])));
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['actor_id' => $this->a2->id])), 'a call an employee triggered is theirs too');
        $this->assertSame([], $this->marks($this->list(['actor_id' => $this->b1->id])));
        $this->assertSame(['MARK-A1-save'], $this->marks($this->list(['company_id' => $this->alpha->id, 'actor_id' => $this->a1->id])));
    }

    public function test_the_filter_lists_offer_the_right_companies_and_employees(): void
    {
        $res = $this->list();

        $this->assertEqualsCanonicalizing([$this->alpha->id, $this->beta->id], $res->viewData('companies')->pluck('id')->all(), 'company owners only');
        $this->assertEqualsCanonicalizing([$this->alpha->id, $this->beta->id, $this->a1->id, $this->a2->id, $this->b1->id],
            $res->viewData('employees')->pluck('id')->all(), 'everyone but the super admin');
        $res->assertSee('data-company="'.$this->alpha->id.'"', false);   // so the page can narrow employees to the chosen company
    }

    public function test_direction_type_integration_and_who_did_it(): void
    {
        $this->assertSame(['MARK-A2-meta-out', 'MARK-B-webhook-out'], $this->marks($this->list(['direction' => 'out'])));
        $this->assertSame(['MARK-JOB'], $this->marks($this->list(['direction' => 'internal'])));
        $this->assertSame(['MARK-A-telecaller'], $this->marks($this->list(['integration' => 'telecaller'])));
        $this->assertSame(['MARK-B-mcp'], $this->marks($this->list(['kind' => 'mcp'])));
        $this->assertSame(['MARK-A1-save'], $this->marks($this->list(['kind' => 'ui'])));
        $this->assertSame(['MARK-A-telecaller', 'MARK-B-mcp', 'MARK-NOCOMPANY'], $this->marks($this->list(['actor_type' => 'external'])));
        $this->assertSame(['MARK-A1-save', 'MARK-A2-meta-out'], $this->marks($this->list(['actor_type' => 'user'])));
    }

    public function test_result_status_method_and_slow_filters(): void
    {
        $this->assertSame(['MARK-A1-save', 'MARK-B-mcp'], $this->marks($this->list(['outcome' => 'ok'])));
        $this->assertSame(['MARK-A-telecaller', 'MARK-A2-meta-out', 'MARK-B-webhook-out', 'MARK-JOB', 'MARK-NOCOMPANY'], $this->marks($this->list(['outcome' => 'errors'])));
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['outcome' => 'server_error'])));
        $this->assertSame(['MARK-B-webhook-out', 'MARK-JOB'], $this->marks($this->list(['outcome' => 'failed'])));

        $this->assertSame(['MARK-A-telecaller', 'MARK-NOCOMPANY'], $this->marks($this->list(['status' => '4xx'])));
        $this->assertSame(['MARK-NOCOMPANY'], $this->marks($this->list(['status' => '404'])));
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['status' => '5xx'])));

        $this->assertSame(['MARK-NOCOMPANY'], $this->marks($this->list(['method' => 'GET'])));
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['slow' => 1])), 'slower than the 2000 ms default');
        $this->assertSame([], $this->marks($this->list(['slow' => 1, 'slow_ms' => 9000])));
    }

    public function test_search_trace_and_entry_points(): void
    {
        $this->assertSame(['MARK-B-mcp'], $this->marks($this->list(['q' => 'MARK-B-mcp'])));
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['q' => 'graph.facebook'])));
        $this->assertSame(['MARK-B-webhook-out'], $this->marks($this->list(['q' => 'timed out'])), 'the error text is searched too');
        $this->assertSame(['MARK-A1-save', 'MARK-A2-meta-out'], $this->marks($this->list(['trace' => '01TRACEAAAAAAAAAAAAAAAAAAA'])));
        $this->assertSame(['MARK-A1-save'], $this->marks($this->list(['trace' => '01TRACEAAAAAAAAAAAAAAAAAAA', 'roots' => 1])));
    }

    public function test_time_ranges(): void
    {
        $this->assertContains('MARK-OLD', $this->marks($this->list(['range' => '7d'])));
        $this->assertNotContains('MARK-OLD', $this->marks($this->list(['range' => '1h'])), 'the 20-minute-old row is in, the 3-day-old one is not');
        $this->assertContains('MARK-A1-save', $this->marks($this->list(['range' => '1h'])));
        $this->assertNotContains('MARK-A1-save', $this->marks($this->list(['range' => '15m'])));

        $custom = ['range' => 'custom', 'from' => now()->subDays(4)->format('Y-m-d\TH:i'), 'to' => now()->subDays(2)->format('Y-m-d\TH:i')];
        $this->assertSame(['MARK-OLD'], $this->marks($this->list($custom)));
    }

    public function test_date_and_time_of_day_filters(): void
    {
        $y = now()->subDay()->format('Y-m-d');
        $d2 = now()->subDays(2)->format('Y-m-d');
        $this->row(['summary' => 'MARK-TIME-Y1015', 'started_at' => $y.' 10:15:30.000']);
        $this->row(['summary' => 'MARK-TIME-Y2330', 'started_at' => $y.' 23:30:00.000']);
        $this->row(['summary' => 'MARK-TIME-D1045', 'started_at' => $d2.' 10:45:00.000']);
        $only = fn (array $q) => array_values(array_filter($this->marks($this->list($q + ['q' => 'MARK-TIME'])), fn ($m) => str_starts_with($m, 'MARK-TIME')));

        $this->assertSame(['MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['date_from' => $y]), 'one day');
        $this->assertSame(['MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['date_to' => $y]), 'just the end date also means that one day');
        $this->assertSame(['MARK-TIME-D1045', 'MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['date_from' => $d2, 'date_to' => $y]), 'a date range');
        $this->assertSame(['MARK-TIME-D1045', 'MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['date_from' => $y, 'date_to' => $d2]), 'dates given the wrong way round');
        $this->assertSame(['MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['range' => '15m', 'date_from' => $y]), 'a date wins over the period');

        $this->assertSame(['MARK-TIME-Y1015'], $only(['date_from' => $y, 'time_from' => '10:00', 'time_to' => '11:00']), 'date + time');
        $this->assertSame(['MARK-TIME-D1045', 'MARK-TIME-Y1015'], $only(['range' => '7d', 'time_from' => '10:00', 'time_to' => '10:59']), 'time of day on every day of the period');
        $this->assertSame(['MARK-TIME-Y1015'], $only(['range' => '7d', 'time_from' => '10:15', 'time_to' => '10:15']), 'the "to" minute is included');
        $this->assertSame(['MARK-TIME-Y2330'], $only(['range' => '7d', 'time_from' => '23:00', 'time_to' => '01:00']), 'a range across midnight');
        $this->assertSame(['MARK-TIME-D1045', 'MARK-TIME-Y2330'], $only(['range' => '7d', 'time_from' => '10:30']), 'just a start time');
        $this->assertSame(['MARK-TIME-D1045', 'MARK-TIME-Y1015', 'MARK-TIME-Y2330'], $only(['range' => '7d', 'time_from' => 'nonsense', 'date_from' => 'bad']), 'junk is ignored');
    }

    public function test_filters_combine(): void
    {
        $this->assertSame(['MARK-A2-meta-out'], $this->marks($this->list(['company_id' => $this->alpha->id, 'direction' => 'out', 'outcome' => 'errors'])));
        $this->assertSame([], $this->marks($this->list(['company_id' => $this->beta->id, 'integration' => 'meta'])));
    }

    public function test_the_summary_follows_the_filters(): void
    {
        $res = $this->list(['company_id' => $this->alpha->id]);

        $stats = $res->viewData('stats');
        $this->assertSame(4, (int) $stats->total);
        $this->assertSame(3, (int) $stats->bad);
        $this->assertEqualsCanonicalizing(['telecaller', 'web-ui', 'meta', 'queue'], $res->viewData('byIntegration')->pluck('integration')->all());
        $this->assertEqualsCanonicalizing([$this->a1->id, $this->a2->id], $res->viewData('byActor')->pluck('actor_id')->all());
    }

    public function test_the_list_is_paged(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->row(['summary' => 'BULK-'.$i, 'started_at' => now()->subMinutes(5)->format('Y-m-d H:i:s.v')]);
        }

        $res = $this->list();
        $this->assertCount(50, $res->viewData('logs'));
        $this->assertTrue($res->viewData('logs')->hasMorePages());
        $res->assertSee('Older ›', false);
    }

    public function test_rows_per_page_can_be_chosen_and_sticks_while_paging(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->row(['summary' => 'BULK-'.$i, 'started_at' => now()->subMinutes(5)->format('Y-m-d H:i:s.v')]);
        }
        // 55 here + the 7 seeded rows inside the default 24 hours = 62 rows in the list

        $res = $this->list();
        $this->assertSame([25, 50, 100, 200, 500], $res->viewData('perPageOptions'));
        $this->assertSame(50, $res->viewData('perPage'));
        $res->assertSee('name="per_page"', false);

        // each choice on offer is honoured
        $this->assertCount(25, $this->list(['per_page' => 25])->viewData('logs'));
        $this->assertCount(62, $this->list(['per_page' => 100])->viewData('logs'));
        $this->assertFalse($this->list(['per_page' => 100])->viewData('logs')->hasMorePages());

        // anything else falls back to the default instead of being trusted
        foreach (['7', 'abc', '99999', '-5', '0', ''] as $bad) {
            $res = $this->list(['per_page' => $bad]);
            $this->assertSame(50, $res->viewData('perPage'), "per_page={$bad}");
            $this->assertCount(50, $res->viewData('logs'), "per_page={$bad}");
        }

        // the choice is kept on the "older" link and shown in the footer
        $res = $this->list(['per_page' => 25]);
        $this->assertSame(25, $res->viewData('perPage'));
        $this->assertStringContainsString('per_page=25', (string) $res->viewData('logs')->nextPageUrl());
        $res->assertSee('25 per page');

        // and the last page holds what is left
        $last = $this->list(['per_page' => 25, 'page' => 3]);
        $this->assertCount(12, $last->viewData('logs'));
        $this->assertFalse($last->viewData('logs')->hasMorePages());

        // the CSV export ignores the page size
        $csv = $this->actingAs($this->super)->get(route('superadmin.transaction-logs.export', ['per_page' => 25]))->assertOk()->streamedContent();
        $this->assertSame(62, substr_count($csv, 'MARK-') + substr_count($csv, 'BULK-'));
    }

    /* ---------------- the detail page ---------------- */

    public function test_the_detail_page_shows_the_whole_transaction(): void
    {
        $id = $this->row([
            'summary' => 'Telecaller call.created → filed', 'kind' => 'webhook', 'integration' => 'telecaller', 'company_id' => $this->alpha->id, 'actor_type' => 'external',
            'actor_label' => 'Telecaller', 'path' => '/api/v1/telecaller/webhook', 'route' => 'telecaller.webhook', 'ip' => '203.0.113.9', 'signature_valid' => 1,
            'attempt' => 2, 'ref_type' => 'telecaller_events', 'ref_id' => 77, 'trace_id' => '01TRACEBBBBBBBBBBBBBBBBBBB', 'request_bytes' => 300, 'response_bytes' => 40,
        ], [
            'request_query' => 'page=2', 'request_headers' => json_encode(['authorization' => 'Bearer ****1234', 'x-telecaller-signature' => '****abcd']),
            'request_body' => json_encode(['event' => 'call.created', 'password' => '[redacted]', 'name' => 'Ravi']), 'response_headers' => json_encode(['content-type' => 'application/json']),
            'response_body' => '{"success":true}', 'affected' => json_encode([['model' => 'lead', 'id' => 5521, 'action' => 'created'], ['model' => 'note', 'id' => 9, 'action' => 'updated', 'fields' => ['content']]]),
        ]);
        $this->row(['summary' => 'MARK-SIBLING-out', 'direction' => 'out', 'kind' => 'http', 'integration' => 'meta', 'is_root' => 0, 'trace_id' => '01TRACEBBBBBBBBBBBBBBBBBBB', 'started_at' => now()->subMinutes(9)->format('Y-m-d H:i:s.v')]);

        $this->actingAs($this->super)->get(route('superadmin.transaction-logs.show', $id))->assertOk()
            ->assertSee('Telecaller call.created → filed')
            ->assertSee('Alpha Co')->assertSee('203.0.113.9')->assertSee('Signature valid')->assertSee('telecaller_events #77')
            ->assertSee('Bearer ****1234')->assertSee('****abcd')                  // headers, masked
            ->assertSee('page=2')->assertSee('call.created')->assertSee('[redacted]') // request
            ->assertSee('&quot;success&quot;: true', false)                          // response (pretty-printed)
            ->assertSee('lead #5521', false)->assertSee('created')->assertSee('content')                      // records touched
            ->assertSee('MARK-SIBLING-out')                                        // the rest of the transaction
            ->assertDontSee('hunter2');
    }

    public function test_an_outgoing_call_comes_with_a_curl_command_and_a_signature_warning_when_it_failed(): void
    {
        $id = $this->row(['summary' => 'Call to Meta', 'direction' => 'out', 'kind' => 'http', 'integration' => 'meta', 'host' => 'graph.facebook.com', 'path' => '/v18/1/messages',
            'status_code' => 500, 'outcome' => 'server_error'], [
            'request_query' => 'limit=5', 'request_headers' => json_encode(['Authorization' => 'Bearer ****cdef', 'Content-Type' => 'application/json']),
            'request_body' => '{"to":"+911234567890"}', 'response_headers' => null, 'response_body' => null,
        ]);

        $res = $this->actingAs($this->super)->get(route('superadmin.transaction-logs.show', $id))->assertOk();
        $res->assertSee('curl -X POST', false)->assertSee('https://graph.facebook.com/v18/1/messages?limit=5', false)->assertSee('Secrets are hidden');
    }

    public function test_a_transaction_whose_bodies_were_purged_says_so(): void
    {
        $id = $this->row(['summary' => 'MARK-NOBODY']);   // has_body = 0, no body row

        $this->actingAs($this->super)->get(route('superadmin.transaction-logs.show', $id))->assertOk()->assertSee('were removed to save space');
        $this->actingAs($this->super)->get('/superadmin/transaction-logs/999999')->assertNotFound();
        $this->actingAs($this->super)->get('/superadmin/transaction-logs/abc')->assertNotFound();
    }

    public function test_the_log_pages_are_not_logged_themselves(): void
    {
        config(['transactionlog.enabled' => true, 'transactionlog.log_ui_gets' => true]);
        $before = TransactionLog::count();

        $res = $this->list();
        $this->actingAs($this->super)->get(route('superadmin.transaction-logs.show', TransactionLog::first()->id))->assertOk();

        $this->assertSame($before, TransactionLog::count());
        $this->assertNull($res->headers->get('X-Setu-Trace-Id'));
    }

    /* ---------------- export ---------------- */

    public function test_the_export_follows_the_filters(): void
    {
        $res = $this->actingAs($this->super)->get(route('superadmin.transaction-logs.export', ['company_id' => $this->alpha->id, 'direction' => 'out']))->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('MARK-A2-meta-out', $csv);
        $this->assertStringContainsString('Alpha Co', $csv);
        $this->assertStringNotContainsString('MARK-B-webhook-out', $csv);
        $this->assertStringNotContainsString('MARK-A1-save', $csv);
        $this->assertStringContainsString('trace_id', $csv);
    }

    /* ---------------- purge ---------------- */

    public function test_the_purge_removes_old_bodies_first_then_old_rows_and_keeps_failures_longer(): void
    {
        $body = ['request_body' => 'x', 'response_body' => 'y'];
        $okOld = $this->row(['started_at' => now()->subDays(20)->format('Y-m-d H:i:s.v')], $body);
        $failedOld = $this->row(['outcome' => 'server_error', 'status_code' => 500, 'started_at' => now()->subDays(20)->format('Y-m-d H:i:s.v')], $body);
        $ancient = $this->row(['outcome' => 'server_error', 'started_at' => now()->subDays(100)->format('Y-m-d H:i:s.v')], $body);
        $fresh = $this->row(['started_at' => now()->subDay()->format('Y-m-d H:i:s.v')], $body);

        Artisan::call('txlog:purge');

        $this->assertFalse((bool) DB::table('transaction_logs')->where('id', $okOld)->value('has_body'), 'a successful call loses its body after 14 days');
        $this->assertSame(0, DB::table('transaction_log_bodies')->where('log_id', $okOld)->count());
        $this->assertNotNull(DB::table('transaction_logs')->where('id', $okOld)->first(), 'but its row stays');

        $this->assertSame(1, DB::table('transaction_log_bodies')->where('log_id', $failedOld)->count(), 'a failed call keeps its body as long as its row');

        $this->assertNull(DB::table('transaction_logs')->where('id', $ancient)->first(), 'rows go after 90 days');
        $this->assertSame(0, DB::table('transaction_log_bodies')->where('log_id', $ancient)->count());

        $this->assertSame(1, DB::table('transaction_log_bodies')->where('log_id', $fresh)->count());
    }
}
