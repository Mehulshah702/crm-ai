<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\User;
use App\Models\Role;
use App\Http\Requests\Admin\UserRequest;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('user.view')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $users = User::with('roles')
            ->where('admin_id', $adminId)
            ->where('is_super_admin', false)
            ->whereDoesntHave('roles', function ($query) {
                $query->where('name', 'Admin');
            })
            ->get();
        return view('admin.users.index', compact('users'));
    }

    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function create()
    {
        if (!auth()->user()->can('user.create')) {
            abort(403);
        }

        $roles = Role::whereNotIn('name', ['Super Admin', 'Admin'])
            ->where('admin_id', $this->getAdminId())
            ->get();
        return view('admin.users.create', compact('roles'));
    }

    public function store(UserRequest $request)
    {
        if (!auth()->user()->can('user.create')) {
            abort(403);
        }

        $data = $request->validated();
        \App\Services\Helper\HelperSync::rememberPassword($request->email, $request->password);   // same login in SetuCRM Helper
        $data['password'] = Hash::make($request->password);
        
        $currentUser = auth()->user();
        $data['created_by'] = $currentUser->id;
        
        if ($currentUser->hasRole('Admin')) {
            $data['admin_id'] = $currentUser->id;
        } else {
            $data['admin_id'] = $currentUser->admin_id;
        }

        $user = User::create($data);
        
        if ($request->has('roles')) {
            $user->syncRoles((array) $request->roles);
        }

        return redirect()->route('admin.users.index')->with('success', 'User created successfully.');
    }

    public function edit(User $user)
    {
        if (!auth()->user()->can('user.update')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        if ($user->admin_id !== $adminId) {
            abort(403);
        }

        if ($user->is_super_admin || $user->hasRole('Admin')) {
            abort(403, 'This user is protected and cannot be edited.');
        }

        $roles = Role::whereNotIn('name', ['Super Admin', 'Admin'])
            ->where('admin_id', $this->getAdminId())
            ->get();
        $userRoles = $user->roles->pluck('name')->toArray();

        return view('admin.users.edit', compact('user', 'roles', 'userRoles'));
    }

    public function update(UserRequest $request, User $user)
    {
        if (!auth()->user()->can('user.update')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        if ($user->admin_id !== $adminId) {
            abort(403);
        }

        if ($user->is_super_admin || $user->hasRole('Admin')) {
            abort(403, 'This user is protected and cannot be updated.');
        }

        $data = $request->only(['name', 'email', 'phone', 'note']);
        
        if ($request->filled('password')) {
            \App\Services\Helper\HelperSync::rememberPassword($request->email ?? $user->email, $request->password);   // same login in SetuCRM Helper
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        if ($request->has('roles')) {
            $user->syncRoles((array) $request->roles);
        }

        return redirect()->route('admin.users.index')->with('success', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        if (!auth()->user()->can('user.delete')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        if ($user->admin_id !== $adminId) {
            abort(403);
        }

        if ($user->is_super_admin || $user->hasRole('Admin')) {
            return redirect()->route('admin.users.index')->with('error', 'This user is protected and cannot be deleted.');
        }

        // Prevent deleting yourself
        if (auth()->id() === $user->id) {
            return redirect()->route('admin.users.index')->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User deleted successfully.');
    }
}
