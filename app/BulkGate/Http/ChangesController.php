<?php

namespace App\BulkGate\Http;

use App\BulkGate\Changes\ChangeFeed;
use App\BulkGate\Changes\ChangeFeedException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v2/changes?since=&limit=&types=lead.created,lead.updated  (REST twin of the
 * sync_changes MCP tool). Same bearer tokens as the MCP server (middleware mcp.auth):
 * the master token names the account with ?admin_email=, a connection's own token is
 * pinned to its tenant_admin_email.
 */
class ChangesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $admin = self::admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $types = $request->query('types', []);
        $types = is_array($types) ? $types : explode(',', (string) $types);
        $limit = $request->query('limit');

        try {
            return response()->json(ChangeFeed::read(
                (int) ($admin->admin_id ?? $admin->id),
                $request->query('since'),
                $limit === null || $limit === '' ? null : (int) $limit,
                $types,
            ));
        } catch (ChangeFeedException $e) {
            return self::error($e->reason, $e->getMessage(), $e->status());
        }
    }

    /** The company admin this call acts as, or an error response. */
    public static function admin(Request $request): User|JsonResponse
    {
        $slug = (string) ($request->route('slug') ?? 'main');
        $companyAdmins = fn () => User::role('Admin')->whereNull('admin_id');

        if ($request->attributes->get('mcp_master')) {
            $email = (string) $request->query('admin_email', $request->header('X-Setu-Admin-Email', ''));
            if ($email === '') {
                return self::error('admin_email_required', 'Pass ?admin_email= (or the X-Setu-Admin-Email header) to choose the account.', 422);
            }

            return $companyAdmins()->where('email', $email)->first()
                ?? self::error('unknown_admin', 'No admin account with that email.', 404);
        }

        $email = config("mcp.connections.{$slug}.tenant_admin_email");

        return ($email ? $companyAdmins()->where('email', $email)->first() : null)
            ?? self::error('not_configured', 'This token is not pinned to an account.', 403);
    }

    public static function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
