<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Call follow-ups pages (manual, auto, default follow-ups, report types)
 * are hidden for now: answer 404 unless config('features.call_followup_pages').
 */
class CallFollowupPagesEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('features.call_followup_pages'), 404);

        return $next($request);
    }
}
