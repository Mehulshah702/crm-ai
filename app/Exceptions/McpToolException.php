<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A tool-level failure meant to be handed back to the calling MCP client as
 * the tool's own error text (isError: true), not a JSON-RPC protocol error.
 */
class McpToolException extends RuntimeException
{
}
