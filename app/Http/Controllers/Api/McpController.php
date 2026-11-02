<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class McpController extends Controller
{
    public function handle(Request $request, McpServer $server, string $slug): JsonResponse
    {
        // The master token picks the admin per tool call (admin_email). A
        // connection's own token is instead pinned to its tenant_admin_email, if set.
        $isMaster = (bool) $request->attributes->get('mcp_master');
        $email    = config("mcp.connections.{$slug}.tenant_admin_email");
        $admin    = $email ? User::role('Admin')->where('email', $email)->first() : null;

        if (!$admin && !$isMaster) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id'      => $request->input('id'),
                'error'   => ['code' => -32000, 'message' => 'MCP tenant admin account is not configured for this connection.'],
            ], 500);
        }

        $message = (array) $request->json()->all();
        $result  = $server->dispatch($message, $admin, $isMaster);

        // A JSON-RPC notification carries no "id" and gets no body back.
        if ($result === null) {
            return response()->json(null, 202);
        }

        return response()->json($result);
    }
}
