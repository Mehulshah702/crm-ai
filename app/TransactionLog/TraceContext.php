<?php

namespace App\TransactionLog;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The transaction being worked on right now: a request, a queued job or a command.
 * Everything it does (calls out, records touched) is tied to its trace id. The id is
 * handed to jobs it queues (see TransactionLogServiceProvider), so a job that runs
 * seconds later still belongs to the same trace.
 */
final class TraceContext
{
    /** @var array<int, array<string, mixed>> */
    private static array $stack = [];

    /** Start a transaction. Pass the id of the trace it continues, or nothing for a new one. */
    public static function begin(?string $inherited = null): string
    {
        $id = $inherited ?: (string) Str::ulid();
        self::$stack[] = [
            'id' => $id,
            'inherited' => $inherited !== null && $inherited !== '',
            'company' => null,
            'signature' => null,
            'summary' => null,
            'ref_type' => null,
            'ref_id' => null,
            'affected' => [],
            'affected_more' => 0,
            't0' => microtime(true),
            'started' => Carbon::now(),
        ];

        return $id;
    }

    /** Finish the current transaction and return what was collected, or null when none is open. */
    public static function end(): ?array
    {
        return array_pop(self::$stack);
    }

    public static function id(): ?string
    {
        $top = self::$stack[array_key_last(self::$stack)] ?? null;

        return $top['id'] ?? null;
    }

    public static function active(): bool
    {
        return self::$stack !== [];
    }

    /** Read a value of the current transaction. */
    public static function get(string $key, $default = null)
    {
        $top = self::$stack[array_key_last(self::$stack)] ?? null;

        return $top[$key] ?? $default;
    }

    /** Set a value on the current transaction (ignored when none is open). */
    public static function set(string $key, $value): void
    {
        if (self::$stack === []) {
            return;
        }
        self::$stack[array_key_last(self::$stack)][$key] = $value;
    }

    public static function addAffected(array $entry, int $max): void
    {
        if (self::$stack === []) {
            return;
        }
        $k = array_key_last(self::$stack);
        if (count(self::$stack[$k]['affected']) >= $max) {
            self::$stack[$k]['affected_more']++;

            return;
        }
        self::$stack[$k]['affected'][] = $entry;
    }

    /** Forget everything (a new request in a process that served others, tests). */
    public static function reset(): void
    {
        self::$stack = [];
    }
}
