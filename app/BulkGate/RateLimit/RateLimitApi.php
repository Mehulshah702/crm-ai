<?php

namespace App\BulkGate\RateLimit;

use App\BulkGate\Flags;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "bulkgate.ratelimit" for the MCP endpoint and /api/v2 (bulk gate, part 6).
 *
 * Mode (RATE_LIMIT_MODE): off = does nothing (as before); observe = adds the X-RateLimit-*
 * headers and counts calls that would have been refused, never refuses; enforce = also
 * answers 429 with Retry-After (MCP: a JSON-RPC error "Rate limit exceeded: retry after N s").
 *
 * Buckets are per company: "live" (default 600 calls a minute, company setting
 * rate_limit.live_per_min) and "bulk" for the bulk lane tools (default 60 a minute).
 * On top, one whole-server bucket (RATE_LIMIT_SERVER_PER_MIN, default 2000): when the server is busy, bulk calls
 * are refused first (once less than server_live_reserve of it is left), live calls only when it is empty.
 * The company is the account a call acts as: admin_email of an MCP tool call or of a REST
 * call with the master token, or the account a connection token is pinned to.
 * MCP handshakes (initialize, ping, tools/list, notifications) cost nothing.
 */
class RateLimitApi
{
    private const FREE_METHODS = ['initialize', 'ping', 'tools/list', 'notifications/initialized', 'resources/list', 'prompts/list'];

    private const BULK_TOOLS = ['bulk_submit', 'bulk_status', 'bulk_result', 'bulk_cancel'];

    public function __construct(private TokenBucket $buckets) {}

    public function handle(Request $request, Closure $next): Response
    {
        $mode = Flags::rateLimitMode();
        if ($mode === 'off') {
            return $next($request);
        }

        [$companyId, $bucket, $free] = $this->classify($request);
        if (! $companyId) {
            return $next($request);                     // no account named (e.g. list_admins): nothing to count against
        }
        $limit = $bucket === 'bulk'
            ? (int) config('bulkgate.rate_limit.bulk_per_min', 30)
            : Flags::companyInt($companyId, 'rate_limit.live_per_min', (int) config('bulkgate.rate_limit.live_per_min', 120));

        try {
            // Whole server first: a busy server turns bulk away before live.
            if (! $free && ($busy = $this->serverBusy($bucket))) {
                $this->countHit($companyId, 'server', $mode === 'enforce');
                if ($mode === 'enforce') {
                    return $this->withHeaders($this->refusal($request, $busy['retry_after']), $busy);
                }
            }
            $state = $free ? $this->buckets->peek("{$bucket}:{$companyId}", $limit) : $this->buckets->take("{$bucket}:{$companyId}", $limit);
            if (! $free && $state['allowed'] && ($server = (int) config('bulkgate.rate_limit.server_per_min', 2000)) > 0) {
                $this->buckets->take('server', $server);
            }
        } catch (\Throwable $e) {
            report($e);

            return $next($request);                     // a limiter problem never blocks the API
        }

        if (! $state['allowed']) {
            $this->countHit($companyId, $bucket, $mode === 'enforce');
            if ($mode === 'enforce') {
                return $this->withHeaders($this->refusal($request, $state['retry_after']), $state);
            }
        }

        return $this->withHeaders($next($request), $state);
    }

    /**
     * The whole-server bucket's state when this call must wait, else null. Bulk calls stop once only the live reserve
     * (server_live_reserve, 25 %) is left; live calls only when nothing is left.
     */
    private function serverBusy(string $bucket): ?array
    {
        $server = (int) config('bulkgate.rate_limit.server_per_min', 2000);
        if ($server <= 0) {
            return null;
        }
        $state = $this->buckets->peek('server', $server);
        $floor = $bucket === 'bulk' ? (int) ceil($server * (float) config('bulkgate.rate_limit.server_live_reserve', 0.25)) : 0;
        if ($state['remaining'] > $floor) {
            return null;
        }

        return ['allowed' => false, 'retry_after' => max(1, (int) $state['retry_after'] ?: 1)] + $state;
    }

    /** @return array{0: ?int, 1: string, 2: bool} company id, bucket, free call */
    private function classify(Request $request): array
    {
        $isMcp = $request->is('api/mcp/*');
        $tool = null;
        $email = null;
        $free = false;

        if ($isMcp) {
            $method = (string) $request->json('method', '');
            $free = $method === '' || in_array($method, self::FREE_METHODS, true);
            $tool = $method === 'tools/call' ? (string) $request->json('params.name', '') : null;
            $email = $request->json('params.arguments.admin_email');
        } else {
            $email = $request->query('admin_email', $request->header('X-Setu-Admin-Email'));
        }

        $slug = (string) ($request->route('slug') ?? 'main');
        if (! $request->attributes->get('mcp_master')) {
            $email = config("mcp.connections.{$slug}.tenant_admin_email");   // a connection token acts as its own account
        }
        $companyId = $email ? $this->companyOf((string) $email) : null;
        $bulk = in_array($tool, self::BULK_TOOLS, true) || $request->is('api/v2/bulk', 'api/v2/bulk/*');

        return [$companyId, $bulk ? 'bulk' : 'live', $free];
    }

    private function companyOf(string $email): ?int
    {
        $id = Cache::remember('bulkgate:ratelimit:company:'.sha1(mb_strtolower($email)), 300,
            fn () => (int) (User::query()->where('email', $email)->value(DB::raw('COALESCE(admin_id, id)')) ?? 0));

        return $id > 0 ? $id : null;
    }

    private function refusal(Request $request, int $retryAfter): Response
    {
        $message = "Rate limit exceeded: retry after {$retryAfter} s.";
        $body = $request->is('api/mcp/*')
            ? ['jsonrpc' => '2.0', 'id' => $request->json('id'), 'error' => ['code' => -32029, 'message' => $message, 'data' => ['retry_after' => $retryAfter]]]
            : ['error' => ['code' => 'rate_limited', 'message' => $message, 'retry_after' => $retryAfter]];

        return response()->json($body, 429, ['Retry-After' => (string) $retryAfter]);
    }

    private function withHeaders(Response $response, array $state): Response
    {
        $response->headers->set('X-RateLimit-Limit', (string) $state['limit']);
        $response->headers->set('X-RateLimit-Remaining', (string) $state['remaining']);
        $response->headers->set('X-RateLimit-Reset', (string) (now()->timestamp + $state['reset']));

        return $response;
    }

    private function countHit(int $companyId, string $bucket, bool $refused): void
    {
        try {
            $col = $refused ? 'refused' : 'observed';
            DB::table('rate_limit_hits')->upsert(
                [['company_id' => $companyId, 'day' => now()->toDateString(), 'bucket' => $bucket, $col => 1, 'created_at' => now(), 'updated_at' => now()]],
                ['company_id', 'day', 'bucket'],
                [$col => DB::raw("{$col} + 1"), 'updated_at' => now()]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
