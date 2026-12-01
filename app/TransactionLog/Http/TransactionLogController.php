<?php

namespace App\TransactionLog\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\TransactionLog\Classifier;
use App\TransactionLog\Models\TransactionLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Super admin → Transaction logs. Only reachable through the `superadmin` route group.
 * The list is filtered by company, employee, direction, integration, outcome, status, time and more;
 * the detail page shows one transaction in full with everything that happened in the same trace.
 */
class TransactionLogController extends Controller
{
    private const RANGES = ['15m' => 15, '1h' => 60, '6h' => 360, '24h' => 1440, '7d' => 10080, '30d' => 43200, '90d' => 129600];

    /** "Rows per page" choices on the list. Anything else in the URL falls back to the default. */
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200, 500];

    public const PER_PAGE_DEFAULT = 50;

    public function index(Request $request)
    {
        [$from, $to] = $this->window($request);
        $base = $this->filtered($request, $from, $to);
        $perPage = $this->perPage($request);

        $logs = (clone $base)->orderByDesc('id')->simplePaginate($perPage)->withQueryString();

        $stats = (clone $base)->toBase()->selectRaw(
            "COUNT(*) AS total, SUM(CASE WHEN outcome <> 'ok' THEN 1 ELSE 0 END) AS bad, ROUND(AVG(duration_ms)) AS avg_ms, "
            ."SUM(CASE WHEN direction = 'in' THEN 1 ELSE 0 END) AS ins, SUM(CASE WHEN direction = 'out' THEN 1 ELSE 0 END) AS outs, "
            .'COALESCE(SUM(COALESCE(request_bytes, 0) + COALESCE(response_bytes, 0)), 0) AS bytes'
        )->first();

        $breakdown = fn (string $col) => (clone $base)->toBase()->whereNotNull($col)->select($col)
            ->selectRaw("COUNT(*) AS n, SUM(CASE WHEN outcome <> 'ok' THEN 1 ELSE 0 END) AS bad")
            ->groupBy($col)->orderByDesc('n')->limit(8)->get();
        $byIntegration = $breakdown('integration');
        $byCompany = $breakdown('company_id');
        $byActor = (clone $base)->toBase()->where('actor_type', 'user')->whereNotNull('actor_id')->select('actor_id', 'actor_label')
            ->selectRaw("COUNT(*) AS n, SUM(CASE WHEN outcome <> 'ok' THEN 1 ELSE 0 END) AS bad")
            ->groupBy('actor_id', 'actor_label')->orderByDesc('n')->limit(8)->get();

        $companyNames = User::whereIn('id', collect($logs->items())->pluck('company_id')->merge($byCompany->pluck('company_id'))->filter()->unique())->pluck('name', 'id');

        return view('superadmin.transaction-logs.index', [
            'logs' => $logs,
            'stats' => $stats,
            'byIntegration' => $byIntegration,
            'byCompany' => $byCompany,
            'byActor' => $byActor,
            'companyNames' => $companyNames,
            'companies' => User::role('Admin')->whereNull('admin_id')->orderBy('name')->get(['id', 'name', 'email']),
            'employees' => User::where('is_super_admin', false)->orderBy('name')->limit(3000)->get(['id', 'name', 'email', 'admin_id']),
            'integrations' => Classifier::options(),
            'ranges' => array_keys(self::RANGES),
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'from' => $from,
            'to' => $to,
            'enabled' => (bool) config('transactionlog.enabled'),
            'slowMs' => (int) config('transactionlog.slow_ms', 2000),
            'filters' => $request->all(),
        ]);
    }

    public function show(int $id)
    {
        $log = TransactionLog::with('body')->findOrFail($id);
        $body = $log->body;

        $timeline = TransactionLog::where('trace_id', $log->trace_id)->orderBy('started_at')->orderBy('id')->limit(300)->get();
        $names = User::whereIn('id', $timeline->pluck('company_id')->push($log->company_id)->filter()->unique())->pluck('name', 'id');

        return view('superadmin.transaction-logs.show', [
            'log' => $log,
            'body' => $body,
            'timeline' => $timeline,
            'companyNames' => $names,
            'requestBody' => $this->pretty($body?->request_body),
            'responseBody' => $this->pretty($body?->response_body),
            'curl' => $this->curl($log),
            'affected' => $body?->affectedList() ?? [],
        ]);
    }

    public function export(Request $request)
    {
        [$from, $to] = $this->window($request);
        $q = $this->filtered($request, $from, $to)->orderByDesc('id')->limit(10000);
        $names = User::pluck('name', 'id');

        return response()->streamDownload(function () use ($q, $names) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'trace_id', 'time', 'direction', 'kind', 'integration', 'company_id', 'company', 'actor_type', 'actor', 'method', 'host', 'path', 'status', 'outcome', 'duration_ms', 'request_bytes', 'response_bytes', 'summary', 'error']);
            $q->chunk(1000, function ($rows) use ($out, $names) {
                foreach ($rows as $r) {
                    fputcsv($out, [$r->id, $r->trace_id, $r->started_at?->format('Y-m-d H:i:s'), $r->direction, $r->kind, $r->integration, $r->company_id, $names[$r->company_id] ?? '',
                        $r->actor_type, $r->actor_label, $r->method, $r->host, $r->path, $r->status_code, $r->outcome, $r->duration_ms, $r->request_bytes, $r->response_bytes, $r->summary, $r->error]);
                }
            });
            fclose($out);
        }, 'transaction-logs-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ filters */

    /** @return array{0: Carbon, 1: Carbon} */
    private function window(Request $request): array
    {
        $now = now();

        // A calendar date (or date range) wins over the "Last …" period.
        $dateFrom = $this->parseDate($request->input('date_from'));
        $dateTo = $this->parseDate($request->input('date_to'));
        if ($dateFrom || $dateTo) {
            $from = ($dateFrom ?? $dateTo)->copy()->startOfDay();
            $to = ($dateTo ?? $dateFrom)->copy()->endOfDay();

            return $to->lt($from) ? [$to->copy()->startOfDay(), $from->copy()->endOfDay()] : [$from, $to];
        }

        $range = (string) $request->input('range', '24h');
        if ($range === 'custom') {
            $from = $this->parseTime($request->input('from')) ?? $now->copy()->subDay();
            $to = $this->parseTime($request->input('to')) ?? $now->copy();

            return [$from, $to->lt($from) ? $from->copy()->addMinute() : $to];
        }
        $minutes = self::RANGES[$range] ?? self::RANGES['24h'];

        return [$now->copy()->subMinutes($minutes), $now->copy()];
    }

    private function perPage(Request $request): int
    {
        $n = (int) $request->input('per_page');

        return in_array($n, self::PER_PAGE_OPTIONS, true) ? $n : self::PER_PAGE_DEFAULT;
    }

    private function parseTime($value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDate($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** "HH:MM" (or "HH:MM:SS") → "HH:MM:SS", anything else → null. */
    private function parseClock($value): ?string
    {
        if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $value, $m)) {
            return null;
        }

        return $m[1].':'.$m[2].':'.($m[3] ?? '00');
    }

    private function filtered(Request $request, Carbon $from, Carbon $to): Builder
    {
        $q = TransactionLog::query()->whereBetween('started_at', [$from->format('Y-m-d H:i:s.v'), $to->format('Y-m-d H:i:s.v')]);

        // Time of day, on every day inside the window (e.g. 10:00–11:30). A range that wraps midnight (22:00–02:00) works too.
        $timeFrom = $this->parseClock($request->input('time_from'));
        $timeTo = $this->parseClock($request->input('time_to'));
        if ($timeTo !== null && strlen((string) $request->input('time_to')) === 5) {
            $timeTo = substr($timeTo, 0, 5).':59.999';   // "to 11:30" includes the whole of minute 11:30
        }
        if ($timeFrom !== null && $timeTo !== null && $timeFrom > $timeTo) {
            $q->where(fn ($w) => $w->whereTime('started_at', '>=', $timeFrom)->orWhereTime('started_at', '<=', $timeTo));
        } else {
            if ($timeFrom !== null) {
                $q->whereTime('started_at', '>=', $timeFrom);
            }
            if ($timeTo !== null) {
                $q->whereTime('started_at', '<=', $timeTo);
            }
        }

        $company = $request->input('company_id');
        if ($company === 'none') {
            $q->whereNull('company_id');
        } elseif (is_numeric($company)) {
            $q->where('company_id', (int) $company);
        }

        if (is_numeric($request->input('actor_id'))) {
            $q->where('actor_id', (int) $request->input('actor_id'));
        }
        $this->in($q, 'actor_type', $request->input('actor_type'), ['user', 'external', 'system']);
        $this->in($q, 'direction', $request->input('direction'), ['in', 'out', 'internal']);
        $this->in($q, 'kind', $request->input('kind'), ['ui', 'api', 'webhook', 'mcp', 'http', 'mail', 'job']);

        if (is_string($request->input('integration')) && $request->input('integration') !== '') {
            $q->where('integration', $request->input('integration'));
        }

        match ($request->input('outcome')) {
            'ok' => $q->where('outcome', 'ok'),
            'errors' => $q->where('outcome', '<>', 'ok'),
            'client_error', 'server_error', 'failed' => $q->where('outcome', $request->input('outcome')),
            default => null,
        };

        $status = (string) $request->input('status', '');
        if (preg_match('/^([1-5])xx$/i', $status, $m)) {
            $q->whereBetween('status_code', [$m[1] * 100, $m[1] * 100 + 99]);
        } elseif (ctype_digit($status) && strlen($status) === 3) {
            $q->where('status_code', (int) $status);
        }

        if (is_string($request->input('method')) && $request->input('method') !== '') {
            $q->where('method', strtoupper($request->input('method')));
        }
        if ($request->boolean('slow')) {
            $q->where('duration_ms', '>=', max(1, (int) ($request->input('slow_ms') ?: config('transactionlog.slow_ms', 2000))));
        }
        if (is_string($request->input('ip')) && $request->input('ip') !== '') {
            $q->where('ip', trim($request->input('ip')));
        }
        if (is_string($request->input('trace')) && $request->input('trace') !== '') {
            $q->where('trace_id', trim($request->input('trace')));
        }
        if ($request->boolean('roots')) {
            $q->where('is_root', true);
        }

        $term = trim((string) $request->input('q', ''));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(function ($w) use ($like) {
                foreach (['path', 'host', 'route', 'summary', 'actor_label', 'error', 'integration'] as $col) {
                    $w->orWhere($col, 'like', $like);
                }
            });
        }

        return $q;
    }

    private function in(Builder $q, string $col, $value, array $allowed): void
    {
        if (is_string($value) && in_array($value, $allowed, true)) {
            $q->where($col, $value);
        }
    }

    /* ------------------------------------------------------------------ detail helpers */

    /** @return array{text: ?string, json: bool} */
    private function pretty(?string $text): array
    {
        if ($text === null || $text === '') {
            return ['text' => null, 'json' => false];
        }
        $data = json_decode($text, true);
        if (is_array($data)) {
            return ['text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'json' => true];
        }

        return ['text' => $text, 'json' => false];
    }

    /** A cURL command for an outgoing call. Secrets are already masked in the stored headers. */
    private function curl(TransactionLog $log): ?string
    {
        if ($log->direction !== 'out' || ! in_array($log->kind, ['http', 'webhook'], true) || ! $log->host) {
            return null;
        }
        $body = $log->body;
        $local = preg_match('/^(localhost|127\.|10\.|192\.168\.)/', $log->host);
        $url = ($local ? 'http://' : 'https://').$log->host.$log->path.($body?->request_query ? '?'.$body->request_query : '');

        $parts = ['curl -X '.$log->method.' '.escapeshellarg($url)];
        foreach ($body?->headersOf('request') ?? [] as $name => $value) {
            if (in_array(strtolower($name), ['host', 'content-length'], true)) {
                continue;
            }
            $parts[] = '-H '.escapeshellarg($name.': '.$value);
        }
        if ($body?->request_body) {
            $parts[] = '--data '.escapeshellarg($body->request_body);
        }

        return implode(" \\\n  ", $parts);
    }
}
