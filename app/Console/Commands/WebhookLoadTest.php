<?php

namespace App\Console\Commands;

use App\Jobs\SendWebhookJob;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookLanes;
use App\Services\Webhooks\WebhookPayload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Load test of webhook delivery (legacy webhooks, the lanes of config/webhooks.php):
 *
 *   php artisan webhooks:loadtest --admin=test@company.com --lane=live --events=2000 --bulk-events=3000
 *
 * Starts a local receiver (php -S, answering 200 after --receiver-ms) and the same worker processes the scheduler
 * starts (config/queue.php scheduled_workers), queues --events deliveries in --lane (and optionally --bulk-events in
 * the bulk lane at the same time) for ONE temporary endpoint of the named company, and reports per lane: deliveries a
 * minute, p50 / p95 latency (queued -> delivered), the CPU load and MySQL threads running while it ran. Only the
 * temporary endpoint gets anything; it and its deliveries are removed at the end.
 *
 * Run it on a staging copy, or with the scheduler's own webhook workers stopped: they would take these jobs too and
 * refuse the 127.0.0.1 receiver (private address). Refuses APP_ENV=production unless --force.
 */
class WebhookLoadTest extends Command
{
    protected $signature = 'webhooks:loadtest
        {--admin= : E-mail of a TEST company admin (its other endpoints get nothing)}
        {--lane=live : Lane of the events: live, normal, low or bulk}
        {--events=2000 : Deliveries in that lane}
        {--bulk-events=0 : Deliveries in the bulk lane at the same time (live-while-bulk test)}
        {--receiver-ms=20 : How long the receiver takes to answer}
        {--port=8765 : Port of the local receiver}
        {--timeout=600 : Give up after this many seconds}
        {--no-workers : Do not start workers (use workers already running with WEBHOOKS_ALLOW_PRIVATE_HOSTS=true)}
        {--force : Allow APP_ENV=production}';

    protected $description = 'Load-test webhook delivery per lane against a local receiver (deliveries/min, p95, CPU, MySQL threads)';

    /** One event name per lane, chosen to land in it. */
    private const EVENT = ['live' => 'walite.message.received', 'normal' => 'lead.updated', 'low' => 'followup.missed', 'bulk' => 'lead.updated'];

    /** @var Process[] */
    private array $processes = [];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('This is production. Run it on a staging copy, or add --force if you really mean it.');

            return self::FAILURE;
        }
        $lane = (string) $this->option('lane');
        if (! isset(self::EVENT[$lane])) {
            $this->error('--lane must be live, normal, low or bulk.');

            return self::FAILURE;
        }
        $admin = User::where('email', (string) $this->option('admin'))->first();
        if (! $admin) {
            $this->error('Name a test company with --admin=<email of its admin>.');

            return self::FAILURE;
        }
        if (app()->configurationIsCached() && ! $this->option('no-workers')) {
            $this->warn('The config is cached, so the workers started here cannot be told to allow the 127.0.0.1 receiver. Run php artisan config:clear on this (staging) copy first, or set WEBHOOKS_ALLOW_PRIVATE_HOSTS=true and WEBHOOKS_ALLOW_HTTP=true in its .env.');
        }
        $port = (int) $this->option('port');
        $endpoint = null;

        try {
            $this->startReceiver($port, (int) $this->option('receiver-ms'));
            $endpoint = WebhookEndpoint::create([
                'admin_id' => $admin->id, 'name' => 'Load test '.now()->format('H:i'), 'url' => "http://127.0.0.1:{$port}/hook",
                'secret' => 'whsec_'.Str::random(24), 'events' => array_values(array_unique(self::EVENT)), 'is_active' => true,
            ]);
            // Only the temporary endpoint is cached for this company in this process; deliveries are written directly.
            config(['webhooks.allow_http' => true, 'webhooks.allow_private_hosts' => true]);

            $runs = [$lane => (int) $this->option('events')];
            if ((int) $this->option('bulk-events') > 0) {
                $runs['bulk'] = ($runs['bulk'] ?? 0) + (int) $this->option('bulk-events');
            }
            $started = now();
            foreach ($runs as $l => $n) {
                $this->queue($endpoint, $l, $n);
            }
            $this->info('Queued '.array_sum($runs).' deliveries ('.json_encode($runs).').');

            if (! $this->option('no-workers')) {
                $this->startWorkers();
            }
            $samples = $this->waitAndSample($endpoint, array_sum($runs), (int) $this->option('timeout'));
            $this->report($endpoint, $started, $samples);
        } finally {
            foreach ($this->processes as $p) {
                $p->stop(3);
            }
            if ($endpoint) {
                WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->delete();
                $endpoint->delete();
            }
        }

        return self::SUCCESS;
    }

    private function queue(WebhookEndpoint $endpoint, string $lane, int $n): void
    {
        $event = self::EVENT[$lane];
        $batch = $lane === 'bulk' ? 'loadtest:'.Str::random(8) : null;
        $hasOrigin = Schema::hasColumn('webhook_deliveries', 'bulk_batch_id');
        for ($i = 1; $i <= $n; $i++) {
            $envelope = WebhookPayload::envelope((int) $endpoint->admin_id, $event, ['loadtest' => ['n' => $i, 'lane' => $lane]]);
            $d = WebhookDelivery::create([
                'webhook_endpoint_id' => $endpoint->id, 'admin_id' => $endpoint->admin_id, 'event' => $event,
                'event_id' => $envelope['id'], 'delivery_id' => (string) Str::uuid(), 'payload' => $envelope, 'status' => WebhookDelivery::PENDING,
            ] + ($hasOrigin && $batch ? ['origin' => 'system', 'bulk_batch_id' => $batch] : []));
            SendWebhookJob::dispatch($d->id)->onQueue(WebhookLanes::queueFor($event, $batch));
        }
    }

    private function startReceiver(int $port, int $ms): void
    {
        $dir = storage_path('app/loadtest');
        @mkdir($dir, 0775, true);
        file_put_contents($dir.'/receiver.php', '<?php usleep('.max(0, $ms)." * 1000); http_response_code(200); echo 'ok';\n");
        $p = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", $dir.'/receiver.php']);
        $p->setTimeout(null);
        $p->start();
        $this->processes[] = $p;
        usleep(500_000);
        if (! $p->isRunning()) {
            throw new \RuntimeException("The receiver could not start on port {$port}: ".$p->getErrorOutput());
        }
    }

    /** The same workers the scheduler starts, with private hosts allowed for the receiver. */
    private function startWorkers(): void
    {
        $env = ['WEBHOOKS_ALLOW_PRIVATE_HOSTS' => 'true', 'WEBHOOKS_ALLOW_HTTP' => 'true'];
        $count = 0;
        foreach ((array) config('queue.scheduled_workers', []) as $name => $w) {
            if (! str_starts_with((string) $name, 'webhooks') || str_starts_with((string) $name, 'webhooks-v2')) {
                continue;
            }
            for ($i = 1; $i <= (int) $w['processes']; $i++) {
                $p = new Process([PHP_BINARY, base_path('artisan'), 'queue:work', '--queue='.$w['queues'], '--sleep=1', '--tries=1', '--timeout=30',
                    '--max-time='.((int) $this->option('timeout') + 30)], base_path(), $env);
                $p->setTimeout(null);
                $p->start();
                $this->processes[] = $p;
                $count++;
            }
        }
        $this->info("Started {$count} webhook worker(s) as config/queue.php scheduled_workers says.");
    }

    /** @return array{cpu: float[], threads: int[]} samples every 2 s until all are delivered (or the timeout) */
    private function waitAndSample(WebhookEndpoint $endpoint, int $total, int $timeout): array
    {
        $samples = ['cpu' => [], 'threads' => []];
        $until = microtime(true) + $timeout;
        $prev = $this->cpuTimes();
        while (microtime(true) < $until) {
            sleep(2);
            $now = $this->cpuTimes();
            if ($prev && $now && ($now[1] - $prev[1]) > 0) {
                $samples['cpu'][] = 100 * (1 - ($now[0] - $prev[0]) / ($now[1] - $prev[1]));
            }
            $prev = $now;
            try {
                $row = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Threads_running'");
                $samples['threads'][] = (int) ($row->Value ?? 0);
            } catch (\Throwable $e) {
                // not MySQL
            }
            $done = WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->whereIn('status', [WebhookDelivery::SUCCESS, WebhookDelivery::FAILED])->count();
            $this->output->write("\r{$done} / {$total} done");
            if ($done >= $total) {
                break;
            }
        }
        $this->newLine();

        return $samples;
    }

    /** [idle, total] jiffies from /proc/stat (Linux), or null. */
    private function cpuTimes(): ?array
    {
        $line = @file('/proc/stat')[0] ?? null;
        if (! $line) {
            return null;
        }
        $f = array_map('intval', array_slice(preg_split('/\s+/', trim($line)), 1));

        return [($f[3] ?? 0) + ($f[4] ?? 0), array_sum($f)];
    }

    private function report(WebhookEndpoint $endpoint, $started, array $samples): void
    {
        $rows = [];
        $deliveries = WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->get(['event', 'status', 'created_at', 'delivered_at', 'bulk_batch_id']);
        foreach ($deliveries->groupBy(fn ($d) => WebhookLanes::laneFor($d->event, $d->bulk_batch_id ?? null)) as $lane => $set) {
            $ok = $set->where('status', WebhookDelivery::SUCCESS)->filter(fn ($d) => $d->delivered_at);
            $lat = $ok->map(fn ($d) => $d->created_at->diffInMilliseconds($d->delivered_at))->sort()->values();
            $span = $ok->isNotEmpty() ? max(1, $ok->min('created_at')->diffInSeconds($ok->max('delivered_at'))) : 0;
            $rows[] = [$lane, $set->count(), $ok->count(), $set->where('status', WebhookDelivery::FAILED)->count(),
                $span ? round($ok->count() * 60 / $span) : 0,
                $lat->isNotEmpty() ? round($lat[(int) floor(0.5 * ($lat->count() - 1))] / 1000, 2).' s' : '—',
                $lat->isNotEmpty() ? round($lat[(int) floor(0.95 * ($lat->count() - 1))] / 1000, 2).' s' : '—'];
        }
        $this->table(['Lane', 'Queued', 'Delivered', 'Failed', 'Deliveries / min', 'p50 latency', 'p95 latency'], $rows);
        $cpu = $samples['cpu'];
        $threads = $samples['threads'];
        $this->line(sprintf('CPU: avg %s %%, max %s %% (%d CPUs). MySQL Threads_running: avg %s, max %s. Took %d s.',
            $cpu ? round(array_sum($cpu) / count($cpu)) : '?', $cpu ? round(max($cpu)) : '?', $this->cpuCount(),
            $threads ? round(array_sum($threads) / count($threads), 1) : '?', $threads ? max($threads) : '?', $started->diffInSeconds(now())));
        if ($cpu && max($cpu) > 80) {
            $this->warn('CPU went over 80 %: lower QUEUE_WEBHOOK_LIVE_WORKERS / QUEUE_WEBHOOK_WORKERS on this server.');
        }
    }

    private function cpuCount(): int
    {
        return max(1, (int) @shell_exec('nproc 2>/dev/null') ?: 1);
    }
}
