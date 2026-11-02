<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallOutcomeType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CallOutcomeTypeController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('lead.call_outcome.view')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        $outcomeTypes = CallOutcomeType::where('admin_id', $adminId)->latest()->get();
        return view('admin.call_outcome_type.index', compact('outcomeTypes'));
    }

    public function create()
    {
        if (!auth()->user()->can('lead.call_outcome.create')) {
            abort(403);
        }
        return view('admin.call_outcome_type.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('lead.call_outcome.create')) {
            abort(403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('call_outcome_types', 'name')->where('admin_id', $adminId)],
        ]);

        CallOutcomeType::create([
            'name' => $request->name,
            'admin_id' => $adminId,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.call-outcome-types.index')->with('success', 'Call outcome type created successfully.');
    }

    public function edit(CallOutcomeType $callOutcomeType)
    {
        if (!auth()->user()->can('lead.call_outcome.edit')) {
            abort(403);
        }
        if ($callOutcomeType->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        return view('admin.call_outcome_type.edit', compact('callOutcomeType'));
    }

    public function update(Request $request, CallOutcomeType $callOutcomeType)
    {
        if (!auth()->user()->can('lead.call_outcome.edit')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($callOutcomeType->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('call_outcome_types', 'name')->ignore($callOutcomeType->id)->where('admin_id', $adminId)],
        ]);

        $callOutcomeType->update(['name' => $request->name]);

        return redirect()->route('admin.call-outcome-types.index')->with('success', 'Call outcome type updated successfully.');
    }

    public function destroy(CallOutcomeType $callOutcomeType)
    {
        if (!auth()->user()->can('lead.call_outcome.delete')) {
            abort(403);
        }
        if ($callOutcomeType->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        $callOutcomeType->delete();
        return redirect()->route('admin.call-outcome-types.index')->with('success', 'Call outcome type deleted successfully.');
    }
}
