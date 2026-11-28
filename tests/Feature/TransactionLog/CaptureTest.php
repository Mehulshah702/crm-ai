<?php

namespace Tests\Feature\TransactionLog;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\TransactionLog\Models\TransactionLog;
use App\TransactionLog\TraceContext;
use App\TransactionLog\TxLog;
use App\TransactionLog\Writer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TxlogOkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Http::post('https://graph.facebook.com/v18.0/1/messages', ['hello' => 'world']);
    }
}

/** Like a real queue worker: nobody is signed in when it runs. */
class TxlogNobodySignedInJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        \Illuminate\Support\Facades\Auth::forgetGuards();
        Http::post('https://graph.facebook.com/v18.0/1/messages', ['hello' => 'world']);
    }
}

class TxlogFailingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        throw new \RuntimeException('the job blew up');
    }
}

/** Transaction log: what gets captured, with what masked, and that it can never hurt the thing it logs. */
class CaptureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['transactionlog.enabled' => true, 'transactionlog.log_jobs' => 'failed']);
        Writer::reset();
        TraceContext::reset();
        Writer::$baseLevel = 1;   // RefreshDatabase runs each test inside one transaction

        Route::post('api/_txlog/echo', fn () => response()->json(['ok' => true, 'echo' => request()->input('name')]));
        Route::post('api/_txlog/hook/{secret}', fn () => response()->json(['ok' => true]));
        Route::post('api/_txlog/enrich', function () {
            TxLog::company(55);
            TxLog::signature(false);
            TxLog::ref('telecaller_events', 9);
            TxLog::summary('Hello from the handler');

            return response()->json(['ok' => false], 401);
        });
        Route::post('api/_txlog/with-job', function () {
            TxlogOkJob::dispatch();

            return response()->json(['ok' => true]);
        });
        Route::post('api/_txlog/with-failing-job', function () {
            try {
                TxlogFailingJob::dispatch();
            } catch (\Throwable) {
            }

            return response()->json(['ok' => true]);
        });
        Route::middleware(['web', 'auth'])->post('_txlog/save', fn () => response()->json(['saved' => true]));
        Route::middleware(['web', 'auth'])->get('_txlog/page', fn () => response('<html>hi</html>'));
    }

    protected function tearDown(): void
    {
        Writer::reset();
        Writer::$baseLevel = 0;
        TraceContext::reset();
        parent::tearDown();
    }

    private function company(string $name = 'Acme'): User
    {
        $company = User::factory()->create(['name' => $name]);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $company->assignRole('Admin');

        return $company;
    }

    /* ---------------- switch ---------------- */

    public function test_nothing_is_logged_while_the_switch_is_off(): void
    {
        config(['transactionlog.enabled' => false]);

        $res = $this->postJson('/api/_txlog/echo', ['name' => 'Ravi'])->assertOk();

        $this->assertSame(0, TransactionLog::count());
        $this->assertNull($res->headers->get('X-Setu-Trace-Id'));
    }

    /* ---------------- incoming ---------------- */

    public function test_an_api_request_is_logged_in_full_with_secrets_masked(): void
    {
        $res = $this->withHeaders(['Authorization' => 'Bearer abcdefghijklmnop1234', 'X-Custom' => 'yes'])
            ->postJson('/api/_txlog/echo?page=2&access_token=tok123456789', ['name' => 'Ravi', 'password' => 'hunter2', 'nested' => ['api_key' => 'k-1']])
            ->assertOk();

        $log = TransactionLog::with('body')->firstOrFail();
        $this->assertSame($res->headers->get('X-Setu-Trace-Id'), $log->trace_id);
        $this->assertTrue($log->is_root);
        $this->assertSame('in', $log->direction);
        $this->assertSame('api', $log->kind);
        $this->assertSame('POST', $log->method);
        $this->assertSame('/api/_txlog/echo', $log->path);
        $this->assertSame(200, $log->status_code);
        $this->assertSame('ok', $log->outcome);
        $this->assertNotNull($log->duration_ms);
        $this->assertGreaterThan(0, $log->request_bytes);
        $this->assertGreaterThan(0, $log->response_bytes);

        $body = $log->body;
        $req = json_decode($body->request_body, true);
        $this->assertSame('Ravi', $req['name']);
        $this->assertSame('[redacted]', $req['password']);
        $this->assertSame('[redacted]', $req['nested']['api_key']);
        $this->assertStringNotContainsString('hunter2', $body->request_body);

        $headers = $body->headersOf('request');
        $this->assertSame('Bearer ****1234', $headers['authorization']);
        $this->assertSame('yes', $headers['x-custom']);

        $this->assertStringContainsString('page=2', $body->request_query);
        $this->assertStringContainsString('access_token=[redacted]', $body->request_query);
        $this->assertStringNotContainsString('tok123456789', $body->request_query);
        $this->assertSame('Ravi', json_decode($body->response_body, true)['echo']);
    }

    public function test_a_secret_in_the_url_path_is_masked(): void
    {
        $this->postJson('/api/_txlog/hook/abcdefghijklmnopqrstuvwxyz123456', ['x' => 1])->assertOk();

        $log = TransactionLog::firstOrFail();
        $this->assertSame('/api/_txlog/hook/****3456', $log->path);
        $this->assertStringNotContainsString('abcdefghijklmnop', (string) json_encode($log->toArray()));
    }

    public function test_handlers_can_add_company_signature_and_a_related_record(): void
    {
        $this->postJson('/api/_txlog/enrich', ['event' => 'call.created'])->assertStatus(401);

        $log = TransactionLog::firstOrFail();
        $this->assertSame(55, $log->company_id);
        $this->assertFalse($log->signature_valid);
        $this->assertSame('telecaller_events', $log->ref_type);
        $this->assertSame(9, $log->ref_id);
        $this->assertSame('Hello from the handler', $log->summary);
        $this->assertSame('client_error', $log->outcome);
    }

    public function test_people_using_the_app_are_logged_for_saves_but_not_for_page_views(): void
    {
        $company = $this->company();
        $employee = User::factory()->create(['name' => 'Asha', 'admin_id' => $company->id]);

        $this->actingAs($employee)->get('/_txlog/page')->assertOk();
        $this->assertSame(0, TransactionLog::count(), 'page views are off by default');

        $this->actingAs($employee)->postJson('/_txlog/save', ['title' => 'x', 'password' => 'nope'])->assertOk();

        $log = TransactionLog::with('body')->firstOrFail();
        $this->assertSame('ui', $log->kind);
        $this->assertSame('web-ui', $log->integration);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame($employee->id, $log->actor_id);
        $this->assertStringContainsString('Asha', $log->actor_label);
        $this->assertSame($company->id, $log->company_id, 'an employee belongs to its company');
        $this->assertStringContainsString('[redacted]', $log->body->request_body);

        config(['transactionlog.log_ui_gets' => true]);
        $this->actingAs($employee)->get('/_txlog/page')->assertOk();
        $this->assertSame(2, TransactionLog::count());
        $this->assertNull(TransactionLog::where('method', 'GET')->first()->body->response_body, 'a page the app shows is not stored');
    }

    public function test_an_mcp_call_is_attributed_to_the_company_named_in_it(): void
    {
        $company = $this->company('Mcp Co');
        config(['mcp.master_token' => 'test-master-token']);

        $this->withToken('test-master-token')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'list_leads', 'arguments' => ['admin_email' => $company->email, 'password' => 'x']],
        ]);

        $log = TransactionLog::with('body')->firstOrFail();
        $this->assertSame('mcp', $log->integration);
        $this->assertSame('mcp', $log->kind);
        $this->assertSame($company->id, $log->company_id);
        $this->assertSame('MCP tools/call · list_leads', $log->summary);
        $this->assertStringContainsString('MCP master token', $log->actor_label);
        $this->assertStringContainsString($company->email, $log->actor_label);
        $this->assertStringNotContainsString('"password":"x"', $log->body->request_body);
    }

    public function test_a_refused_machine_request_is_logged_too(): void
    {
        $this->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);

        $log = TransactionLog::firstOrFail();
        $this->assertSame('mcp', $log->integration);
        $this->assertSame(401, $log->status_code);
        $this->assertSame('client_error', $log->outcome);
        $this->assertSame('Unauthorized', $log->error);
    }

    /* ---------------- outgoing ---------------- */

    public function test_a_call_going_out_is_logged_with_secrets_masked(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);

        Http::withToken('super-secret-token-abcdef')
            ->post('https://graph.facebook.com/v18.0/123/messages?access_token=tok123456789012&limit=5', ['to' => '+911234567890', 'api_key' => 'zzz']);
        Writer::flush();

        $log = TransactionLog::with('body')->firstOrFail();
        $this->assertSame('out', $log->direction);
        $this->assertSame('http', $log->kind);
        $this->assertSame('meta', $log->integration);
        $this->assertSame('graph.facebook.com', $log->host);
        $this->assertSame('/v18.0/123/messages', $log->path);
        $this->assertSame(200, $log->status_code);
        $this->assertSame('ok', $log->outcome);
        $this->assertTrue($log->is_root, 'a lone call is its own transaction');
        $this->assertSame('system', $log->actor_type);

        $headers = $log->body->headersOf('request');
        $this->assertSame('Bearer ****cdef', $headers['Authorization']);
        $this->assertStringContainsString('limit=5', $log->body->request_query);
        $this->assertStringContainsString('access_token=[redacted]', $log->body->request_query);
        $req = json_decode($log->body->request_body, true);
        $this->assertSame('+911234567890', $req['to']);
        $this->assertSame('[redacted]', $req['api_key']);
        $this->assertSame('wamid.1', json_decode($log->body->response_body, true)['messages'][0]['id']);
    }

    public function test_a_call_that_fails_to_connect_is_logged_and_still_throws_to_its_caller(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        try {
            Http::post('https://api.msg91.com/api/v5/whatsapp', ['a' => 1]);
            $this->fail('the caller must still get the exception');
        } catch (ConnectionException $e) {
            $this->assertStringContainsString('timed out', $e->getMessage());
        }
        Writer::flush();

        $log = TransactionLog::firstOrFail();
        $this->assertSame('msg91', $log->integration);
        $this->assertSame('failed', $log->outcome);
        $this->assertNull($log->status_code);
        $this->assertStringContainsString('timed out', $log->error);
    }

    public function test_a_server_error_from_the_other_side_is_marked(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Rate limit hit']], 503)]);

        Http::post('https://api.openai.com/v1/chat/completions', ['model' => 'x']);
        Writer::flush();

        $log = TransactionLog::firstOrFail();
        $this->assertSame('ai', $log->integration);
        $this->assertSame(503, $log->status_code);
        $this->assertSame('server_error', $log->outcome);
        $this->assertSame('Rate limit hit', $log->error);
    }

    public function test_callers_can_hint_integration_company_attempt_and_related_record(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);

        Http::withOptions(['setu_log' => [
            'integration' => 'customer-webhook', 'company_id' => 7, 'ref_type' => 'webhook_deliveries', 'ref_id' => 5,
            'attempt' => 2, 'summary' => 'Webhook v1 lead.created → example.com',
        ]])->post('https://example.com/hook', ['event' => 'lead.created']);
        Writer::flush();

        $log = TransactionLog::firstOrFail();
        $this->assertSame('customer-webhook', $log->integration);
        $this->assertSame('webhook', $log->kind);
        $this->assertSame(7, $log->company_id);
        $this->assertSame('webhook_deliveries', $log->ref_type);
        $this->assertSame(5, $log->ref_id);
        $this->assertSame(2, $log->attempt);
        $this->assertSame('Webhook v1 lead.created → example.com', $log->summary);
    }

    public function test_an_email_is_logged_without_its_body(): void
    {
        Mail::raw('The secret body text', fn ($m) => $m->to('ravi@example.com')->subject('Your quote'));
        Writer::flush();

        $log = TransactionLog::with('body')->firstOrFail();
        $this->assertSame('mail', $log->kind);
        $this->assertSame('email', $log->integration);
        $this->assertStringContainsString('Your quote', $log->summary);
        $this->assertStringContainsString('ravi@example.com', $log->summary);
        $this->assertStringNotContainsString('The secret body text', $log->body->request_body);
        $this->assertContains('ravi@example.com', json_decode($log->body->request_body, true)['to']);
    }

    /* ---------------- one transaction, end to end ---------------- */

    public function test_a_job_queued_by_a_request_stays_in_the_same_trace(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $res = $this->postJson('/api/_txlog/with-job')->assertOk();
        $trace = $res->headers->get('X-Setu-Trace-Id');

        $rows = TransactionLog::where('trace_id', $trace)->orderBy('id')->get();
        $this->assertCount(2, $rows, 'the request and the call its job made');

        $call = $rows->firstWhere('direction', 'out');
        $request = $rows->firstWhere('direction', 'in');
        $this->assertSame('meta', $call->integration);
        $this->assertFalse($call->is_root);
        $this->assertTrue($request->is_root);
        $this->assertSame(0, TransactionLog::where('kind', 'job')->count(), 'successful jobs are not logged by default');
    }

    public function test_a_failed_job_is_logged_with_its_error_and_stays_in_the_trace(): void
    {
        $res = $this->postJson('/api/_txlog/with-failing-job')->assertOk();
        $trace = $res->headers->get('X-Setu-Trace-Id');

        $job = TransactionLog::where('kind', 'job')->firstOrFail();
        $this->assertSame($trace, $job->trace_id);
        $this->assertSame('failed', $job->outcome);
        $this->assertSame('internal', $job->direction);
        $this->assertSame('the job blew up', $job->error);
        $this->assertStringContainsString('TxlogFailingJob', $job->summary);
        $this->assertNull(TraceContext::id(), 'the trace is closed once everything is over');
    }

    public function test_calls_made_by_a_queued_job_are_filed_under_the_person_and_company_that_caused_them(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $company = $this->company('Queue Co');
        $employee = User::factory()->create(['name' => 'Asha', 'admin_id' => $company->id]);
        Route::middleware(['web', 'auth'])->post('_txlog/send-later', function () {
            TxlogNobodySignedInJob::dispatch();

            return response()->json(['queued' => true]);
        });

        $res = $this->actingAs($employee)->postJson('/_txlog/send-later')->assertOk();

        $call = TransactionLog::where('direction', 'out')->firstOrFail();
        $this->assertSame($res->headers->get('X-Setu-Trace-Id'), $call->trace_id);
        $this->assertSame('user', $call->actor_type, 'the worker has nobody signed in, the job carried the person');
        $this->assertSame($employee->id, $call->actor_id);
        $this->assertStringContainsString('Asha', $call->actor_label);
        $this->assertSame($company->id, $call->company_id);
    }

    public function test_every_job_can_be_logged_when_asked(): void
    {
        config(['transactionlog.log_jobs' => 'all']);
        Http::fake(['*' => Http::response('ok', 200)]);

        $this->postJson('/api/_txlog/with-job')->assertOk();

        $job = TransactionLog::where('kind', 'job')->firstOrFail();
        $this->assertSame('ok', $job->outcome);
        $this->assertStringContainsString('TxlogOkJob', $job->summary);
    }

    public function test_records_the_transaction_touched_are_listed(): void
    {
        $company = $this->company('Touch Co');
        $pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $company->id, 'admin_id' => $company->id]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $contact = Contact::create(['name' => 'Ravi', 'admin_id' => $company->id, 'created_by' => $company->id]);
        $ids = [];
        Route::post('api/_txlog/make-lead', function () use ($contact, $pipeline, $stage, $company, &$ids) {
            $lead = Lead::create(['contact_id' => $contact->id, 'title' => 'Big deal', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id,
                'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id]);
            $lead->update(['value' => 5000, 'priority' => 'high']);
            $ids['lead'] = $lead->id;

            return response()->json(['id' => $lead->id]);
        });

        $this->postJson('/api/_txlog/make-lead')->assertOk();

        $affected = json_decode(TransactionLog::with('body')->firstOrFail()->body->affected, true);
        $this->assertContains(['model' => 'lead', 'id' => $ids['lead'], 'action' => 'created'], $affected);
        $updated = collect($affected)->firstWhere('action', 'updated');
        $this->assertSame('lead', $updated['model']);
        $this->assertEqualsCanonicalizing(['value', 'priority'], $updated['fields']);
    }

    /* ---------------- never harms what it logs ---------------- */

    public function test_a_broken_log_never_breaks_the_request(): void
    {
        Writer::$inserter = fn () => throw new \RuntimeException('the log database is down');

        $this->postJson('/api/_txlog/echo', ['name' => 'Ravi'])->assertOk()->assertJson(['echo' => 'Ravi']);

        $this->assertSame(0, Writer::pending(), 'it gave up instead of piling rows up');
        $this->assertSame(0, TransactionLog::count());
    }

    public function test_rows_are_held_back_inside_a_database_transaction(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);

        DB::beginTransaction();   // level 2: the app's own transaction, on top of the test's
        Http::post('https://example.com/x', []);
        Writer::flush();
        $this->assertSame(1, Writer::pending(), 'a rollback would otherwise delete the row');
        $this->assertSame(0, TransactionLog::count());
        DB::rollBack();

        Writer::flush();
        $this->assertSame(0, Writer::pending());
        $this->assertSame(1, TransactionLog::count());
    }
}
