<?php

namespace App\Services\Mcp;

use RuntimeException;

/**
 * A JSON-RPC protocol-level error (bad method, malformed params) — carried
 * back as a real JSON-RPC "error" object, unlike McpToolException which
 * reports a tool's own failure inside a normal (isError) result.
 */
class McpProtocolException extends RuntimeException
{
    public function __construct(int $rpcCode, string $message)
    {
        parent::__construct($message, $rpcCode);
    }
}
