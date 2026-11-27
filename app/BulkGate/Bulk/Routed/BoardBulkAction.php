<?php

namespace App\BulkGate\Bulk\Routed;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Handlers\JobHandler;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Requests\Admin\BulkActionLeadRequest;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The board's bulk action (move stage / pipeline, won, lost, reassign, delete) on more than
 * bulkgate.bulk_lane.board_threshold leads, in the bulk lane (company setting
 * bulk_lane.bulk_moves). The screen gets "queued" at once; the lane then runs the very same
 * LeadController::bulkAction for 50 leads at a time, as the person who asked, so permissions,
 * stage automations and history are exactly those of a normal bulk action.
 * Smaller selections, and the MCP tools, are not affected.
 */
class BoardBulkAction implements JobHandler
{
    public const TYPE = 'board_bulk_action';

    private static bool $running = false;

    /** The response for the screen when the action goes to the lane, else null (run it now). */
    public static function maybeQueue(Request $request, User $user, int $companyId): ?array
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('lead_ids', []))));
        if (self::$running || ! $request->is('leads/bulk-action') || ! Flags::bulkLane($companyId, 'bulk_moves')
            || count($ids) <= (int) config('bulkgate.bulk_lane.board_threshold', 200)) {
            return null;
        }
        $job = BulkLane::submit($companyId, self::TYPE, $ids,
            ['user_id' => $user->id] + $request->only(['action', 'stage_id', 'pipeline_id', 'assigned_to']),
            ['internal' => true, 'origin' => Origin::BULK_ACTION, 'bulk_batch_id' => Origin::bulkBatchId() ?? Origin::newBatchId(),
                'source' => 'ui', 'created_by' => $user->id]);

        return ['success' => true, 'queued' => true, 'job_id' => $job->uuid,
            'message' => count($ids).' leads are being updated in the background. The board shows each lead as it moves.'];
    }

    public function validate(array $params, array $items, int $companyId): void {}

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        $p = (array) $job->params;
        $user = User::find((int) ($p['user_id'] ?? 0)) ?? $admin;
        $previous = Auth::user();
        Auth::setUser($user);
        self::$running = true;
        try {
            $request = BulkActionLeadRequest::create('/internal/bulk-lane/leads', 'POST',
                array_filter(array_intersect_key($p, array_flip(['action', 'stage_id', 'pipeline_id', 'assigned_to'])), fn ($v) => $v !== null)
                + ['lead_ids' => $items->pluck('payload')->map(fn ($id) => (int) $id)->all()]);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
            $response = app(LeadController::class)->bulkAction($request);
            $data = method_exists($response, 'getData') ? (array) $response->getData(true) : [];
            $ok = ($data['success'] ?? false) === true;
            foreach ($items as $item) {
                $record($item->seq, $ok, null, $ok ? null : (string) ($data['message'] ?? 'The bulk action failed.'));
            }
        } finally {
            self::$running = false;
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }
}
