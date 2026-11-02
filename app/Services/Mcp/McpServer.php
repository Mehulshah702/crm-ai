<?php

namespace App\Services\Mcp;

use App\Exceptions\McpToolException;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The JSON-RPC/MCP protocol layer: handshake + tools/list + tools/call.
 * Transport-agnostic — the controller owns turning this into an HTTP
 * response (a single JSON body per call; no SSE/session-id support, which
 * the Streamable HTTP spec allows for a stateless server like this one).
 */
class McpServer
{
    private const PROTOCOL_VERSION = '2025-06-18';

    public function __construct(private McpToolRegistry $registry)
    {
    }

    /**
     * Handle one JSON-RPC message. Returns the JSON-RPC response array, or
     * null when the message was a notification (no reply expected/allowed).
     */
    public function dispatch(array $message, ?User $admin, bool $isMaster = false): ?array
    {
        $hasId          = array_key_exists('id', $message);
        $id             = $message['id'] ?? null;
        $method         = $message['method'] ?? null;
        $params         = is_array($message['params'] ?? null) ? $message['params'] : [];

        try {
            $result = match ($method) {
                'initialize'                 => $this->initialize(),
                'notifications/initialized'  => null,
                'ping'                       => (object) [],
                'tools/list'                 => ['tools' => $this->registry->definitions($isMaster)],
                'tools/call'                 => $this->callTool($params, $admin, $isMaster),
                default                      => throw new McpProtocolException(-32601, "Method not found: {$method}"),
            };
        } catch (McpProtocolException $e) {
            return $hasId ? $this->errorResponse($id, (int) $e->getCode(), $e->getMessage()) : null;
        }

        if (!$hasId) {
            return null; // notification — no reply
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function initialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities'    => ['tools' => (object) ['listChanged' => false]],
            'serverInfo'      => ['name' => 'setucrm-mcp', 'version' => '1.0.0'],
            'instructions'    => 'Each tool call operates on exactly one SetuCRM admin account. Call list_admins to see the accounts available, and every other tool call must pass admin_email to choose which one. '
                . 'The tools mirror the admin sidebar (dashboard, contacts, data source, pipelines and leads, follow-ups and reminders, rules and automation, templates, bulk actions, users and settings). '
                . 'Look ids up with the list_/get_/find_ tools before writing; update_ tools change only the fields you send; deleting many records, or re-sending messages, needs confirm:true.',
        ];
    }

    private function callTool(array $params, ?User $admin, bool $isMaster): array
    {
        $name = $params['name'] ?? null;
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if (!$name) {
            throw new McpProtocolException(-32602, 'Missing tool name.');
        }

        try {
            $data = $this->registry->call($name, $args, $admin, $isMaster);

            return [
                'content'           => [['type' => 'text', 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)]],
                'structuredContent' => $data,
                'isError'           => false,
            ];
        } catch (McpToolException $e) {
            return $this->toolError($e->getMessage());
        } catch (ValidationException $e) {
            return $this->toolError(collect($e->errors())->flatten()->implode(' '));
        } catch (HttpException $e) {
            $message = $e->getStatusCode() === 403
                ? 'The tenant admin account does not have permission to do this.'
                : ($e->getMessage() ?: 'Request failed with HTTP ' . $e->getStatusCode());

            return $this->toolError($message);
        }
    }

    private function toolError(string $message): array
    {
        return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true];
    }

    private function errorResponse(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
