<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactTypeController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('contact.type.view')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        $contact_types = ContactType::with('creator')->where('admin_id', $adminId)->latest()->get();
        return view('admin.contact_type.index', compact('contact_types'));
    }

    public function create()
    {
        if (!auth()->user()->can('contact.type.create')) {
            abort(403);
        }
        return view('admin.contact_type.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('contact.type.create')) {
            abort(403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('contact_types', 'name')->where('admin_id', $adminId)],
        ]);

        ContactType::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return redirect()->route('admin.contact-types.index')->with('success', 'Contact type created successfully.');
    }

    public function storeAjax(Request $request)
    {
        if (!auth()->user()->can('contact.type.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('contact_types', 'name')->where('admin_id', $adminId)],
        ]);

        $contactType = ContactType::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return response()->json(['success' => true, 'contact_type' => $contactType]);
    }

    public function edit(ContactType $contactType)
    {
        if (!auth()->user()->can('contact.type.edit')) {
            abort(403);
        }
        if ($contactType->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        return view('admin.contact_type.edit', compact('contactType'));
    }

    public function update(Request $request, ContactType $contactType)
    {
        if (!auth()->user()->can('contact.type.edit')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($contactType->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('contact_types', 'name')->ignore($contactType->id)->where('admin_id', $adminId)],
        ]);

        $contactType->update(['name' => $request->name]);

        return redirect()->route('admin.contact-types.index')->with('success', 'Contact type updated successfully.');
    }

    public function destroy(ContactType $contactType)
    {
        if (!auth()->user()->can('contact.type.delete')) {
            abort(403);
        }
        if ($contactType->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        $contactType->delete();
        return redirect()->route('admin.contact-types.index')->with('success', 'Contact type deleted successfully.');
    }
}
