<?php

namespace Tests\Feature;

use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\IngestRetryException;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Messages that arrive together must not lose a message or make two leads for one customer:
 *  - a customer's messages are stored one at a time (lock per company + number, even across two of our numbers);
 *  - a chat another request created a moment earlier is reused, not an error;
 *  - a failure that a retry fixes makes the webhook answer 503 (the gateway then resends), others are only logged.
 * The real two-process race is checked with the experiment described in the pull request; these tests pin each
 * part of the fix down deterministically in one process.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 */
class WaLiteIngestConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private WaLiteAccount $account;
    private WaLiteAccount $account2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Owner']);
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $make = fn (string $name, string $phone) => WaLiteAccount::create([
            'admin_id' => $this->admin->id, 'name' => $name, 'phone' => $phone, 'status' => 'connected', 'created_by' => $this->admin->id,
        ]);
        $this->account = $make('Number 1', '919000000001');
        $this->account2 = $make('Number 2', '919000000002');
    }

    // ------------------------------------------------------------------------------------ helpers

    private function msg(string $id, string $phone = '919876500001', array $over = []): array
    {
        return $over + [
            'id' => $id, 'jid' => $phone.'@s.whatsapp.net', 'phone' => $phone, 'from_me' => false,
            'type' => 'text', 'text' => 'Hello', 'push_name' => 'Customer', 'timestamp' => time(), 'history' => false,
        ];
    }

    private function ingest(array $messages, ?WaLiteAccount $account = null): void
    {
        app(MessageIngestor::class)->handle($account ?? $this->account, 'messages', ['messages' => $messages]);
    }

    private function lockName(string $phoneKey): string
    {
        return 'walite:customer:'.$this->admin->id.':'.$phoneKey;
    }

    private function liveLeads(): int
    {
        return DB::table('leads')->where('admin_id', $this->admin->id)->whereNull('deleted_at')->count();
    }

    private function stored(string $waId): int
    {
        return WaLiteMessage::where('wa_message_id', $waId)->count();
    }

    // ------------------------------------------------------------------------------------ the customer lock

    public function test_a_message_is_stored_while_its_customers_lock_is_held_and_the_lock_is_released_after(): void
    {
        $seen = [];
        WaLiteMessage::creating(function () use (&$seen) {
            $mine = Cache::lock($this->lockName('9876500001'), 5);
            $other = Cache::lock($this->lockName('9876500002'), 5);
            $seen[] = [$mine->get(), $other->get()];
            $other->release();
        });

        $this->ingest([$this->msg('m1')]);

        $this->assertSame([[false, true]], $seen, 'this customer is locked while storing, another customer is not');
        $this->assertTrue(Cache::lock($this->lockName('9876500001'), 5)->get(), 'the lock is released afterwards');
    }

    public function test_the_same_customer_is_locked_alike_on_both_of_our_numbers(): void
    {
        $seen = [];
        WaLiteMessage::creating(function () use (&$seen) {
            $seen[] = Cache::lock($this->lockName('9876500001'), 5)->get();
        });

        $this->ingest([$this->msg('a1')], $this->account);
        $this->ingest([$this->msg('b1')], $this->account2);

        $this->assertSame([false, false], $seen, 'one lock for the customer, whichever number they write to');
        $this->assertSame(1, $this->liveLeads(), 'and so one lead');
    }

    public function test_the_lock_is_released_even_when_storing_fails(): void
    {
        $poison = $this->msg('p1', '919876500009', ['jid' => str_repeat('1', 200).'@s.whatsapp.net']);   // jid column is 128 long

        $this->ingest([$poison]);

        $this->assertSame(0, $this->stored('p1'));
        $this->assertTrue(Cache::lock($this->lockName('9876500009'), 5)->get());
    }

    public function test_without_lock_support_the_message_is_still_stored(): void
    {
        Cache::partialMock()->shouldReceive('lock')->andThrow(new \RuntimeException('this cache has no locks'));

        $this->ingest([$this->msg('m1')]);

        $this->assertSame(1, $this->stored('m1'));
        $this->assertSame(1, $this->liveLeads());
    }

    // ------------------------------------------------------------------------------------ retry

    public function test_a_busy_customer_asks_for_a_retry_while_the_rest_of_the_batch_is_stored_and_a_resend_adds_no_duplicates(): void
    {
        config(['walite.ingest_lock_wait' => 0]);
        $held = Cache::lock($this->lockName('9876500001'), 60);
        $this->assertTrue($held->get());
        $batch = [$this->msg('x1', '919876500001'), $this->msg('y1', '919876500002')];

        try {
            $this->ingest($batch);
            $this->fail('A message that could not be stored yet must ask for a retry.');
        } catch (IngestRetryException $e) {
            $this->assertStringContainsString('still being stored', $e->getPrevious()?->getMessage() ?: $e->getMessage());
        }
        $this->assertSame(0, $this->stored('x1'));
        $this->assertSame(1, $this->stored('y1'), 'the other customer in the batch was stored');

        $held->release();
        $this->ingest($batch);   // the gateway sends the event again

        $this->assertSame(1, $this->stored('x1'));
        $this->assertSame(1, $this->stored('y1'), 'stored once, not twice');
        $this->assertSame(2, $this->liveLeads());
    }

    public function test_the_webhook_answers_503_when_a_message_cannot_be_stored_yet_and_200_once_it_can(): void
    {
        config(['walite.webhook_secret' => 'test-secret', 'walite.ingest_lock_wait' => 0]);
        $body = json_encode(['event' => 'messages', 'session' => $this->account->session_key, 'data' => ['messages' => [$this->msg('w1')]]]);
        $post = fn () => $this->call('POST', '/walite/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WALITE_SIGNATURE' => hash_hmac('sha256', $body, 'test-secret'),
        ], $body);
        $held = Cache::lock($this->lockName('9876500001'), 60);
        $this->assertTrue($held->get());

        $post()->assertStatus(503)->assertJson(['ok' => false, 'retry' => true]);
        $this->assertSame(0, $this->stored('w1'));

        $held->release();
        $post()->assertOk()->assertJson(['ok' => true]);
        $post()->assertOk();   // resent: nothing doubled
        $this->assertSame(1, $this->stored('w1'));
    }

    public function test_a_message_that_can_never_be_stored_is_logged_not_retried_and_does_not_hold_up_the_rest(): void
    {
        $poison = $this->msg('p1', '919876500009', ['jid' => str_repeat('1', 200).'@s.whatsapp.net']);

        $this->ingest([$poison, $this->msg('ok1')]);   // must not throw: a retry could never fix it

        $this->assertSame(0, $this->stored('p1'));
        $this->assertSame(1, $this->stored('ok1'));
    }

    public static function errors(): array
    {
        $db = function (int $driverCode, string $state = 'HY000') {
            return function () use ($driverCode, $state) {
                $pdo = new \PDOException('driver error');
                $pdo->errorInfo = [$state, $driverCode, 'driver error'];

                return new QueryException('mysql', 'select 1', [], $pdo);
            };
        };
        $state40001 = function () {
            $pdo = new \PDOException('serialization failure');
            (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, '40001');

            return new QueryException('mysql', 'select 1', [], $pdo);
        };

        return [
            'deadlock' => [$db(1213, '40001'), true],
            'lock wait timeout' => [$db(1205), true],
            'duplicate entry (another request just wrote it)' => [$db(1062, '23000'), true],
            'serialization failure by SQLSTATE' => [$state40001, true],
            'our own busy answer' => [fn () => new IngestRetryException('busy'), true],
            'data too long' => [$db(1406, '22001'), false],
            'syntax error' => [$db(1064, '42000'), false],
            'a plain bug' => [fn () => new \RuntimeException('boom'), false],
        ];
    }

    /** @dataProvider errors */
    public function test_which_errors_are_worth_a_retry(callable $make, bool $transient): void
    {
        $this->assertSame($transient, MessageIngestor::isTransient($make()));
    }

    // ------------------------------------------------------------------------------------ chat made a moment earlier

    public function test_a_chat_another_request_created_a_moment_earlier_is_reused_and_the_message_is_not_lost(): void
    {
        $once = false;
        WaLiteChat::creating(function (WaLiteChat $chat) use (&$once) {
            if ($once) {
                return;
            }
            $once = true;
            // the other request commits this very chat just before ours is inserted
            DB::table('walite_chats')->insert([
                'account_id' => $chat->account_id, 'jid' => $chat->jid, 'phone' => $chat->phone, 'phone_key' => $chat->phone_key,
                'name' => 'Made by the other request', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->ingest([$this->msg('d1')]);

        $chats = WaLiteChat::where('account_id', $this->account->id)->where('phone_key', '9876500001')->get();
        $this->assertCount(1, $chats, 'one chat, not two');
        $this->assertSame(1, $this->stored('d1'), 'the message was not lost');
        $this->assertSame($chats[0]->id, (int) WaLiteMessage::where('wa_message_id', 'd1')->value('chat_id'));
        $this->assertNotNull($chats[0]->fresh()->lead_id, 'and the customer still gets a lead');
        $this->assertSame(1, $this->liveLeads());
    }

    // ------------------------------------------------------------------------------------ our own replies

    public function test_a_reply_we_sent_is_recorded_under_the_same_lock_and_still_recorded_when_the_lock_stays_busy(): void
    {
        $sent = fn (string $id) => ['id' => $id, 'jid' => '919876500001@s.whatsapp.net', 'phone' => '919876500001', 'timestamp' => time()];
        $ingestor = app(MessageIngestor::class);
        $seen = [];
        WaLiteMessage::creating(function () use (&$seen) {
            $seen[] = Cache::lock($this->lockName('9876500001'), 5)->get();
        });

        $ingestor->recordOutgoing($this->account, $sent('out1'), 'Hi', null, $this->admin->id);
        $this->assertSame([false], $seen, 'recorded while holding the customer lock');

        config(['walite.ingest_lock_wait' => 0]);
        $held = Cache::lock($this->lockName('9876500001'), 60);
        $this->assertTrue($held->get());
        $message = $ingestor->recordOutgoing($this->account, $sent('out2'), 'Hi again', null, $this->admin->id);   // already sent: must not fail

        $this->assertSame('out2', $message->wa_message_id);
        $this->assertSame(1, $this->stored('out2'));
    }
}
