<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransportController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('contact.transport.view')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        $transports = Transport::with('creator')->where('admin_id', $adminId)->latest()->get();
        return view('admin.transport.index', compact('transports'));
    }

    public function create()
    {
        if (!auth()->user()->can('contact.transport.create')) {
            abort(403);
        }
        return view('admin.transport.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('contact.transport.create')) {
            abort(403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('transports', 'name')->where('admin_id', $adminId)],
        ]);

        Transport::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return redirect()->route('admin.transports.index')->with('success', 'Transport created successfully.');
    }

    public function edit(Transport $transport)
    {
        if (!auth()->user()->can('contact.transport.edit')) {
            abort(403);
        }
        if ($transport->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        return view('admin.transport.edit', compact('transport'));
    }

    public function update(Request $request, Transport $transport)
    {
        if (!auth()->user()->can('contact.transport.edit')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($transport->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('transports', 'name')->where('admin_id', $adminId)->ignore($transport->id)],
        ]);

        $transport->update(['name' => $request->name]);

        return redirect()->route('admin.transports.index')->with('success', 'Transport updated successfully.');
    }

    public function destroy(Transport $transport)
    {
        if (!auth()->user()->can('contact.transport.delete')) {
            abort(403);
        }
        if ($transport->admin_id !== $this->getAdminId()) {
            abort(403);
        }
        $transport->delete();
        return redirect()->route('admin.transports.index')->with('success', 'Transport deleted successfully.');
    }

    public function storeAjax(Request $request)
    {
        if (!auth()->user()->can('contact.transport.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = $this->getAdminId();

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('transports', 'name')->where('admin_id', $adminId)],
        ]);

        $transport = Transport::create([
            'name' => $request->name,
            'created_by' => auth()->id(),
            'admin_id' => $adminId,
        ]);

        return response()->json(['success' => true, 'transport' => $transport]);
    }
}
