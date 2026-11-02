<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Source;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListSourceController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('contact.source.view')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $sources = Source::with('creator')->where('admin_id', $adminId)->latest()->get();
        return view('admin.sources.list', compact('sources'));
    }

    public function create()
    {
        if (!auth()->user()->can('contact.source.create')) {
            abort(403);
        }
        return view('admin.sources.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('contact.source.create')) {
            abort(403);
        }
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('sources', 'name')->where('admin_id', $adminId)],
        ]);

        Source::create([
            'name' => $request->name,
            'created_by' => $currentUser->id,
            'admin_id' => $adminId,
        ]);

        return redirect()->route('admin.sources.index')->with('success', 'Source created successfully.');
    }

    public function edit(Source $source)
    {
        if (!auth()->user()->can('contact.source.edit')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($source->admin_id !== $adminId) {
            abort(403);
        }
        return view('admin.sources.edit', compact('source'));
    }

    public function update(Request $request, Source $source)
    {
        if (!auth()->user()->can('contact.source.edit')) {
            abort(403);
        }
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;
        if ($source->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('sources', 'name')->where('admin_id', $adminId)->ignore($source->id)],
        ]);

        $source->update(['name' => $request->name]);

        return redirect()->route('admin.sources.index')->with('success', 'Source updated successfully.');
    }

    public function destroy(Source $source)
    {
        if (!auth()->user()->can('contact.source.delete')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($source->admin_id !== $adminId) {
            abort(403);
        }
        $source->delete();
        return redirect()->route('admin.sources.index')->with('success', 'Source deleted successfully.');
    }

    public function storeAjax(Request $request)
    {
        if (!auth()->user()->can('contact.source.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('sources', 'name')->where('admin_id', $adminId)],
        ]);

        $source = Source::create([
            'name' => $request->name,
            'created_by' => $currentUser->id,
            'admin_id' => $adminId,
        ]);

        return response()->json(['success' => true, 'source' => $source]);
    }
}
