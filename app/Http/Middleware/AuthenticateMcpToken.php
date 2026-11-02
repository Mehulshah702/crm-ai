<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Gate for the MCP endpoint. The {slug} route segment picks which tenant
 * connection to check against; the request's bearer token must match either
 * that connection's own token, or the configured master token (which — by
 * design — unlocks every connection, not just this one).
 */
class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next)
    {
        $slug       = (string) $request->route('slug');
        $connection = config("mcp.connections.{$slug}");
        $provided   = (string) $request->bearerToken();

        $master   = (string) config('mcp.master_token');
        $isMaster = $master !== '' && $provided !== '' && hash_equals($master, $provided);

        if (!$connection || $provided === '' || !($isMaster || $this->tokenAuthorizes($provided, $connection))) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id'      => $request->input('id'),
                'error'   => ['code' => -32001, 'message' => 'Unauthorized'],
            ], 401);
        }

        // Only the master token may target a different admin per tool call.
        $request->attributes->set('mcp_master', $isMaster);

        return $next($request);
    }

    private function tokenAuthorizes(string $provided, array $connection): bool
    {
        $master = (string) config('mcp.master_token');
        if ($master !== '' && hash_equals($master, $provided)) {
            return true;
        }

        $ownToken = (string) ($connection['token'] ?? '');

        return $ownToken !== '' && hash_equals($ownToken, $provided);
    }
}
