<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppAccount;
use Illuminate\Http\Request;

class WhatsAppAccountController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->hasRole('Admin') ? $user->id : $user->admin_id;
    }

    public function index()
    {
        $adminId = $this->adminId();
        $accounts = WhatsAppAccount::where('admin_id', $adminId)
            ->with('creator')
            ->get();

        return view('admin.whatsapp-accounts.index', compact('accounts'));
    }

    public function create()
    {
        return view('admin.whatsapp-accounts.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'auth_key' => 'required|string|max:255',
            'integrated_number' => 'required|string|max:255',
            'is_active' => 'boolean',
        ]);

        $adminId = $this->adminId();

        WhatsAppAccount::create([
            'admin_id' => $adminId,
            'name' => $request->name,
            'auth_key' => $request->auth_key,
            'integrated_number' => $request->integrated_number,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.whatsapp-accounts.index')
            ->with('success', 'WhatsApp account added successfully.');
    }

    public function edit(WhatsAppAccount $whatsapp_account)
    {
        abort_if($whatsapp_account->admin_id !== $this->adminId(), 403);
        return view('admin.whatsapp-accounts.edit', compact('whatsapp_account'));
    }

    public function update(Request $request, WhatsAppAccount $whatsapp_account)
    {
        abort_if($whatsapp_account->admin_id !== $this->adminId(), 403);

        $request->validate([
            'name' => 'required|string|max:255',
            'auth_key' => 'required|string|max:255',
            'integrated_number' => 'required|string|max:255',
            'is_active' => 'boolean',
        ]);

        $whatsapp_account->update([
            'name' => $request->name,
            'auth_key' => $request->auth_key,
            'integrated_number' => $request->integrated_number,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.whatsapp-accounts.index')
            ->with('success', 'WhatsApp account updated successfully.');
    }

    public function destroy(WhatsAppAccount $whatsapp_account)
    {
        abort_if($whatsapp_account->admin_id !== $this->adminId(), 403);

        $whatsapp_account->delete();

        return redirect()->route('admin.whatsapp-accounts.index')
            ->with('success', 'WhatsApp account deleted successfully.');
    }
}
