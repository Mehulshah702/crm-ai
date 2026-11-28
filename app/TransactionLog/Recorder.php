<?php

namespace App\TransactionLog;

use App\BulkGate\Origin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Turns what happened into log rows. Every public method is safe to call from anywhere:
 * it catches its own failures, because a problem in the log must never become a problem
 * for the request, job or call being logged.
 */
final class Recorder
{
    /* ------------------------------------------------------------------ incoming */

    /** Should this request be logged at all? Decided before it runs, cheaply. */
    public static function wantsInbound(Request $request): bool
    {
        if (! config('transactionlog.enabled')) {
            return false;
        }
        $method = $request->getMethod();
        if ($method === 'OPTIONS') {
            return false;
        }
        $path = $request->path();
        if (Str::is((array) config('transactionlog.exclude_paths', []), $path)) {
            return false;
        }
        if (Classifier::isMachine($request)) {
            return true;
        }

        return in_array($method, ['GET', 'HEAD'], true)
            ? (bool) config('transactionlog.log_ui_gets')
            : (bool) config('transactionlog.log_ui_posts');
    }

    /** The request is over: write its row (called from the middleware's terminate, after the response went out). */
    public static function inbound(Request $request, $response, array $ctx): void
    {
        try {
            $integration = Classifier::inbound($request);
            $machine = Classifier::isMachine($request);
            $isMcp = $integration === 'mcp';
            $status = method_exists($response, 'getStatusCode') ? (int) $response->getStatusCode() : null;
            $duration = (int) round((microtime(true) - $ctx['t0']) * 1000);

            $json = null;
            if ($isMcp || $integration === 'telecaller') {
                $decoded = json_decode((string) $request->getContent(), true);
                $json = is_array($decoded) ? $decoded : null;
            }
            $mcp = $isMcp ? self::mcpFacts($json, $response) : null;

            [$actorType, $actorId, $actorLabel, $userCompany] = self::actor($request, $integration, $mcp);
            $company = $ctx['company'] ?? ($mcp['company'] ?? null) ?? $userCompany;

            $outcome = self::outcome($status);
            $error = null;
            if ($mcp && $mcp['error']) {
                // an MCP tool error comes back as HTTP 200 with the error inside: still a problem
                $outcome = $outcome === 'ok' ? 'failed' : $outcome;
                $error = $mcp['error'];
            } elseif ($status !== null && $status >= 400) {
                $error = self::errorText($response);
            }

            $contentType = (string) $request->headers->get('Content-Type');
            $multipart = str_contains(strtolower($contentType), 'multipart/');
            $cap = $isMcp ? (int) config('transactionlog.caps.mcp_request') : ($machine ? (int) config('transactionlog.caps.body') : (int) config('transactionlog.caps.ui_body'));
            $reqBody = $multipart ? self::multipartSummary($request) : Redactor::body($request->getContent(), $contentType, $cap);

            $resCap = $isMcp ? (int) config('transactionlog.caps.mcp_response') : ($machine ? (int) config('transactionlog.caps.body') : (int) config('transactionlog.caps.ui_body'));
            $resText = null;
            $resBytes = null;
            $resTruncated = false;
            if (method_exists($response, 'getContent')) {
                $content = $response->getContent();
                if (is_string($content)) {
                    $resBytes = strlen($content);
                    $resType = (string) $response->headers->get('Content-Type');
                    if (self::bodyWorthKeeping($resType, $machine)) {
                        $b = Redactor::body($content, $resType, $resCap);
                        $resText = $b['text'];
                        $resTruncated = $b['truncated'];
                    }
                } else {
                    $resBytes = (int) $response->headers->get('Content-Length', 0) ?: null;
                }
            }

            $route = $request->route();
            $routeParams = $route ? $route->parameters() : [];
            $reqBytes = $request->headers->has('Content-Length') ? (int) $request->headers->get('Content-Length') : strlen((string) $request->getContent());

            $affected = $ctx['affected'];
            if ($ctx['affected_more'] > 0) {
                $affected[] = ['model' => '…', 'id' => 0, 'action' => '+'.$ctx['affected_more'].' more records'];
            }

            Writer::add([
                'trace_id' => $ctx['id'],
                'is_root' => true,
                'company_id' => $company,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_label' => $actorLabel !== null ? mb_substr($actorLabel, 0, 160) : null,
                'direction' => 'in',
                'kind' => Classifier::kind($integration, 'in') === 'api' && ! $machine ? 'ui' : Classifier::kind($integration, 'in'),
                'integration' => $integration,
                'method' => $request->getMethod(),
                'host' => mb_substr((string) $request->getHost(), 0, 190),
                'path' => Redactor::path('/'.ltrim($request->path(), '/'), $routeParams),
                'route' => $route ? mb_substr((string) ($route->getName() ?: $route->uri()), 0, 160) : null,
                'status_code' => $status,
                'outcome' => $outcome,
                'duration_ms' => $duration,
                'request_bytes' => $reqBytes ?: null,
                'response_bytes' => $resBytes,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent() ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'origin' => self::origin()['origin'],
                'bulk_batch_id' => null,
                'attempt' => $integration === 'telecaller' && isset($json['attempt']) ? (int) $json['attempt'] : null,
                'signature_valid' => $ctx['signature'],
                'summary' => $ctx['summary'] ?? self::inboundSummary($integration, $request, $json, $mcp, $route),
                'error' => $error !== null ? mb_substr($error, 0, 500) : null,
                'ref_type' => $ctx['ref_type'],
                'ref_id' => $ctx['ref_id'],
                'started_at' => $ctx['started']->format('Y-m-d H:i:s.v'),
            ], [
                'request_query' => Redactor::query($request->query()),
                'request_headers' => self::headersJson($request->headers->all()),
                'request_body' => $reqBody['text'],
                'request_truncated' => $reqBody['truncated'],
                'response_headers' => self::headersJson($response->headers->all()),
                'response_body' => $resText,
                'response_truncated' => $resTruncated,
                'affected' => $affected ? json_encode($affected, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            ]);
        } catch (\Throwable $e) {
            self::swallow($e);
        }
    }

    /* ------------------------------------------------------------------ outgoing */

    /**
     * A call SetuCRM made to someone else (called by the HTTP client hook).
     *
     * @param  array<string, mixed>  $options  Guzzle options; "setu_log" can carry hints from the caller
     */
    public static function outbound(RequestInterface $request, array $options, ?ResponseInterface $response, ?\Throwable $error, float $t0, Carbon $startedAt): void
    {
        try {
            $hint = (array) ($options['setu_log'] ?? []);
            $uri = $request->getUri();
            $host = strtolower($uri->getHost());
            $integration = (string) ($hint['integration'] ?? Classifier::outbound($host, $uri->getPort()));
            $status = $response?->getStatusCode();
            $duration = (int) round((microtime(true) - $t0) * 1000);

            $outcome = $error ? 'failed' : self::outcome($status);
            $errorText = $error ? $error->getMessage() : null;

            $reqType = $request->getHeaderLine('Content-Type');
            $skipBodies = ! empty($options['stream']) || ! empty($options['sink']);
            $cap = (int) config('transactionlog.caps.body');

            $reqBody = ['text' => null, 'truncated' => false, 'bytes' => 0];
            $reqBytes = $request->getBody()->getSize();
            if (! $skipBodies && $reqBytes !== 0) {
                $reqBody = str_contains(strtolower($reqType), 'multipart/')
                    ? ['text' => '[multipart upload'.($reqBytes ? ", {$reqBytes} bytes" : '').']', 'truncated' => false, 'bytes' => (int) $reqBytes]
                    : Redactor::body(self::peek($request->getBody(), $cap + 1024), $reqType, $cap);
            }

            $resBody = ['text' => null, 'truncated' => false, 'bytes' => 0];
            $resBytes = null;
            if ($response) {
                $resBytes = $response->getBody()->getSize();
                if (! $skipBodies) {
                    $resBody = Redactor::body(self::peek($response->getBody(), $cap + 1024), $response->getHeaderLine('Content-Type'), $cap);
                }
            }

            [$actorType, $actorId, $actorLabel] = self::actorInfo();
            $company = isset($hint['company_id']) ? (int) $hint['company_id'] : (TraceContext::get('company') ?: self::companyOf(self::currentUser()));
            $traceId = TraceContext::id();
            $origin = self::origin();

            $query = Redactor::query($uri->getQuery());

            Writer::add([
                'trace_id' => $traceId ?? (string) Str::ulid(),
                'is_root' => $traceId === null,
                'company_id' => $company ?: null,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_label' => $actorLabel,
                'direction' => 'out',
                'kind' => Classifier::kind($integration, 'out'),
                'integration' => $integration,
                'method' => $request->getMethod(),
                'host' => mb_substr($host.($uri->getPort() ? ':'.$uri->getPort() : ''), 0, 190),
                'path' => Redactor::path($uri->getPath() ?: '/'),
                'route' => null,
                'status_code' => $status,
                'outcome' => $outcome,
                'duration_ms' => $duration,
                'request_bytes' => $reqBytes ?: null,
                'response_bytes' => $resBytes ?: null,
                'ip' => null,
                'user_agent' => null,
                'origin' => $origin['origin'],
                'bulk_batch_id' => $origin['bulk_batch_id'],
                'attempt' => isset($hint['attempt']) ? (int) $hint['attempt'] : null,
                'signature_valid' => null,
                'summary' => mb_substr((string) ($hint['summary'] ?? $request->getMethod().' '.$host.($uri->getPath() ?: '/')), 0, 255),
                'error' => $errorText !== null ? mb_substr($errorText, 0, 500) : ($status !== null && $status >= 400 ? self::errorFromBody($resBody['text']) : null),
                'ref_type' => $hint['ref_type'] ?? null,
                'ref_id' => isset($hint['ref_id']) ? (int) $hint['ref_id'] : null,
                'started_at' => $startedAt->format('Y-m-d H:i:s.v'),
            ], [
                'request_query' => $query,
                'request_headers' => self::headersJson($request->getHeaders()),
                'request_body' => $reqBody['text'],
                'request_truncated' => $reqBody['truncated'],
                'response_headers' => $response ? self::headersJson($response->getHeaders()) : null,
                'response_body' => $resBody['text'],
                'response_truncated' => $resBody['truncated'],
                'affected' => null,
            ]);
        } catch (\Throwable $e) {
            self::swallow($e);
        }
    }

    /* ------------------------------------------------------------------ mail */

    public static function mail($message, ?string $mailer = null): void
    {
        try {
            if (! config('transactionlog.log_mail') || ! method_exists($message, 'getSubject')) {
                return;
            }
            $addr = fn ($list) => array_values(array_map(fn ($a) => $a->getAddress(), (array) $list));
            $to = $addr($message->getTo());
            $info = [
                'from' => $addr($message->getFrom()), 'to' => $to, 'cc' => $addr($message->getCc()), 'bcc' => $addr($message->getBcc()),
                'subject' => $message->getSubject(),
                'attachments' => count($message->getAttachments()),
            ];
            [$actorType, $actorId, $actorLabel] = self::actorInfo();
            $traceId = TraceContext::id();
            $mailer ??= (string) config('mail.default');
            $origin = self::origin();

            Writer::add([
                'trace_id' => $traceId ?? (string) Str::ulid(),
                'is_root' => $traceId === null,
                'company_id' => TraceContext::get('company') ?: self::companyOf(self::currentUser()),
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_label' => $actorLabel,
                'direction' => 'out',
                'kind' => 'mail',
                'integration' => 'email',
                'method' => 'SMTP',
                'host' => mb_substr((string) (config("mail.mailers.{$mailer}.host") ?? $mailer), 0, 190),
                'path' => null,
                'route' => null,
                'status_code' => null,
                'outcome' => 'ok',
                'duration_ms' => null,
                'request_bytes' => null,
                'response_bytes' => null,
                'ip' => null,
                'user_agent' => null,
                'origin' => $origin['origin'],
                'bulk_batch_id' => $origin['bulk_batch_id'],
                'attempt' => null,
                'signature_valid' => null,
                'summary' => mb_substr('Email “'.$message->getSubject().'” to '.($to[0] ?? '?').(count($to) > 1 ? ' +'.(count($to) - 1) : ''), 0, 255),
                'error' => null,
                'ref_type' => null,
                'ref_id' => null,
                'started_at' => Carbon::now()->format('Y-m-d H:i:s.v'),
            ], [
                'request_query' => null, 'request_headers' => null,
                'request_body' => json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                'request_truncated' => false, 'response_headers' => null, 'response_body' => null, 'response_truncated' => false, 'affected' => null,
            ]);
        } catch (\Throwable $e) {
            self::swallow($e);
        }
    }

    /* ------------------------------------------------------------------ jobs */

    /** A queue job ended (or one attempt failed). */
    public static function job(string $name, string $queue, int $attempts, float $t0, Carbon $startedAt, bool $inherited, string $traceId, ?\Throwable $failure): void
    {
        try {
            $mode = (string) config('transactionlog.log_jobs', 'failed');
            if ($mode === 'off' || ($mode === 'failed' && ! $failure)) {
                return;
            }
            $short = class_basename(str_contains($name, '@') ? strstr($name, '@', true) : $name);
            $origin = self::origin();

            Writer::add([
                'trace_id' => $traceId,
                'is_root' => ! $inherited,
                'company_id' => TraceContext::get('company'),
                'actor_type' => 'system',
                'actor_id' => null,
                'actor_label' => 'Queue worker',
                'direction' => 'internal',
                'kind' => 'job',
                'integration' => 'queue',
                'method' => null,
                'host' => mb_substr($queue, 0, 190),
                'path' => mb_substr($name, 0, 500),
                'route' => null,
                'status_code' => null,
                'outcome' => $failure ? 'failed' : 'ok',
                'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                'request_bytes' => null,
                'response_bytes' => null,
                'ip' => null,
                'user_agent' => null,
                'origin' => $origin['origin'],
                'bulk_batch_id' => $origin['bulk_batch_id'],
                'attempt' => $attempts,
                'signature_valid' => null,
                'summary' => mb_substr("Job {$short} on {$queue} (attempt {$attempts})", 0, 255),
                'error' => $failure ? mb_substr($failure->getMessage(), 0, 500) : null,
                'ref_type' => null,
                'ref_id' => null,
                'started_at' => $startedAt->format('Y-m-d H:i:s.v'),
            ], null);
        } catch (\Throwable $e) {
            self::swallow($e);
        }
    }

    /* ------------------------------------------------------------------ helpers */

    public static function outcome(?int $status): string
    {
        return match (true) {
            $status === null => 'failed',
            $status >= 500 => 'server_error',
            $status >= 400 => 'client_error',
            default => 'ok',
        };
    }

    /** @return array{origin: ?string, bulk_batch_id: ?string} */
    private static function origin(): array
    {
        try {
            $o = Origin::current();

            return ['origin' => $o['origin'] ?? null, 'bulk_batch_id' => $o['bulk_batch_id'] ?? null];
        } catch (\Throwable) {
            return ['origin' => null, 'bulk_batch_id' => null];
        }
    }

    /**
     * Who is behind what is happening now: the signed-in person, or the person whose action queued the
     * job we are running in (the queue worker has nobody signed in, so that is carried with the job).
     *
     * @return array{0: string, 1: ?int, 2: ?string} type (user | system), user id, label
     */
    private static function actorInfo(): array
    {
        $user = self::currentUser();
        if ($user) {
            return ['user', (int) $user->id, mb_substr($user->name.' <'.$user->email.'>', 0, 160)];
        }
        $carried = TraceContext::get('actor');
        if (is_array($carried) && ! empty($carried['id'])) {
            return ['user', (int) $carried['id'], isset($carried['label']) ? mb_substr((string) $carried['label'], 0, 160) : null];
        }

        return ['system', null, 'SetuCRM (automatic)'];
    }

    /** What a queued job should know about who and which company it works for (stored in its payload). */
    public static function carry(): array
    {
        try {
            $user = self::currentUser();
            $carried = TraceContext::get('actor');
            $company = TraceContext::get('company') ?: self::companyOf($user);

            return array_filter([
                'company' => $company ?: null,
                'actor_id' => $user ? (int) $user->id : (is_array($carried) ? ($carried['id'] ?? null) : null),
                'actor_label' => $user ? mb_substr($user->name.' <'.$user->email.'>', 0, 160) : (is_array($carried) ? ($carried['label'] ?? null) : null),
            ], fn ($v) => $v !== null);
        } catch (\Throwable) {
            return [];
        }
    }

    private static function currentUser(): ?User
    {
        try {
            $guard = Auth::guard();
            if ($guard->hasUser()) {
                $u = $guard->user();

                return $u instanceof User ? $u : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private static function companyOf(?User $user): ?int
    {
        if (! $user || $user->is_super_admin) {
            return null;
        }

        return (int) ($user->admin_id ?: $user->id);
    }

    /** @return array{0: string, 1: ?int, 2: ?string, 3: ?int} actor type, id, label, company */
    private static function actor(Request $request, string $integration, ?array $mcp): array
    {
        $user = self::currentUser();
        if (! $user && $request->hasSession()) {
            try {
                $u = Auth::guard()->user();
                $user = $u instanceof User ? $u : null;
            } catch (\Throwable) {
            }
        }
        if ($user) {
            return ['user', (int) $user->id, $user->name.' <'.$user->email.'>', self::companyOf($user)];
        }
        if ($integration === 'mcp') {
            $slug = (string) $request->route('slug');
            $who = $request->attributes->get('mcp_master') ? 'MCP master token' : 'MCP connection '.$slug;

            return ['external', null, $who.($mcp['admin_email'] ?? null ? ' → '.$mcp['admin_email'] : ''), null];
        }

        return ['external', null, Classifier::label($integration), null];
    }

    /** @return array{tool: ?string, method: ?string, admin_email: ?string, company: ?int, error: ?string} */
    private static function mcpFacts(?array $msg, $response): array
    {
        $email = $msg['params']['arguments']['admin_email'] ?? null;
        $company = null;
        if (is_string($email) && $email !== '') {
            try {
                $company = DB::table('users')->where('email', $email)->value(DB::raw('COALESCE(admin_id, id)'));
            } catch (\Throwable) {
            }
        }

        $error = null;
        $res = method_exists($response, 'getContent') ? json_decode((string) $response->getContent(), true) : null;
        if (is_array($res)) {
            if (isset($res['error'])) {
                $error = is_array($res['error']) ? (string) ($res['error']['message'] ?? 'error') : (string) $res['error'];
            } elseif (! empty($res['result']['isError'])) {
                $error = (string) ($res['result']['content'][0]['text'] ?? 'tool error');
            }
        }

        return [
            'tool' => is_string($msg['params']['name'] ?? null) ? $msg['params']['name'] : null,
            'method' => is_string($msg['method'] ?? null) ? $msg['method'] : null,
            'admin_email' => is_string($email) ? $email : null,
            'company' => $company ? (int) $company : null,
            'error' => $error,
        ];
    }

    private static function inboundSummary(string $integration, Request $request, ?array $json, ?array $mcp, $route): string
    {
        if ($mcp) {
            return 'MCP '.($mcp['method'] ?? '?').($mcp['tool'] ? ' · '.$mcp['tool'] : '');
        }
        if (is_array($json) && isset($json['event']) && is_string($json['event'])) {
            return Classifier::label($integration).': '.$json['event'];
        }
        $name = $route ? ($route->getName() ?: '/'.ltrim($route->uri(), '/')) : '/'.ltrim($request->path(), '/');

        return Classifier::label($integration).': '.$request->getMethod().' '.$name;
    }

    private static function errorText($response): ?string
    {
        if (! method_exists($response, 'getContent')) {
            return null;
        }
        $content = $response->getContent();

        return is_string($content) ? self::errorFromBody($content) : null;
    }

    private static function errorFromBody(?string $body): ?string
    {
        if ($body === null || $body === '') {
            return null;
        }
        $d = json_decode($body, true);
        if (is_array($d)) {
            $msg = $d['message'] ?? $d['error']['message'] ?? $d['error_description'] ?? (is_string($d['error'] ?? null) ? $d['error'] : null);
            if (is_string($msg) && $msg !== '') {
                return mb_substr($msg, 0, 300);
            }
        }

        return null;
    }

    private static function bodyWorthKeeping(string $contentType, bool $machine): bool
    {
        $ct = strtolower($contentType);
        if (str_contains($ct, 'json') || str_contains($ct, 'xml') || str_contains($ct, 'text/plain')) {
            return true;
        }

        return $machine && $ct === '';
    }

    /** @return array{text: ?string, truncated: bool, bytes: int} */
    private static function multipartSummary(Request $request): array
    {
        $files = [];
        foreach ($request->allFiles() as $name => $file) {
            foreach ((array) $file as $f) {
                if ($f instanceof UploadedFile) {
                    $files[] = ['field' => (string) $name, 'name' => $f->getClientOriginalName(), 'size' => $f->getSize(), 'type' => $f->getClientMimeType()];
                }
            }
        }
        $text = json_encode(['fields' => Redactor::maskValue($request->except(array_keys($request->allFiles()))), 'files' => $files],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $cap = (int) config('transactionlog.caps.ui_body');

        return ['text' => mb_strcut((string) $text, 0, $cap, 'UTF-8'), 'truncated' => strlen((string) $text) > $cap, 'bytes' => (int) $request->headers->get('Content-Length')];
    }

    /** First bytes of a PSR stream, leaving it where it was so the caller can still read it. */
    private static function peek(StreamInterface $stream, int $limit): string
    {
        if (! $stream->isSeekable()) {
            return '';
        }
        $pos = $stream->tell();
        try {
            $stream->rewind();

            return $stream->read($limit);
        } finally {
            $stream->seek($pos);
        }
    }

    /** @param array<string, mixed> $headers */
    private static function headersJson(array $headers): ?string
    {
        if ($headers === []) {
            return null;
        }
        $json = json_encode(Redactor::headers($headers), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json === false ? null : mb_strcut($json, 0, (int) config('transactionlog.caps.headers'), 'UTF-8');
    }

    private static function swallow(\Throwable $e): void
    {
        try {
            Log::warning('[TransactionLog] could not record: '.$e->getMessage());
        } catch (\Throwable) {
        }
    }
}
