<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\ProfileController;
use App\Http\Requests\Superadmin\ProfileRequest;
use App\Http\Requests\Superadmin\StoreCompanyRequest;
use App\Http\Requests\Superadmin\UpdateCompanyRequest;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\Product;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

/**
 * The Super Admin panel: companies — each an Admin account owning one tenant —
 * and the super admin's own profile. Only the master MCP token is offered these
 * tools (McpToolRegistry), never a connection pinned to one company, because
 * they create and delete whole tenants.
 *
 * A company is an Admin-role user with no admin_id. The panel's own list goes
 * by the role alone, which also catches an employee mistakenly given the Admin
 * role; those are not companies and are left out here.
 */
class SuperAdminTools
{
    use ActsAsAdmin, FetchesRemoteFiles;

    /** @return array<string, array{description: string, schema: array, handler: Closure(array): array}> */
    public function tools(): array
    {
        $id     = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str    = fn (string $d) => ['type' => 'string', 'description' => $d];
        $object = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props ?: (object) [], 'required' => $required, 'additionalProperties' => false];
        $super  = ['superadmin_email' => $str('Which super admin, when there is more than one.')];

        return [
            'list_companies' => [
                'description' => 'Super Admin → Company: every company (tenant) with its owner login, domain, sign-up date and how many users, pipelines, leads and contacts it has. A company id is also its admin_email account (list_admins).',
                'schema'      => $object([
                    'search' => $str('Matches company name, email or phone.'),
                    'limit'  => $id('Default 25, max 100.'),
                    'page'   => $id('1-based page.'),
                ]),
                'handler'     => fn (array $args) => $this->list($args),
            ],
            'get_company' => [
                'description' => "One company with its counts and setup state (a new company starts empty: no pipelines until its admin creates one).",
                'schema'      => $object(['company_id' => $id('From list_companies.')], ['company_id']),
                'handler'     => fn (array $args) => $this->get($args),
            ],
            'create_company' => [
                'description' => 'Create a company (Super Admin → Company → Add): a new Admin login that owns a fresh, empty tenant. The password is never returned.',
                'schema'      => $object([
                    'name'         => $str('Company name.'),
                    'email'        => $str('Login email of the company admin; unique across all users.'),
                    'phone'        => $str('Optional; unique across all users.'),
                    'password'     => $str('At least 8 characters.'),
                    'helper_token' => $str('Optional SetuCRM Helper (helper.setucrm.com) token of this company, at most 255 characters.'),
                ], ['name', 'email', 'password']),
                'handler'     => fn (array $args) => $this->create($args),
            ],
            'update_company' => [
                'description' => "Edit a company's name, login email, phone, password or SetuCRM Helper token. Only the fields passed change. Changing the email changes the admin_email used to act as it. To delete the helper token pass helper_token as an empty string (or null).",
                'schema'      => $object([
                    'company_id'   => $id('From list_companies.'),
                    'name'         => $str('Company name.'),
                    'email'        => $str('Login email.'),
                    'phone'        => $str('Empty string clears it.'),
                    'password'     => $str('New password, at least 8 characters.'),
                    'helper_token' => ['type' => ['string', 'null'], 'description' => 'SetuCRM Helper (helper.setucrm.com) token, at most 255 characters. Empty string or null deletes it.'],
                ], ['company_id']),
                'handler'     => fn (array $args) => $this->update($args),
            ],
            'delete_company' => [
                'description' => "PERMANENTLY delete a company and everything it owns — its users, pipelines, leads, contacts, rules, templates and accounts all go with it, with no undo. Call it without confirm_email first to see exactly what would be deleted; then pass the company's login email as confirm_email.",
                'schema'      => $object([
                    'company_id'    => $id('From list_companies.'),
                    'confirm_email' => $str("The company's login email, typed back to confirm."),
                ], ['company_id']),
                'handler'     => fn (array $args) => $this->delete($args),
            ],
            'get_superadmin_profile' => [
                'description' => "The super admin's own profile (Super Admin → Profile).",
                'schema'      => $object($super),
                'handler'     => fn (array $args) => $this->profileRow($this->superadmin($args, true)),
            ],
            'update_superadmin_profile' => [
                'description' => "Update the super admin's own profile. Only the fields passed change. profile_pic_url replaces the picture (downloaded and resized like an upload); remove_profile_pic deletes it.",
                'schema'      => $object($super + [
                    'name'               => $str('Full name.'),
                    'email'              => $str('Login email.'),
                    'phone'              => $str('Empty string clears it.'),
                    'password'           => $str('New password, at least 8 characters. Never returned.'),
                    'profile_pic_url'    => $str('Public https link to a JPG/PNG/WEBP picture, at most 2 MB, 50–5000 px per side.'),
                    'remove_profile_pic' => ['type' => 'boolean'],
                ]),
                'handler'     => fn (array $args) => $this->updateProfile($args),
            ],
        ];
    }

    // --- Companies

    private function list(array $args): array
    {
        $limit  = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page   = max(1, (int) ($args['page'] ?? 1));
        $search = trim((string) ($args['search'] ?? ''));

        $query = $this->companies()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->latest('id');

        $total = (clone $query)->count();

        return [
            'total'     => $total,
            'page'      => $page,
            'companies' => $this->withCounts($query)->forPage($page, $limit)->get()->map(fn (User $c) => $this->companyRow($c))->values(),
        ];
    }

    private function get(array $args): array
    {
        $company = $this->withCounts($this->companies())->findOrFail($this->ownedCompany($args)->id);

        return $this->companyRow($company) + [
            'has_master_pipeline' => Pipeline::where('admin_id', $company->id)->where('is_master', true)->exists(),
            'created_by'          => $company->created_by,
        ];
    }

    /** CompanyController::store, run with its own request rules as the super admin. */
    private function create(array $args): array
    {
        $super   = $this->superadmin($args);
        $payload = [
            'name'                  => $args['name'] ?? null,
            'email'                 => trim((string) ($args['email'] ?? '')),
            'phone'                 => ($phone = trim((string) ($args['phone'] ?? ''))) !== '' ? $phone : null,
            'password'              => $args['password'] ?? null,
            'password_confirmation' => $args['password'] ?? null,
            'helper_token'          => ($token = trim((string) ($args['helper_token'] ?? ''))) !== '' ? $token : null,
            'created_by'            => $super->id,
        ];

        $this->actingAs($super, fn () => app(CompanyController::class)->store(
            $this->formRequest($super, StoreCompanyRequest::class, 'POST', $payload)
        ));

        return $this->get(['company_id' => $this->companies()->where('email', $payload['email'])->value('id')]);
    }

    private function update(array $args): array
    {
        $company = $this->ownedCompany($args);
        $super   = $this->superadmin($args);

        if (!array_intersect_key($args, array_flip(['name', 'email', 'phone', 'password', 'helper_token']))) {
            throw new McpToolException('Nothing to update — pass at least one of name, email, phone, password, helper_token.');
        }

        // The edit form re-posts every field, so unsent ones carry their stored value.
        $payload = [
            'name'       => array_key_exists('name', $args) ? $args['name'] : $company->name,
            'email'      => array_key_exists('email', $args) ? trim((string) $args['email']) : $company->email,
            'phone'      => array_key_exists('phone', $args) ? (trim((string) $args['phone']) ?: null) : $company->phone,
            // Re-posted like the rest: the controller saves whatever comes in, so leaving it out would wipe the stored token.
            'helper_token' => array_key_exists('helper_token', $args)
                ? (($token = trim((string) $args['helper_token'])) !== '' ? $token : null)
                : $company->helper_token,
            'created_by' => $company->created_by ?? $super->id,
        ];
        if (!empty($args['password'])) {
            $payload['password'] = $payload['password_confirmation'] = $args['password'];
        }

        $this->actingAs($super, fn () => app(CompanyController::class)->update(
            $this->formRequest($super, UpdateCompanyRequest::class, 'PUT', $payload, ['company' => (string) $company->id]),
            (string) $company->id
        ));

        return $this->get(['company_id' => $company->id]);
    }

    /**
     * The panel's delete removes the admin row and the database cascades the
     * whole tenant away. Asked for the email back because there is no undo.
     */
    private function delete(array $args): array
    {
        $company = $this->ownedCompany($args);
        $impact  = $this->impact($company);

        if (strcasecmp(trim((string) ($args['confirm_email'] ?? '')), $company->email) !== 0) {
            $summary = collect($impact)->map(fn ($n, $what) => "{$n} {$what}")->implode(', ');
            throw new McpToolException("This permanently deletes \"{$company->name}\" and everything it owns ({$summary}), with no undo. To go ahead, call delete_company again with confirm_email \"{$company->email}\".");
        }

        $super = $this->superadmin($args);

        try {
            DB::transaction(fn () => $this->actingAs($super, fn () => app(CompanyController::class)->destroy((string) $company->id)));
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23000') {
                throw $e;
            }
            // A row outside the cascade still points at one of its users; nothing was deleted.
            throw new McpToolException("The database refused to delete \"{$company->name}\" and nothing was removed: another record still references one of its users ({$e->errorInfo[2]}).");
        }

        return ['deleted_company_id' => $company->id, 'name' => $company->name, 'deleted' => $impact];
    }

    private function companies()
    {
        return User::role('Admin')->whereNull('admin_id');
    }

    private function withCounts($query)
    {
        $count = fn (string $table) => DB::table($table)->whereColumn("{$table}.admin_id", 'users.id')
            ->when(in_array($table, ['leads', 'contacts'], true), fn ($q) => $q->whereNull("{$table}.deleted_at"))
            ->selectRaw('COUNT(*)');

        return $query->select('users.*')
            ->selectSub(DB::table('users as staff')->whereColumn('staff.admin_id', 'users.id')->selectRaw('COUNT(*)'), 'users_count')
            ->selectSub($count('pipelines'), 'pipelines_count')
            ->selectSub($count('leads'), 'leads_count')
            ->selectSub($count('contacts'), 'contacts_count');
    }

    /** What deleting a company takes with it, counted the way the cascade reaches it. */
    private function impact(User $company): array
    {
        return [
            'users'     => User::where('admin_id', $company->id)->count(),
            'pipelines' => Pipeline::where('admin_id', $company->id)->count(),
            'leads'     => Lead::withTrashed()->where('admin_id', $company->id)->count(),
            'contacts'  => Contact::withTrashed()->where('admin_id', $company->id)->count(),
            'products'  => Product::where('admin_id', $company->id)->count(),
        ];
    }

    private function ownedCompany(array $args): User
    {
        $id = (int) ($args['company_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('company_id is required. Use list_companies.');
        }

        return $this->companies()->find($id)
            ?? throw new McpToolException("Company {$id} was not found. Use list_companies.");
    }

    private function companyRow(User $c): array
    {
        return [
            'id'            => $c->id,
            'name'          => $c->name,
            'email'         => $c->email,
            'phone'         => $c->phone,
            'domain'        => $c->domain,
            'helper_token'  => $c->helper_token,
            'registered_at' => $c->created_at?->toDateString(),
            'counts'        => [
                'users'     => (int) $c->users_count,
                'pipelines' => (int) $c->pipelines_count,
                'leads'     => (int) $c->leads_count,
                'contacts'  => (int) $c->contacts_count,
            ],
        ];
    }

    // --- Super admin profile

    private function updateProfile(array $args): array
    {
        $user      = $this->superadmin($args, true);
        $fields    = array_intersect_key($args, array_flip(['name', 'email', 'phone', 'password']));
        $picUrl    = trim((string) ($args['profile_pic_url'] ?? ''));
        $removePic = ($args['remove_profile_pic'] ?? false) === true;

        if (!$fields && $picUrl === '' && !$removePic) {
            throw new McpToolException('Nothing to update — pass name, email, phone, password, profile_pic_url or remove_profile_pic.');
        }
        if ($picUrl !== '' && $removePic) {
            throw new McpToolException('Pass either profile_pic_url or remove_profile_pic, not both.');
        }

        $files = $picUrl !== '' ? ['profile_pic' => $this->fetchAsUpload($picUrl, 'profile_pic_url', 2048)] : [];

        try {
            if ($fields || $files) {
                $payload = [
                    'name'  => array_key_exists('name', $args) ? $args['name'] : $user->name,
                    'email' => array_key_exists('email', $args) ? trim((string) $args['email']) : $user->email,
                    'phone' => array_key_exists('phone', $args) ? (trim((string) $args['phone']) ?: null) : $user->phone,
                ];
                if (!empty($args['password'])) {
                    $payload['password'] = $payload['password_confirmation'] = $args['password'];
                }

                $this->actingAs($user, fn () => app(ProfileController::class)->update(
                    $this->formRequest($user, ProfileRequest::class, 'POST', $payload, [], $files)
                ));
            }
        } finally {
            $this->discardUploads(...array_values($files));
        }

        if ($removePic) {
            $this->actingAs($user, fn () => app(ProfileController::class)->deletePic(new Request()));
        }

        return $this->profileRow($user->fresh());
    }

    private function profileRow(User $u): array
    {
        return [
            'id'              => $u->id,
            'name'            => $u->name,
            'email'           => $u->email,
            'phone'           => $u->phone,
            'profile_pic_url' => $u->profile_pic ? asset($u->profile_pic) : null,
        ];
    }

    /**
     * The super admin to act as. Company changes record one as created_by, so
     * any will do; a profile is personal, so with several it must be named.
     */
    private function superadmin(array $args, bool $mustBeUnambiguous = false): User
    {
        $query = User::where('is_super_admin', true)->orderBy('id');

        if (!empty($args['superadmin_email'])) {
            return (clone $query)->where('email', $args['superadmin_email'])->first()
                ?? throw new McpToolException("No super admin has the email {$args['superadmin_email']}.");
        }

        $all = $query->get();
        if ($all->isEmpty()) {
            throw new McpToolException('There is no super admin account.');
        }
        if ($mustBeUnambiguous && $all->count() > 1) {
            throw new McpToolException('There are several super admins; pass superadmin_email: ' . $all->pluck('email')->implode(', ') . '.');
        }

        return $all->first();
    }

    /** A form request as the router would hand it over, validated as the super admin. */
    private function formRequest(User $user, string $class, string $method, array $payload, array $routeParams = [], array $files = []): FormRequest
    {
        /** @var FormRequest $request */
        $request = $class::create('/internal/mcp-superadmin', $method, $payload, [], $files);
        $request->setUserResolver(fn () => $user);

        if ($routeParams) {
            $route = (new Route([$method], 'superadmin/company/{company}', []))->bind($request);
            foreach ($routeParams as $key => $value) {
                $route->setParameter($key, $value);
            }
            $request->setRouteResolver(fn () => $route);
        }

        $request->setContainer(app())->setRedirector(app('redirect'));
        $this->actingAs($user, fn () => $request->validateResolved());

        return $request;
    }
}
