<?php

namespace App\Services\Mcp;

use App\Models\User;
use Closure;

/**
 * A self-contained group of MCP tools. Each tool's description and input
 * schema sit next to the code that runs it, so a whole area of the CRM can be
 * exposed by writing one module and listing it in McpToolRegistry::MODULES.
 */
interface ToolModule
{
    /**
     * Tool name => definition. The handler receives the resolved tenant admin
     * and the call's arguments (admin_email already stripped) and returns the
     * result array; it signals a bad call by throwing McpToolException or a
     * ValidationException, exactly like the registry's built-in tools.
     *
     * @return array<string, array{description: string, schema: array, handler: Closure(User, array): array}>
     */
    public function tools(): array;
}
