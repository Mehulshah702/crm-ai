<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\RoleRequest;

class RoleController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('role.view')) {
            abort(403);
        }

        $roles = Role::whereNotIn('name', ['Super Admin', 'Admin'])
            ->where('admin_id', $this->getAdminId())
            ->get();
        return view('admin.roles.index', compact('roles'));
    }

    public function create()
    {
        if (!auth()->user()->can('role.create')) {
            abort(403);
        }

        $permissions = Permission::all();
        $permissionsGrouped = [];

        foreach ($permissions as $permission) {
            $parts = explode('.', $permission->name);
            $module = $parts[0] ?? 'general';
            $action = count($parts) > 1 ? implode('_', array_slice($parts, 1)) : 'general';
            $action = str_replace('-', '_', $action);
            $permissionsGrouped[$module][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'action' => $action
            ];
        }

        return view('admin.roles.create', compact('permissionsGrouped'));
    }

    public function store(RoleRequest $request)
    {
        if (!auth()->user()->can('role.create')) {
            abort(403);
        }

        $role = Role::create([
            'name' => $request->name,
            'guard_name' => 'web',
            'admin_id' => $this->getAdminId(),
        ]);

        if ($request->has('permissions')) {
            $role->syncPermissions($request->permissions);
        }

        return redirect()->route('admin.roles.index')->with('success', 'Role created successfully.');
    }

    public function edit(Role $role)
    {
        if (!auth()->user()->can('role.update')) {
            abort(403);
        }

        if (in_array($role->name, ['Super Admin', 'Admin'])) {
            abort(403, 'This system role cannot be edited');
        }

        if ($role->admin_id !== $this->getAdminId()) {
            abort(403, 'You do not have permission to edit this role.');
        }

        $permissions = Permission::all();
        $permissionsGrouped = [];

        foreach ($permissions as $permission) {
            $parts = explode('.', $permission->name);
            $module = $parts[0] ?? 'general';
            $action = count($parts) > 1 ? implode('_', array_slice($parts, 1)) : 'general';
            $action = str_replace('-', '_', $action);
            $permissionsGrouped[$module][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'action' => $action
            ];
        }

        $rolePermissions = $role->permissions->pluck('name')->toArray();

        return view('admin.roles.edit', compact('role', 'permissionsGrouped', 'rolePermissions'));
    }

    public function update(RoleRequest $request, Role $role)
    {
        if (!auth()->user()->can('role.update')) {
            abort(403);
        }

        if (in_array($role->name, ['Super Admin', 'Admin'])) {
            abort(403, 'This system role cannot be edited');
        }

        if ($role->admin_id !== $this->getAdminId()) {
            abort(403, 'You do not have permission to update this role.');
        }

        $role->update(['name' => $request->name]);

        $permissions = $request->permissions ?? [];
        $role->syncPermissions($permissions);

        return redirect()->route('admin.roles.index')->with('success', 'Role updated successfully.');
    }

    public function destroy(Role $role)
    {
        if (!auth()->user()->can('role.delete')) {
            abort(403);
        }

        if (in_array($role->name, ['Super Admin', 'Admin'])) {
            abort(403, 'This system role cannot be deleted');
        }

        if ($role->admin_id !== $this->getAdminId()) {
            abort(403, 'You do not have permission to delete this role.');
        }

        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', 'Role deleted successfully.');
    }
}
