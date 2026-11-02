<?php

namespace App\Services\Mcp\Tools\Concerns;

use App\Exceptions\McpToolException;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Helpers for tools that reuse logic living in the web controllers.
 *
 * The web controllers read the acting tenant from auth()->user(), which is
 * empty on an MCP call, so callers run them inside actingAs(). Their
 * validation and sync helpers are private, so they are reached by reflection
 * rather than re-implemented — the MCP then stays in step with the UI.
 */
trait ActsAsAdmin
{
    protected function adminIdOf(User $admin): int
    {
        return (int) ($admin->admin_id ?? $admin->id);
    }

    protected function actingAs(User $admin, Closure $callback): mixed
    {
        $guard    = Auth::guard();
        $previous = $guard->user();
        $guard->setUser($admin);

        try {
            return $callback();
        } finally {
            $previous ? $guard->setUser($previous) : $guard->forgetUser();
        }
    }

    /** Call a private/protected method on any object. */
    protected function invoke(object $target, string $method, mixed ...$args): mixed
    {
        $ref = new \ReflectionMethod($target, $method);
        $ref->setAccessible(true);

        return $ref->invoke($target, ...$args);
    }

    protected function ownedPipeline(int $adminId, mixed $id, string $field = 'pipeline_id'): Pipeline
    {
        return Pipeline::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("{$field} {$id} was not found for this tenant.");
    }

    protected function ownedStage(int $adminId, mixed $id, string $field = 'stage_id'): PiplelineStages
    {
        return PiplelineStages::whereHas('pipeline', fn ($q) => $q->where('admin_id', $adminId))->find((int) $id)
            ?? throw new McpToolException("{$field} {$id} was not found for this tenant.");
    }

    protected function assertTenantUser(int $adminId, mixed $id, string $field = 'user_id'): void
    {
        $ok = User::where('id', (int) $id)
            ->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
            ->exists();

        if (!$ok) {
            throw new McpToolException("{$field} {$id} is not a user on this tenant. Use list_rule_options.");
        }
    }

    protected function assertTenantTag(int $adminId, mixed $id, string $field = 'label_id'): void
    {
        if (!Tag::where('admin_id', $adminId)->where('id', (int) $id)->exists()) {
            throw new McpToolException("{$field} {$id} is not a tag on this tenant. Use list_rule_options.");
        }
    }
}
