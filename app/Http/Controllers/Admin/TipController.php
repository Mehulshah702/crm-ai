<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TipController extends Controller
{
    /**
     * Ensure the given stage's pipeline belongs to the authenticated user's
     * tenant AND is visible to them. Mirrors PipelineController's guard.
     */
    private function ensureStageAccessible(PiplelineStages $stage)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $pipeline = Pipeline::find($stage->pipeline_id);
        if (!$pipeline) {
            return response()->json(['success' => false, 'message' => 'Pipeline not found'], 404);
        }

        $adminId = $user->admin_id ?? $user->id;
        if ((int) $pipeline->admin_id !== (int) $adminId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $visible = Pipeline::visibleTo($user)
            ->whereKey($pipeline->id)
            ->exists();

        if (!$visible) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        return null;
    }

    public function index(Request $request, PiplelineStages $stage)
    {
        if (!auth()->user()->can('tip.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensureStageAccessible($stage)) {
            return $denied;
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();

        $stageIds = [$stage->id];
        if ($stage->master_stage_id) {
            $stageIds[] = $stage->master_stage_id;
        }

        $tips = Tip::whereIn('stage_id', $stageIds)
            ->where('admin_id', $adminId)
            ->with('creator:id,name')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'tips'    => $tips,
            'can'     => [
                'create' => (bool) auth()->user()->can('tip.create'),
                'edit'   => (bool) auth()->user()->can('tip.edit'),
                'delete' => (bool) auth()->user()->can('tip.delete'),
            ],
        ]);
    }

    public function store(Request $request, PiplelineStages $stage)
    {
        if (!auth()->user()->can('tip.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensureStageAccessible($stage)) {
            return $denied;
        }

        $data = $request->validate([
            'title'   => 'required|string|max:255',
            'content' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $adminId = auth()->user()->admin_id ?? auth()->id();

            $tip = Tip::create([
                'stage_id'   => $stage->id,
                'admin_id'   => $adminId,
                'created_by' => auth()->id(),
                'title'      => $data['title'],
                'content'    => $data['content'] ?? null,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Tip created successfully',
                'tip'     => $tip->load('creator:id,name'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create tip: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, Tip $tip)
    {
        if (!auth()->user()->can('tip.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ((int) $tip->admin_id !== (int) $adminId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $stage = PiplelineStages::find($tip->stage_id);
        if (!$stage || ($denied = $this->ensureStageAccessible($stage))) {
            return $denied ?? response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'title'   => 'required|string|max:255',
            'content' => 'nullable|string',
        ]);

        $tip->update([
            'title'   => $data['title'],
            'content' => $data['content'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tip updated successfully',
            'tip'     => $tip->load('creator:id,name'),
        ]);
    }

    public function destroy(Tip $tip)
    {
        if (!auth()->user()->can('tip.delete')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ((int) $tip->admin_id !== (int) $adminId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $stage = PiplelineStages::find($tip->stage_id);
        if (!$stage || ($denied = $this->ensureStageAccessible($stage))) {
            return $denied ?? response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $tip->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tip deleted successfully',
        ]);
    }
}
