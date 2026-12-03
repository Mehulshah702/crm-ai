<?php

namespace Tests\Unit\TransactionLog;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * txlog:purge: every row older than 24 hours leaves BOTH tables (transaction_logs and transaction_log_bodies),
 * it runs every hour, and it checks itself. Run on MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (sqlite cannot run this suite's old migrations).
 */
class PurgeTest extends TestCase
{
    use RefreshDatabase;

    private function row(string $startedAt, string $outcome = 'ok', bool $body = true): int
    {
        $id = DB::table('transaction_logs')->insertGetId([
            'trace_id' => strtoupper(substr(md5(uniqid('', true)), 0, 26)), 'direction' => 'in', 'kind' => 'api', 'outcome' => $outcome,
            'has_body' => $body, 'started_at' => $startedAt, 'created_at' => $startedAt,
        ]);
        if ($body) {
            DB::table('transaction_log_bodies')->insert(['log_id' => $id, 'request_body' => 'x', 'response_body' => 'y']);
        }

        return $id;
    }

    private function ago(string $interval): string
    {
        return now()->sub($interval)->format('Y-m-d H:i:s.v');
    }

    private function exists(int $id): array
    {
        return [DB::table('transaction_logs')->where('id', $id)->exists(), DB::table('transaction_log_bodies')->where('log_id', $id)->exists()];
    }

    public function test_the_default_limit_is_24_hours(): void
    {
        $this->assertSame(24, config('transactionlog.retention.hours'));
    }

    public function test_rows_older_than_24_hours_go_from_both_tables_and_newer_ones_stay(): void
    {
        $old = $this->row($this->ago('25 hours'));
        $justOver = $this->row($this->ago('24 hours 1 minute'));
        $failedOld = $this->row($this->ago('3 days'), 'server_error');
        $noBodyOld = $this->row($this->ago('2 days'), 'ok', false);
        $justUnder = $this->row($this->ago('23 hours 59 minutes'));
        $fresh = $this->row($this->ago('5 minutes'), 'failed');

        $this->assertSame(0, Artisan::call('txlog:purge'));

        foreach ([$old, $justOver, $failedOld, $noBodyOld] as $id) {
            $this->assertSame([false, false], $this->exists($id), "row {$id} is older than 24 hours: row and body must be gone");
        }
        $this->assertSame([true, true], $this->exists($justUnder), 'inside the 24 hours: stays');
        $this->assertSame([true, true], $this->exists($fresh), 'a recent failed call stays');
        $this->assertSame(0, DB::table('transaction_logs')->where('started_at', '<', $this->ago('24 hours'))->count());
    }

    public function test_bodies_without_a_row_are_removed_too_and_bodies_of_kept_rows_are_not(): void
    {
        $kept = $this->row($this->ago('1 hour'));
        DB::table('transaction_log_bodies')->insert(['log_id' => 987654, 'request_body' => 'orphan']);

        Artisan::call('txlog:purge');

        $this->assertSame(0, DB::table('transaction_log_bodies')->where('log_id', 987654)->count());
        $this->assertSame([true, true], $this->exists($kept));
    }

    public function test_it_removes_more_than_one_chunk(): void
    {
        $old = $this->ago('30 hours');
        $rows = [];
        for ($i = 0; $i < 250; $i++) {
            $rows[] = ['trace_id' => str_pad((string) $i, 26, '0', STR_PAD_LEFT), 'direction' => 'in', 'kind' => 'api', 'outcome' => 'ok', 'has_body' => 1, 'started_at' => $old, 'created_at' => $old];
        }
        DB::table('transaction_logs')->insert($rows);
        DB::table('transaction_log_bodies')->insert(DB::table('transaction_logs')->pluck('id')->map(fn ($id) => ['log_id' => $id, 'request_body' => 'x'])->all());
        $kept = $this->row($this->ago('1 hour'));
        $this->assertSame(251, DB::table('transaction_logs')->count());

        Artisan::call('txlog:purge', ['--chunk' => 100]);   // 100 is the smallest chunk: 250 rows = three rounds

        $this->assertSame(1, DB::table('transaction_logs')->count());
        $this->assertSame(1, DB::table('transaction_log_bodies')->count());
        $this->assertSame([true, true], $this->exists($kept));
    }

    public function test_the_hours_option_and_the_config_change_the_limit(): void
    {
        config(['transactionlog.retention.hours' => 6]);
        $sevenHours = $this->row($this->ago('7 hours'));
        $threeHours = $this->row($this->ago('3 hours'));
        Artisan::call('txlog:purge');
        $this->assertSame([false, false], $this->exists($sevenHours));
        $this->assertSame([true, true], $this->exists($threeHours));

        Artisan::call('txlog:purge', ['--hours' => 2]);   // the option wins over the config
        $this->assertSame([false, false], $this->exists($threeHours));
    }

    public function test_a_clean_run_says_so_and_writes_one_line_to_the_log(): void
    {
        Log::spy();
        $this->row($this->ago('26 hours'));

        $this->assertSame(0, Artisan::call('txlog:purge'));

        $output = Artisan::output();   // reading it empties it: read once
        $this->assertStringContainsString('Removed 1 rows and 1 bodies older than 24 hours', $output);
        $this->assertStringContainsString('none left', $output);
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => str_contains($message, 'hourly purge check ok') && ($context['rows_removed'] ?? null) === 1)->once();
    }

    public function test_the_check_fails_loudly_when_an_old_row_is_still_there_afterwards(): void
    {
        Log::spy();
        $this->row($this->ago('26 hours'));
        $inserted = false;
        // simulate "something wrote an old row while the purge was running": it appears right after the first delete
        DB::listen(function ($query) use (&$inserted) {
            if (! $inserted && str_starts_with($query->sql, 'delete from `transaction_logs`')) {
                $inserted = true;
                $this->row($this->ago('48 hours'), 'ok', false);
            }
        });

        $this->assertSame(1, Artisan::call('txlog:purge'), 'a failed check is a failed run');

        $this->assertStringContainsString('Check failed', Artisan::output());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => str_contains($message, 'FAILED') && ($context['rows_left'] ?? 0) === 1)->once();
    }

    public function test_it_is_scheduled_every_hour(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn (Event $e) => str_contains($e->command, 'txlog:purge'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('0 * * * *', $event->expression, 'on the hour, every hour');
        $this->assertTrue($event->withoutOverlapping, 'two runs never overlap');
    }
}
