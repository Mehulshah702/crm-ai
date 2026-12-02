<?php

namespace App\BulkGate;

use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Where the change being made right now comes from, and which bulk batch it belongs to.
 *
 *   Origin::run('import', $batchId, fn () => $importer->import(...));
 *   Origin::current();   // ['origin' => 'import', 'bulk_batch_id' => '…']
 *
 * Outside any run() the origin is inferred: an MCP request is "mcp", any other api/*
 * request "api", any other web request "user", and the console / queue "system".
 * Queued jobs dispatched inside a run() carry the context with them (BulkGateServiceProvider).
 *
 * A change is "bulk" when it has a bulk_batch_id; the origin only describes it.
 */
class Origin
{
    public const USER = 'user';

    public const API = 'api';

    public const MCP = 'mcp';

    public const IMPORT = 'import';

    public const TELECALLER_SYNC = 'telecaller_sync';

    public const SHEET_SYNC = 'sheet_sync';

    public const BULK_ACTION = 'bulk_action';

    public const SYSTEM = 'system';

    /** WhatsApp Lite catch-up after a reconnect (messages re-delivered by WhatsApp). */
    public const WALITE_SYNC = 'walite_sync';

    public const ALL = [
        self::USER, self::API, self::MCP, self::IMPORT,
        self::TELECALLER_SYNC, self::SHEET_SYNC, self::BULK_ACTION, self::SYSTEM, self::WALITE_SYNC,
    ];

    /** Origins whose changes normally come in bulk. */
    public const BULK_ORIGINS = [self::IMPORT, self::TELECALLER_SYNC, self::SHEET_SYNC, self::BULK_ACTION, self::WALITE_SYNC];

    /** @var array<int, array{origin: string, bulk_batch_id: ?string}> */
    private static array $stack = [];

    /**
     * Run $fn with this origin (and batch). Nested runs stack; the previous context
     * comes back afterwards, even when $fn throws.
     */
    public static function run(string $origin, ?string $bulkBatchId, callable $fn)
    {
        self::push($origin, $bulkBatchId);
        // Code inside the run that registers DB::afterCommit(...) (an event listener, a job dispatched after commit)
        // runs after this method has returned, when the transaction commits. Bracket those callbacks with the same
        // context: one callback before them pushes it, one after them pops it (callbacks run in the order added).
        $inTransaction = self::transactionLevel() > 0;
        if ($inTransaction) {
            \Illuminate\Support\Facades\DB::afterCommit(fn () => self::push($origin, $bulkBatchId));
        }
        try {
            $result = $fn();
            // `fn () => SomeJob::dispatch()` returns a PendingDispatch, which only queues the job
            // when it is destroyed. Destroy it here, while the context is still set.
            if ($result instanceof PendingDispatch) {
                $result = null;
            }

            return $result;
        } finally {
            self::pop();
            if ($inTransaction) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => self::pop());
            }
        }
    }

    /** Same as run() with a fresh batch id; $fn receives the id. */
    public static function runBatch(string $origin, callable $fn)
    {
        $id = self::newBatchId();

        return self::run($origin, $id, fn () => $fn($id));
    }

    private static function transactionLevel(): int
    {
        try {
            return app()->bound('db') ? (int) \Illuminate\Support\Facades\DB::transactionLevel() : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function push(string $origin, ?string $bulkBatchId = null): void
    {
        if (! in_array($origin, self::ALL, true)) {
            throw new InvalidArgumentException("Unknown change origin [{$origin}].");
        }
        if ($bulkBatchId !== null && ($bulkBatchId === '' || strlen($bulkBatchId) > 36)) {
            throw new InvalidArgumentException('A bulk batch id is 1 to 36 characters.');
        }
        self::$stack[] = ['origin' => $origin, 'bulk_batch_id' => $bulkBatchId];
    }

    public static function pop(): void
    {
        array_pop(self::$stack);
    }

    /** @return array{origin: string, bulk_batch_id: ?string} */
    public static function current(): array
    {
        if (self::$stack) {
            return end(self::$stack);
        }

        return ['origin' => self::inferred(), 'bulk_batch_id' => null];
    }

    public static function origin(): string
    {
        return self::current()['origin'];
    }

    public static function bulkBatchId(): ?string
    {
        return self::current()['bulk_batch_id'];
    }

    public static function isBulk(): bool
    {
        return self::bulkBatchId() !== null;
    }

    /** Whether something set the context explicitly (rather than it being inferred). */
    public static function isExplicit(): bool
    {
        return self::$stack !== [];
    }

    public static function newBatchId(): string
    {
        return (string) Str::uuid();
    }

    /** Drop every context (tests, and between queue jobs). */
    public static function reset(): void
    {
        self::$stack = [];
    }

    private static function inferred(): string
    {
        $request = app()->bound('request') ? app('request') : null;
        // Console and queue workers get a request object too, but it never matches a route.
        if ($request && $request->route()) {
            if ($request->is('api/mcp/*')) {
                return self::MCP;
            }

            return $request->is('api/*') ? self::API : self::USER;
        }

        return self::SYSTEM;
    }
}
