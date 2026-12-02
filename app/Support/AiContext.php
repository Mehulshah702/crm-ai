<?php

namespace App\Support;

use Closure;

/**
 * Knows whether the code running now was started by the AI (an MCP tool call,
 * from an AI connector or the in-app AI, both go through McpToolRegistry::call).
 *
 * While config('features.followups_ai_only') is on, follow-ups are changed
 * automatically only by the AI: the automatic paths (the nightly re-booking,
 * a person closing a lead, the Telecaller app) check followupChangesAllowed()
 * and leave them alone. The lead panel's follow-up buttons, the stage-change
 * cancel and a connected call closing today's call follow-up are not affected.
 */
class AiContext
{
    private static int $depth = 0;

    public static function run(Closure $callback): mixed
    {
        self::$depth++;
        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function active(): bool
    {
        return self::$depth > 0;
    }

    /** May the running code change follow-ups? Always for the AI; for anything else only when AI-only mode is off. */
    public static function followupChangesAllowed(): bool
    {
        return self::active() || ! config('features.followups_ai_only');
    }
}
