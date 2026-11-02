<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branding;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BrandingController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('contact.branding.view')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        $brandings = Branding::with('creator')->where('admin_id', $adminId)->latest()->get();
        return view('admin.branding.index', compact('brandings'));
    }

    public function create()
    {
        if (!auth()->user()->can('contact.branding.create')) {
            abort(403);
        }
        return view('admin.branding.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('contact.branding.create')) {
            abort(403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brandings', 'name')->where('admin_id', $adminId)],
        ]);

        Branding::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return redirect()->route('admin.brandings.index')->with('success', 'Branding created successfully.');
    }

    public function edit(Branding $branding)
    {
        if (!auth()->user()->can('contact.branding.edit')) {
            abort(403);
        }
        if ($branding->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        return view('admin.branding.edit', compact('branding'));
    }

    public function update(Request $request, Branding $branding)
    {
        if (!auth()->user()->can('contact.branding.edit')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($branding->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brandings', 'name')->where('admin_id', $adminId)->ignore($branding->id)],
        ]);

        $branding->update(['name' => $request->name]);

        return redirect()->route('admin.brandings.index')->with('success', 'Branding updated successfully.');
    }

    public function destroy(Branding $branding)
    {
        if (!auth()->user()->can('contact.branding.delete')) {
            abort(403);
        }
        if ($branding->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        $branding->delete();
        return redirect()->route('admin.brandings.index')->with('success', 'Branding deleted successfully.');
    }

    public function storeAjax(Request $request)
    {
        if (!auth()->user()->can('contact.branding.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brandings', 'name')->where('admin_id', $adminId)],
        ]);

        $branding = Branding::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return response()->json(['success' => true, 'branding' => $branding]);
    }
}
