<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    private function ensureAdmin(): void
    {
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        if ($user->id !== $adminId) {
            abort(403);
        }
    }

    public function index()
    {
        $this->ensureAdmin();
        $adminId = auth()->id();
        $tags = Tag::where('admin_id', $adminId)->latest()->get();
        return view('admin.tags.index', compact('tags'));
    }

    public function store(Request $request)
    {
        $this->ensureAdmin();
        $adminId = auth()->id();

        $request->validate([
            'name'  => ['required', 'string', 'max:100', Rule::unique('tags', 'name')->where('admin_id', $adminId)],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        Tag::create([
            'name'       => $request->name,
            'color'      => $request->color ?: null,
            'admin_id'   => $adminId,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.tags.index')->with('success', 'Tag created successfully.');
    }

    public function update(Request $request, Tag $tag)
    {
        $this->ensureAdmin();
        $adminId = auth()->id();

        if ($tag->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name'  => ['required', 'string', 'max:100', Rule::unique('tags', 'name')->ignore($tag->id)->where('admin_id', $adminId)],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $tag->update([
            'name'  => $request->name,
            'color' => $request->color ?: null,
        ]);

        return redirect()->route('admin.tags.index')->with('success', 'Tag updated successfully.');
    }

    public function destroy(Tag $tag)
    {
        $this->ensureAdmin();
        $adminId = auth()->id();

        if ($tag->admin_id !== $adminId) {
            abort(403);
        }

        $tag->delete();

        return redirect()->route('admin.tags.index')->with('success', 'Tag deleted successfully.');
    }
}
