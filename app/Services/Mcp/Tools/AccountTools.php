<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Requests\Admin\ProfileRequest;
use App\Http\Requests\Admin\RoleRequest;
use App\Http\Requests\Admin\UserRequest;
use App\Models\FormulaRule;
use App\Models\Role;
use App\Models\StageChangeRule;
use App\Models\Tag;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

/**
 * The account itself: its users (sidebar: User → User Management), their
 * roles and permissions (Roles & Permissions), the lead/contact tags (Tag
 * Management) and the admin's own profile (Profile → My Profile).
 *
 * Roles, tags and the profile run the web controllers as the admin, so the
 * same FormRequests, protections and redirects decide the outcome. Users are
 * the exception: the website validates and assigns a role by *name* across
 * every tenant (UserRequest `exists:roles,name` + spatie findByName), which
 * can hand one tenant's employee another tenant's role, or "Admin". Here the
 * role is picked by id from this tenant's roles and assigned as a model,
 * while UserRequest still does the field validation.
 */
class AccountTools implements ToolModule
{
    use ActsAsAdmin, FetchesRemoteFiles;

    /** Global roles no tenant may assign, edit or delete. */
    private const SYSTEM_ROLES = ['Super Admin', 'Admin'];

    public function tools(): array
    {
        $id    = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str   = fn (string $d) => ['type' => 'string', 'description' => $d];
        $list  = fn (string $d) => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $d];
        $paged = [
            'limit' => $id('Page size. Default 50, max 200.'),
            'page'  => $id('1-based page. Default 1.'),
        ];

        return [
            // --- Users (User → User Management)
            'list_users' => [
                'description' => "List the account's users with their role (User → User Management). Like the page, the account owner (Admin) is not listed; see get_profile for that.",
                'schema'      => $this->schema([
                    'search'  => $str('Matches name, email or phone.'),
                    'role_id' => $id('Only users with this role, from list_roles.'),
                ] + $paged),
                'handler'     => fn (User $admin, array $args) => $this->listUsers($admin, $args),
            ],
            'create_user' => [
                'description' => 'Add a user to the account with one role (User Management → Add User). They can log in with the email and password given.',
                'schema'      => $this->schema([
                    'name'     => $str('Full name.'),
                    'email'    => $str('Login email; must be unused across SetuCRM.'),
                    'password' => $str('At least 8 characters. Never returned.'),
                    'role_id'  => $id('From list_roles.'),
                    'phone'    => $str('Optional; up to 20 characters, must be unused.'),
                    'note'     => $str('Optional note.'),
                ], ['name', 'email', 'password', 'role_id']),
                'handler'     => fn (User $admin, array $args) => $this->createUser($admin, $args),
            ],
            'update_user' => [
                'description' => "Edit a user (User Management → Edit). Only the fields passed change; role_id replaces the user's role, password sets a new login password. The account owner is protected.",
                'schema'      => $this->schema([
                    'user_id'  => $id('From list_users.'),
                    'name'     => $str('Full name.'),
                    'email'    => $str('Login email; must be unused across SetuCRM.'),
                    'password' => $str('New password, at least 8 characters. Never returned.'),
                    'role_id'  => $id('From list_roles.'),
                    'phone'    => $str('Empty string clears it.'),
                    'note'     => $str('Empty string clears it.'),
                ], ['user_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateUser($admin, $args),
            ],
            'delete_user' => [
                'description' => "Delete a user (User Management → Delete). The database also permanently removes what they created — pipelines (with their leads), contacts (with their leads), users, tags, notes — and unassigns their leads. Without confirm:true this only previews that impact; pass confirm:true to delete.",
                'schema'      => $this->schema([
                    'user_id' => $id('From list_users.'),
                    'confirm' => ['type' => 'boolean', 'description' => 'true to delete; leave out to preview the impact.'],
                ], ['user_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteUser($admin, $args),
            ],

            // --- Roles & permissions (User → Roles & Permissions)
            'list_roles' => [
                'description' => "List the account's roles with permission and user counts (User → Roles & Permissions). The built-in Admin role is not listed and cannot be assigned or changed.",
                'schema'      => $this->schema(['search' => $str('Matches the role name.')] + $paged),
                'handler'     => fn (User $admin, array $args) => $this->listRoles($admin, $args),
            ],
            'get_role' => [
                'description' => "One role's permissions (grouped by module) and the users who have it.",
                'schema'      => $this->schema(['role_id' => $id('From list_roles.')], ['role_id']),
                'handler'     => fn (User $admin, array $args) => $this->getRole($admin, $args),
            ],
            'list_permissions' => [
                'description' => 'Every permission a role can be given, grouped by module (the checkboxes on the role form).',
                'schema'      => $this->schema([]),
                'handler'     => fn (User $admin, array $args) => $this->listPermissions(),
            ],
            'create_role' => [
                'description' => 'Create a role (Roles & Permissions → Add Role). Names must be unique on the account; Admin / Super Admin are reserved.',
                'schema'      => $this->schema([
                    'name'        => $str('Role name, e.g. Manager, Telecaller.'),
                    'permissions' => $list('Permission names, from list_permissions.'),
                ], ['name']),
                'handler'     => fn (User $admin, array $args) => $this->createRole($admin, $args),
            ],
            'update_role' => [
                'description' => "Rename a role and/or change its permissions. permissions replaces the whole set; add_permissions / remove_permissions adjust it. Takes effect for every user with the role.",
                'schema'      => $this->schema([
                    'role_id'            => $id('From list_roles.'),
                    'name'               => $str('New name.'),
                    'permissions'        => $list('Replaces all permissions. Names from list_permissions.'),
                    'add_permissions'    => $list('Permissions to grant.'),
                    'remove_permissions' => $list('Permissions to take away.'),
                ], ['role_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateRole($admin, $args),
            ],
            'delete_role' => [
                'description' => 'Delete a role. Users who have it are left with no role (and no permissions), so this needs confirm:true when any user still has it.',
                'schema'      => $this->schema([
                    'role_id' => $id('From list_roles.'),
                    'confirm' => ['type' => 'boolean', 'description' => 'Required as true when users still have the role.'],
                ], ['role_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteRole($admin, $args),
            ],

            // --- Tags (User → Tag Management)
            'list_tags' => [
                'description' => "List the account's tags, newest first, with how many leads and contacts carry each (User → Tag Management).",
                'schema'      => $this->schema(['search' => $str('Matches the tag name.')] + $paged),
                'handler'     => fn (User $admin, array $args) => $this->listTags($admin, $args),
            ],
            'create_tag' => [
                'description' => 'Create a tag (Tag Management → Add Tag). Names are unique on the account.',
                'schema'      => $this->schema([
                    'name'  => $str('Up to 100 characters.'),
                    'color' => $str('Optional hex colour, e.g. #22c55e.'),
                ], ['name']),
                'handler'     => fn (User $admin, array $args) => $this->createTag($admin, $args),
            ],
            'update_tag' => [
                'description' => 'Rename or recolour a tag. Leads and contacts keep it.',
                'schema'      => $this->schema([
                    'tag_id' => $id('From list_tags.'),
                    'name'   => $str('New name.'),
                    'color'  => $str('Hex colour; empty string clears it.'),
                ], ['tag_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateTag($admin, $args),
            ],
            'delete_tag' => [
                'description' => 'Delete a tag. It is removed from every lead and contact, and Stage Change / Submission Rules that applied it stop doing so (they are listed in the result).',
                'schema'      => $this->schema(['tag_id' => $id('From list_tags.')], ['tag_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteTag($admin, $args),
            ],

            // --- Profile (Profile → My Profile)
            'get_profile' => [
                'description' => "The admin's own profile (Profile → My Profile): name, email, phone, the website domain lead tracking links are built on, and the profile picture.",
                'schema'      => $this->schema([]),
                'handler'     => fn (User $admin, array $args) => $this->getProfile($admin),
            ],
            'update_profile' => [
                'description' => "Update the admin's own profile. Only the fields passed change. domain (https://example.com, no path) is required on the account and is where lead tracking links point. password sets a new login password. profile_pic_url replaces the picture (downloaded and resized like an upload); remove_profile_pic deletes it.",
                'schema'      => $this->schema([
                    'name'               => $str('Full name.'),
                    'email'              => $str('Login email. MCP connections pinned to the old email stop resolving this account, and a master-token caller must pass the new one as admin_email.'),
                    'phone'              => $str('Empty string clears it.'),
                    'domain'             => $str('Main website address, e.g. https://example.com.'),
                    'password'           => $str('New password, at least 8 characters. Never returned.'),
                    'profile_pic_url'    => $str('Public https link to a JPG/PNG/WEBP picture, at most 2 MB, 50–5000 px per side.'),
                    'remove_profile_pic' => ['type' => 'boolean', 'description' => 'true to delete the profile picture.'],
                ]),
                'handler'     => fn (User $admin, array $args) => $this->updateProfile($admin, $args),
            ],
        ];
    }

    // --- Users

    /** Mirrors the User Management list: the tenant's users, minus the owner and any protected account. */
    private function listUsers(User $admin, array $args): array
    {
        $this->authorize($admin, 'user.view');
        $tenantId = $this->adminIdOf($admin);
        [$limit, $page] = $this->paging($args);

        $query = User::with('roles')
            ->where('admin_id', $tenantId)
            ->where('is_super_admin', false)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->when(trim((string) ($args['search'] ?? '')) !== '', function ($q) use ($args) {
                $term = '%' . trim((string) $args['search']) . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when(!empty($args['role_id']), fn ($q) => $q->whereHas('roles', fn ($r) => $r->whereKey($this->ownedRole($tenantId, $args)->id)))
            ->orderBy('name')->orderBy('id');

        $total = (clone $query)->count();

        return [
            'total' => $total,
            'page'  => $page,
            'users' => $query->forPage($page, $limit)->get()->map(fn (User $u) => $this->userRow($u))->values(),
        ];
    }

    private function createUser(User $admin, array $args): array
    {
        $this->authorize($admin, 'user.create');
        $tenantId = $this->adminIdOf($admin);
        $role     = $this->assignableRole($tenantId, $args['role_id'] ?? null);

        $data = $this->formRequest($admin, UserRequest::class, $this->present([
            'name'     => $this->text($args['name'] ?? null),
            'email'    => $this->text($args['email'] ?? null),
            'phone'    => $this->text($args['phone'] ?? null),
            'note'     => $this->text($args['note'] ?? null),
            'password' => $args['password'] ?? null,
            'roles'    => $role->name,
        ]))->validated();

        \App\Services\Helper\HelperSync::rememberPassword($data['email'], $data['password']);   // same login in SetuCRM Helper

        // As UserController::store, but the role is the tenant's own model.
        $user = DB::transaction(function () use ($data, $admin, $tenantId, $role) {
            $user = User::create([
                'name'       => $data['name'],
                'email'      => $data['email'],
                'phone'      => $data['phone'] ?? null,
                'note'       => $data['note'] ?? null,
                'password'   => Hash::make($data['password']),
                'created_by' => $admin->id,
                'admin_id'   => $tenantId,
            ]);
            $user->syncRoles([$role]);

            return $user;
        });

        return $this->userRow($user->fresh('roles'));
    }

    private function updateUser(User $admin, array $args): array
    {
        $this->authorize($admin, 'user.update');
        $tenantId = $this->adminIdOf($admin);
        $user     = $this->ownedUser($admin, $args, 'edited');

        $fields = array_intersect_key($args, array_flip(['name', 'email', 'password', 'role_id', 'phone', 'note']));
        if (!$fields) {
            throw new McpToolException('Nothing to update — pass at least one of name, email, password, role_id, phone, note.');
        }

        $role = array_key_exists('role_id', $args) ? $this->assignableRole($tenantId, $args['role_id']) : null;

        // The edit form always posts a role; keep the current one when none is given.
        $roleName = $role?->name ?? $user->roles->first()?->name
            ?? throw new McpToolException("User {$user->id} has no role yet. Pass role_id (from list_roles).");

        $data = $this->formRequest($admin, UserRequest::class, $this->present([
            'name'     => array_key_exists('name', $args) ? $this->text($args['name']) : $user->name,
            'email'    => array_key_exists('email', $args) ? $this->text($args['email']) : $user->email,
            'phone'    => array_key_exists('phone', $args) ? $this->text($args['phone']) : $user->phone,
            'note'     => array_key_exists('note', $args) ? $this->text($args['note']) : $user->note,
            'password' => $args['password'] ?? null,
            'roles'    => $roleName,
        ]), ['user' => $user])->validated();

        DB::transaction(function () use ($user, $data, $role) {
            $update = [
                'name'  => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'note'  => $data['note'] ?? null,
            ];
            if (!empty($data['password'])) {
                \App\Services\Helper\HelperSync::rememberPassword($data['email'], $data['password']);   // same login in SetuCRM Helper
                $update['password'] = Hash::make($data['password']);
            }
            $user->update($update);

            if ($role) {
                $user->syncRoles([$role]);
            }
        });

        return $this->userRow($user->fresh('roles'));
    }

    /**
     * Runs UserController::destroy, after its own guards. Most of what a user
     * made hangs off them with ON DELETE CASCADE, so the call previews that
     * impact first and only deletes once confirm is true.
     */
    private function deleteUser(User $admin, array $args): array
    {
        $this->authorize($admin, 'user.delete');
        $user   = $this->ownedUser($admin, $args, 'deleted');
        $impact = $this->deletionImpact($user);

        $blockers = array_filter([
            'products'   => DB::table('products')->where('created_by', $user->id)->count(),
            'categories' => DB::table('categories')->where('created_by', $user->id)->count(),
        ]);
        if ($blockers) {
            $what = collect($blockers)->map(fn ($n, $k) => "{$n} {$k}")->implode(' and ');
            throw new McpToolException("User {$user->id} created {$what}, and the database will not delete a user who still owns those (the website fails the same way). Delete or recreate them under another user first.");
        }

        if (($args['confirm'] ?? false) !== true) {
            return [
                'deleted' => false,
                'user'    => $this->userRow($user),
                'impact'  => $impact,
                'message' => 'Nothing was deleted. Call delete_user again with confirm: true to delete this user and everything listed in impact.',
            ];
        }

        try {
            $this->runAction($admin, fn () => app(UserController::class)->destroy($user));
        } catch (QueryException $e) {
            throw new McpToolException("The database refused to delete user {$user->id}: " . ($e->errorInfo[2] ?? 'a record still depends on them') . '.');
        }

        return ['deleted' => true, 'deleted_user_id' => $user->id, 'name' => $user->name, 'impact' => $impact];
    }

    /** What the database removes or detaches along with a user (see the users FKs). */
    private function deletionImpact(User $user): array
    {
        $pipelineIds = DB::table('pipelines')->where('created_by', $user->id)->pluck('id');
        $contactIds  = DB::table('contacts')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('responsible_to', $user->id))
            ->pluck('id');

        return [
            'pipelines_deleted'                 => $pipelineIds->count(),
            'contacts_deleted'                  => $contactIds->count(),
            'leads_deleted'                     => DB::table('leads')->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereIn('pipeline_id', $pipelineIds)->orWhereIn('contact_id', $contactIds))
                ->count(),
            'users_deleted'                     => DB::table('users')->where('created_by', $user->id)->where('id', '!=', $user->id)->count(),
            'tags_deleted'                      => DB::table('tags')->where('created_by', $user->id)->count(),
            'notes_deleted'                     => DB::table('notes')->where('created_by', $user->id)->count(),
            'team_notes_deleted'                => DB::table('team_notes')->whereNull('deleted_at')->where('created_by', $user->id)->count(),
            'leads_unassigned'                  => DB::table('leads')->whereNull('deleted_at')->where('assigned_to', $user->id)->count(),
            'pipeline_responsibilities_removed' => DB::table('pipeline_responsibles')->where('responsible_id', $user->id)->count(),
            'rules_losing_reassign_action'      => FormulaRule::where('action_true_user_id', $user->id)->count()
                + StageChangeRule::where('action_user_id', $user->id)->count(),
        ];
    }

    private function ownedUser(User $admin, array $args, string $verb): User
    {
        $tenantId = $this->adminIdOf($admin);
        $id       = (int) ($args['user_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('user_id is required. Use list_users.');
        }
        if ($id === $tenantId) {
            throw new McpToolException("User {$id} is the account owner and cannot be {$verb} here. Use update_profile for your own details.");
        }

        $user = User::with('roles')->where('admin_id', $tenantId)->find($id)
            ?? throw new McpToolException("User {$id} was not found for this tenant. Use list_users.");

        if ($user->is_super_admin || $user->hasRole('Admin')) {
            throw new McpToolException("User {$id} is protected and cannot be {$verb}.");
        }

        return $user;
    }

    private function userRow(User $u): array
    {
        $role = $u->roles->first();

        return [
            'id'         => $u->id,
            'name'       => $u->name,
            'email'      => $u->email,
            'phone'      => $u->phone,
            'note'       => $u->note,
            'role'       => $role ? ['id' => $role->id, 'name' => $role->name] : null,
            'created_by' => $u->created_by,
            'joined_at'  => $u->created_at?->format('Y-m-d H:i'),
        ];
    }

    // --- Roles & permissions

    private function listRoles(User $admin, array $args): array
    {
        $this->authorize($admin, 'role.view');
        [$limit, $page] = $this->paging($args);

        $query = $this->tenantRoles($this->adminIdOf($admin))
            ->withCount(['permissions', 'users'])
            ->when(trim((string) ($args['search'] ?? '')) !== '', fn ($q) => $q->where('name', 'like', '%' . trim((string) $args['search']) . '%'))
            ->orderBy('name');

        $total = (clone $query)->count();

        return [
            'total' => $total,
            'page'  => $page,
            'roles' => $query->forPage($page, $limit)->get()->map(fn (Role $r) => [
                'id'                => $r->id,
                'name'              => $r->name,
                'permissions_count' => (int) $r->permissions_count,
                'users_count'       => (int) $r->users_count,
            ])->values(),
        ];
    }

    private function getRole(User $admin, array $args): array
    {
        $this->authorize($admin, 'role.view');

        return $this->roleDetail($this->ownedRole($this->adminIdOf($admin), $args));
    }

    /** Grouped by the first segment of the name, as the role form's checkbox groups are. */
    private function listPermissions(): array
    {
        $names = Permission::where('guard_name', 'web')->orderBy('name')->pluck('name');

        return [
            'total'   => $names->count(),
            'modules' => $this->groupPermissions($names),
        ];
    }

    private function createRole(User $admin, array $args): array
    {
        $tenantId = $this->adminIdOf($admin);
        $name     = $this->text($args['name'] ?? null);

        $request = $this->formRequest($admin, RoleRequest::class, $this->present([
            'name'        => $name,
            'permissions' => $this->stringList($args, 'permissions') ?? [],
        ]));
        $this->runAction($admin, fn () => app(RoleController::class)->store($request));

        $role = $this->tenantRoles($tenantId)->where('name', $name)->firstOrFail();

        return $this->roleDetail($role);
    }

    private function updateRole(User $admin, array $args): array
    {
        $role = $this->ownedRole($this->adminIdOf($admin), $args);

        if (!array_intersect_key($args, array_flip(['name', 'permissions', 'add_permissions', 'remove_permissions']))) {
            throw new McpToolException('Nothing to update — pass name, permissions, add_permissions or remove_permissions.');
        }

        // The edit form always posts the full set; build it from the current one.
        $permissions = $this->stringList($args, 'permissions') ?? $role->permissions->pluck('name')->all();
        $permissions = array_merge($permissions, $this->stringList($args, 'add_permissions') ?? []);
        $permissions = array_values(array_unique(array_diff($permissions, $this->stringList($args, 'remove_permissions') ?? [])));

        $request = $this->formRequest($admin, RoleRequest::class, $this->present([
            'name'        => array_key_exists('name', $args) ? $this->text($args['name']) : $role->name,
            'permissions' => $permissions,
        ]), ['role' => $role]);
        $this->runAction($admin, fn () => app(RoleController::class)->update($request, $role));

        return $this->roleDetail($role->fresh());
    }

    private function deleteRole(User $admin, array $args): array
    {
        $role  = $this->ownedRole($this->adminIdOf($admin), $args);
        $users = $role->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email']);

        if ($users->isNotEmpty() && ($args['confirm'] ?? false) !== true) {
            $who = $users->map(fn ($u) => "{$u->name} (#{$u->id})")->implode(', ');
            throw new McpToolException("Role {$role->id} \"{$role->name}\" is still assigned to {$who}. Deleting it leaves them with no role and no permissions. Move them to another role with update_user first, or pass confirm: true to delete anyway.");
        }

        $this->runAction($admin, fn () => app(RoleController::class)->destroy($role));

        return [
            'deleted_role_id'         => $role->id,
            'name'                    => $role->name,
            'users_left_without_role' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
        ];
    }

    /** A tenant role for update/delete. Global and other tenants' roles read as missing. */
    private function ownedRole(int $tenantId, array $args): Role
    {
        $id = (int) ($args['role_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('role_id is required. Use list_roles.');
        }

        $role = $this->tenantRoles($tenantId)->with('permissions')->find($id);
        if ($role) {
            return $role;
        }

        if (Role::whereKey($id)->whereNull('admin_id')->whereIn('name', self::SYSTEM_ROLES)->exists()) {
            throw new McpToolException("Role {$id} is a built-in system role and cannot be used or changed.");
        }

        throw new McpToolException("Role {$id} was not found for this tenant. Use list_roles.");
    }

    private function assignableRole(int $tenantId, mixed $id): Role
    {
        if (empty($id)) {
            throw new McpToolException('role_id is required. Use list_roles.');
        }

        return $this->ownedRole($tenantId, ['role_id' => $id]);
    }

    private function tenantRoles(int $tenantId)
    {
        return Role::where('admin_id', $tenantId)->whereNotIn('name', self::SYSTEM_ROLES);
    }

    private function roleDetail(Role $role): array
    {
        $role->loadMissing('permissions');

        return [
            'id'          => $role->id,
            'name'        => $role->name,
            'permissions' => $this->groupPermissions($role->permissions->pluck('name')->sort()->values()),
            'users'       => $role->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values(),
        ];
    }

    private function groupPermissions($names): array
    {
        return collect($names)
            ->groupBy(fn ($name) => explode('.', $name)[0] ?: 'general')
            ->map(fn ($group, $module) => ['module' => $module, 'permissions' => $group->values()])
            ->values()->all();
    }

    // --- Tags

    private function listTags(User $admin, array $args): array
    {
        [$limit, $page] = $this->paging($args);

        $query = Tag::where('admin_id', $this->adminIdOf($admin))
            ->withCount(['leads', 'contacts'])
            ->when(trim((string) ($args['search'] ?? '')) !== '', fn ($q) => $q->where('name', 'like', '%' . trim((string) $args['search']) . '%'))
            ->latest()->orderByDesc('id');

        $total = (clone $query)->count();

        return [
            'total' => $total,
            'page'  => $page,
            'tags'  => $query->forPage($page, $limit)->get()->map(fn (Tag $t) => $this->tagRow($t))->values(),
        ];
    }

    private function createTag(User $admin, array $args): array
    {
        $name    = $this->text($args['name'] ?? null);
        $request = Request::create('/internal/mcp-tags', 'POST', ['name' => $name, 'color' => $this->text($args['color'] ?? null)]);

        $this->runAction($admin, fn () => app(TagController::class)->store($request));

        $tag = Tag::where('admin_id', $this->adminIdOf($admin))->where('name', $name)->latest('id')->firstOrFail();

        return $this->tagRow($tag->loadCount(['leads', 'contacts']));
    }

    private function updateTag(User $admin, array $args): array
    {
        $tag = $this->ownedTag($admin, $args);

        if (!array_key_exists('name', $args) && !array_key_exists('color', $args)) {
            throw new McpToolException('Nothing to update — pass name and/or color.');
        }

        // The form always posts both; an absent colour must not clear it.
        $request = Request::create('/internal/mcp-tags', 'PUT', [
            'name'  => array_key_exists('name', $args) ? $this->text($args['name']) : $tag->name,
            'color' => array_key_exists('color', $args) ? $this->text($args['color']) : $tag->color,
        ]);
        $this->runAction($admin, fn () => app(TagController::class)->update($request, $tag));

        return $this->tagRow($tag->fresh()->loadCount(['leads', 'contacts']));
    }

    private function deleteTag(User $admin, array $args): array
    {
        $tag = $this->ownedTag($admin, $args)->loadCount(['leads', 'contacts']);

        // These rules' tag action is nulled by the FK and silently stops working.
        $rules = [
            'stage_change_rules' => StageChangeRule::where('action_label_id', $tag->id)->get(['id', 'name'])->values(),
            'submission_rules'   => FormulaRule::where('action_true_label_id', $tag->id)->get(['id', 'name'])->values(),
        ];

        $this->runAction($admin, fn () => app(TagController::class)->destroy($tag));

        $result = [
            'deleted_tag_id'        => $tag->id,
            'name'                  => $tag->name,
            'removed_from_leads'    => (int) $tag->leads_count,
            'removed_from_contacts' => (int) $tag->contacts_count,
        ];

        if ($rules['stage_change_rules']->isNotEmpty() || $rules['submission_rules']->isNotEmpty()) {
            $result['warning']        = 'These rules applied the deleted tag and no longer tag anything. Point them at another tag with update_stage_change_rule / update_submission_rule.';
            $result['rules_affected'] = $rules;
        }

        return $result;
    }

    private function ownedTag(User $admin, array $args): Tag
    {
        $id = (int) ($args['tag_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('tag_id is required. Use list_tags.');
        }

        return Tag::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Tag {$id} was not found for this tenant. Use list_tags.");
    }

    private function tagRow(Tag $t): array
    {
        return [
            'id'         => $t->id,
            'name'       => $t->name,
            'color'      => $t->color,
            'leads'      => (int) ($t->leads_count ?? 0),
            'contacts'   => (int) ($t->contacts_count ?? 0),
            'created_at' => $t->created_at?->format('Y-m-d H:i'),
        ];
    }

    // --- Profile

    private function getProfile(User $admin): array
    {
        $this->authorize($admin, 'profile.view');

        return $this->profileRow($admin->fresh('roles'));
    }

    /**
     * Runs ProfileController::update with ProfileRequest, which normalises
     * and checks the domain. Fields left out are posted with their current
     * value, as the form would.
     */
    private function updateProfile(User $admin, array $args): array
    {
        $fields    = array_intersect_key($args, array_flip(['name', 'email', 'phone', 'domain', 'password']));
        $removePic = ($args['remove_profile_pic'] ?? false) === true;
        $picUrl    = trim((string) ($args['profile_pic_url'] ?? ''));
        if (!$fields && !$removePic && $picUrl === '') {
            throw new McpToolException('Nothing to update — pass name, email, phone, domain, password, profile_pic_url or remove_profile_pic.');
        }
        if ($removePic && $picUrl !== '') {
            throw new McpToolException('Pass either profile_pic_url (replace the picture) or remove_profile_pic, not both.');
        }

        $user = $admin->fresh();

        // The profile form saves the picture with the rest, through the same request.
        $files = $picUrl !== '' ? ['profile_pic' => $this->fetchAsUpload($picUrl, 'profile_pic_url', 2048)] : [];

        try {
            if ($fields || $files) {
                $this->saveProfile($user, $args, $files);
            }
        } finally {
            $this->discardUploads(...array_values($files));
        }

        if ($removePic) {
            $this->runAction($user, fn () => app(ProfileController::class)->deletePic(new Request()));
        }

        return $this->profileRow($user->fresh('roles'));
    }

    /** The profile form re-posts every field, so unsent ones carry their stored value. */
    private function saveProfile(User $user, array $args, array $files): void
    {
        $payload = [
            'name'  => array_key_exists('name', $args) ? $this->text($args['name']) : $user->name,
            'email' => array_key_exists('email', $args) ? $this->text($args['email']) : $user->email,
            'phone' => array_key_exists('phone', $args) ? $this->text($args['phone']) : $user->phone,
        ];
        if ($user->admin_id === null) {
            $payload['domain'] = array_key_exists('domain', $args) ? $args['domain'] : $user->domain;
        }
        if (!empty($args['password'])) {
            $payload['password'] = $args['password'];
        }

        $request = $this->formRequest($user, ProfileRequest::class, $payload, [], $files);
        $this->runAction($user, fn () => app(ProfileController::class)->update($request));
    }

    private function profileRow(User $u): array
    {
        return [
            'id'                 => $u->id,
            'name'               => $u->name,
            'email'              => $u->email,
            'phone'              => $u->phone,
            'domain'             => $u->domain,
            // Lead share/tracking links: {domain}/setucrm?phone=…&email=…&name=…
            'tracking_link_base' => $u->domain ? $u->domain . '/setucrm' : null,
            'profile_pic_url'    => $u->profile_pic ? asset($u->profile_pic) : null,
            'is_account_owner'   => $u->admin_id === null,
            'roles'              => $u->roles->pluck('name')->values(),
            'member_since'       => $u->created_at?->format('Y-m-d'),
        ];
    }

    // --- Shared plumbing

    private function schema(array $properties, array $required = []): array
    {
        return array_filter([
            'type'                 => 'object',
            'properties'           => $properties ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
    }

    /** The web controllers abort(403) without the permission; say which one instead. */
    private function authorize(User $admin, string $permission): void
    {
        if (!$admin->can($permission)) {
            throw new McpToolException("The tenant admin account lacks the {$permission} permission.");
        }
    }

    /**
     * Build and validate one of the web FormRequests as the admin would post
     * it. Route parameters are bound by hand so rules that read
     * $this->route() (an edit's unique-ignore, the password being optional
     * on edit) behave as they do on the edit form.
     */
    private function formRequest(User $admin, string $class, array $payload, array $routeParams = [], array $files = []): FormRequest
    {
        /** @var FormRequest $request */
        $request = $class::create('/internal/mcp', 'POST', $payload, [], $files);
        $request->setUserResolver(fn () => $admin);

        if ($routeParams) {
            $route             = new Route('POST', 'internal/mcp', fn () => null);
            $route->parameters = $routeParams;
            $request->setRouteResolver(fn () => $route);
        }

        $request->setContainer(app())->setRedirector(app('redirect'));
        $this->actingAs($admin, fn () => $request->validateResolved());

        return $request;
    }

    /**
     * Run a redirecting web action as the admin. Success and refusal both come
     * back as a redirect, told apart only by the flashed "error"; earlier
     * flashes are cleared first so a previous call's message is not misread.
     */
    private function runAction(User $admin, Closure $action): void
    {
        $session = app('session.store');
        $session->forget(['success', 'error']);

        $this->actingAs($admin, $action);

        $error = $session->pull('error');
        $session->forget('success');

        if ($error) {
            throw new McpToolException($error);
        }
    }

    private function paging(array $args): array
    {
        return [max(1, min(200, (int) ($args['limit'] ?? 50))), max(1, (int) ($args['page'] ?? 1))];
    }

    /** Trimmed string, or null when blank (the web's ConvertEmptyStringsToNull). */
    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Drop null fields so they validate as absent: a present-but-null name
     * would also run RoleRequest's closure rule (strtolower(null)) and stack
     * "must be a string" onto "is required".
     */
    private function present(array $payload): array
    {
        return array_filter($payload, fn ($v) => $v !== null);
    }

    private function stringList(array $args, string $key): ?array
    {
        if (!array_key_exists($key, $args)) {
            return null;
        }
        if (!is_array($args[$key])) {
            throw new McpToolException("{$key} must be an array of permission names. Use list_permissions.");
        }

        return array_values(array_unique(array_map(fn ($v) => trim((string) $v), $args[$key])));
    }
}
