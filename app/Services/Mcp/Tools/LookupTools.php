<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CallOutcomeTypeController;
use App\Http\Controllers\Admin\ContactTypeController;
use App\Http\Controllers\Admin\ListSourceController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\TransportController;
use App\Models\Branding;
use App\Models\CallOutcomeType;
use App\Models\Contact;
use App\Models\ContactType;
use App\Models\Lead;
use App\Models\Source;
use App\Models\Transport;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sidebar "List → Other": Source, Contact Type, Transport and Branding — the
 * pick-lists a contact is tagged with — and Call Outcome, the options in a
 * lead's call-outcome dropdown. All five are the same record (a name, unique
 * per tenant) behind the same five controller actions, so one set of tools
 * takes a `kind` rather than twenty near-identical tools.
 *
 * Also the country → state → city lookups behind the address fields; those
 * are global reference data (JSON files on disk), not tenant data.
 */
class LookupTools implements ToolModule
{
    use ActsAsAdmin;

    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT     = 200;

    /**
     * kind => its model, controller, URI and the key storeAjax answers with
     * (Call Outcome has no inline-add endpoint, so it goes through store).
     */
    private const KINDS = [
        'source' => [
            'model' => Source::class, 'controller' => ListSourceController::class,
            'uri'   => 'sources', 'ajax' => 'source', 'label' => 'Source',
        ],
        'contact_type' => [
            'model' => ContactType::class, 'controller' => ContactTypeController::class,
            'uri'   => 'contact-types', 'ajax' => 'contact_type', 'label' => 'Contact type',
        ],
        'transport' => [
            'model' => Transport::class, 'controller' => TransportController::class,
            'uri'   => 'transports', 'ajax' => 'transport', 'label' => 'Transport',
        ],
        'branding' => [
            'model' => Branding::class, 'controller' => BrandingController::class,
            'uri'   => 'brandings', 'ajax' => 'branding', 'label' => 'Branding',
        ],
        'call_outcome_type' => [
            'model' => CallOutcomeType::class, 'controller' => CallOutcomeTypeController::class,
            'uri'   => 'call-outcome-types', 'ajax' => null, 'label' => 'Call outcome',
        ],
    ];

    public function tools(): array
    {
        $int    = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str    = fn (string $d) => ['type' => 'string', 'description' => $d];
        $schema = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
        $kind = [
            'type'        => 'string',
            'enum'        => array_keys(self::KINDS),
            'description' => 'Which list (sidebar List → Other): source, contact_type, transport, branding, or call_outcome_type (Call Outcome).',
        ];
        $paging = [
            'limit' => $int('Rows per page (default 50, max 200).'),
            'page'  => $int('1-based page number (default 1).'),
        ];

        return [
            'list_lookups' => [
                'description' => 'List one of the List → Other pick-lists (Source, Contact Type, Transport, Branding, Call Outcome), newest first, with how many contacts (and, for sources, leads) use each entry. Use the ids on contacts and leads.',
                'schema'      => $schema(['kind' => $kind, 'search' => $str('Match part of the name.')] + $paging, ['kind']),
                'handler'     => fn (User $admin, array $args) => $this->list($admin, $args),
            ],
            'create_lookup' => [
                'description' => 'Add an entry to a List → Other pick-list. Names are unique per tenant and per list.',
                'schema'      => $schema(['kind' => $kind, 'name' => $str('Entry name (max 255).')], ['kind', 'name']),
                'handler'     => fn (User $admin, array $args) => $this->create($admin, $args),
            ],
            'update_lookup' => [
                'description' => 'Rename a List → Other entry. Contacts and leads tagged with it follow the new name.',
                'schema'      => $schema([
                    'kind' => $kind,
                    'id'   => $int('Entry id, from list_lookups.'),
                    'name' => $str('New name (max 255).'),
                ], ['kind', 'id', 'name']),
                'handler'     => fn (User $admin, array $args) => $this->update($admin, $args),
            ],
            'delete_lookup' => [
                'description' => 'Delete a List → Other entry. Contacts and leads that used it are kept; the field just shows empty (a source is also unset on data-source stages and website integrations). A deleted transport or branding keeps its name reserved, so it cannot be re-created.',
                'schema'      => $schema([
                    'kind' => $kind,
                    'id'   => $int('Entry id, from list_lookups.'),
                ], ['kind', 'id']),
                'handler'     => fn (User $admin, array $args) => $this->delete($admin, $args),
            ],
            'list_countries' => [
                'description' => 'Countries offered by the contact address fields. Contacts store the name; use the id with list_states.',
                'schema'      => $schema(['search' => $str('Match part of the name.')] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->countries($args),
            ],
            'list_states' => [
                'description' => 'States of a country, as the contact address State dropdown offers them. Use the id with list_cities.',
                'schema'      => $schema([
                    'country_id' => $int('From list_countries (India is 101).'),
                    'country'    => $str('Exact country name instead of country_id, e.g. "India".'),
                    'search'     => $str('Match part of the state name.'),
                ] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->states($args),
            ],
            'list_cities' => [
                'description' => 'Cities of a state, as the contact address City dropdown offers them (at most 300 matches, alphabetical; narrow with search).',
                'schema'      => $schema([
                    'state_id' => $int('From list_states.'),
                    'search'   => $str('Match part of the city name.'),
                ] + $paging, ['state_id']),
                'handler'     => fn (User $admin, array $args) => $this->cities($args),
            ],
        ];
    }

    // --- List → Other

    private function list(User $admin, array $args): array
    {
        [$kind, $cfg]   = $this->kind($args);
        [$limit, $page] = $this->paging($args);
        $search         = $this->text($args['search'] ?? null);

        $query = $cfg['model']::with('creator:id,name')
            ->where('admin_id', $this->adminIdOf($admin))
            ->when($search !== null, fn ($q) => $q->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'));

        $total = (clone $query)->count();
        $rows  = $query->latest()->orderByDesc('id')->forPage($page, $limit)->get();
        $usage = $this->usage($kind, $rows->pluck('id')->all());

        return [
            'kind'     => $kind,
            'total'    => $total,
            'page'     => $page,
            'limit'    => $limit,
            'has_more' => $page * $limit < $total,
            'items'    => $rows->map(fn (Model $m) => $this->row($m, $usage))->values(),
        ];
    }

    /**
     * Inline-add endpoints (storeAjax) answer with the new record; Call Outcome
     * only has the form post, so its row is read back by its unique name.
     */
    private function create(User $admin, array $args): array
    {
        [$kind, $cfg] = $this->kind($args);
        $adminId      = $this->adminIdOf($admin);
        $name         = $this->text($args['name'] ?? null);
        $this->assertNameNotReserved($cfg, $adminId, $name, null);

        if ($cfg['ajax']) {
            /** @var JsonResponse $response */
            $response = $this->run($admin, $cfg, fn ($c) => $c->storeAjax(Request::create("/{$cfg['uri']}/ajax", 'POST', ['name' => $name])));
            $data     = json_decode($response->getContent(), true) ?: [];

            // storeAjax answers a missing permission with JSON, not abort(403).
            if ($response->getStatusCode() === 403) {
                throw new McpToolException("The tenant admin account does not have permission to manage the {$cfg['label']} list.");
            }
            if ($response->getStatusCode() >= 400 || empty($data['success'])) {
                throw new McpToolException($data['message'] ?? "Could not create the {$cfg['label']}.");
            }
            $id = $data[$cfg['ajax']]['id'] ?? null;
        } else {
            $this->run($admin, $cfg, fn ($c) => $c->store(Request::create("/{$cfg['uri']}", 'POST', ['name' => $name])));
            $id = $cfg['model']::where('admin_id', $adminId)->where('name', $name)->value('id');
        }

        $item = $id ? $cfg['model']::where('admin_id', $adminId)->find($id) : null;
        if (!$item) {
            throw new McpToolException("The {$cfg['label']} was saved but could not be reloaded. Use list_lookups.");
        }

        return ['kind' => $kind, 'item' => $this->row($item, $this->usage($kind, [$item->id]))];
    }

    private function update(User $admin, array $args): array
    {
        [$kind, $cfg] = $this->kind($args);
        $adminId      = $this->adminIdOf($admin);
        $item         = $this->owned($cfg, $adminId, $args['id'] ?? null);
        $previous     = $item->name;
        $name         = $this->text($args['name'] ?? null);
        $this->assertNameNotReserved($cfg, $adminId, $name, $item->id);

        $this->run($admin, $cfg, fn ($c) => $c->update(Request::create("/{$cfg['uri']}/{$item->id}", 'PUT', ['name' => $name]), $item));

        $fresh = $item->fresh();

        return ['kind' => $kind, 'item' => $this->row($fresh, $this->usage($kind, [$fresh->id])), 'previous_name' => $previous];
    }

    private function delete(User $admin, array $args): array
    {
        [$kind, $cfg] = $this->kind($args);
        $item         = $this->owned($cfg, $this->adminIdOf($admin), $args['id'] ?? null);
        $usage        = $this->usage($kind, [$item->id])[$item->id] ?? [];

        $this->run($admin, $cfg, fn ($c) => $c->destroy($item));

        $out = ['kind' => $kind, 'deleted_id' => $item->id, 'name' => $item->name];
        foreach ($usage as $what => $count) {
            $out["{$what}_cleared"] = $count;
        }

        return $out;
    }

    /**
     * How many live contacts (and leads, for a source) point at each entry —
     * what loses its value if the entry is deleted.
     *
     * @return array<int, array<string, int>>
     */
    private function usage(string $kind, array $ids): array
    {
        if (!$ids || $kind === 'call_outcome_type') {
            return [];
        }

        $count = fn ($query, string $column) => $query->whereIn($column, $ids)
            ->selectRaw("{$column} as k, COUNT(*) as n")->groupBy($column)->pluck('n', 'k');

        $contacts = match ($kind) {
            'source'       => $count(Contact::query(), 'source_id'),
            'contact_type' => $count(Contact::query(), 'contact_type_id'),
            'transport'    => $count(Contact::query(), 'transport_id'),
            // Brandings are many-to-many through contact_branding.
            'branding'     => $count(
                DB::table('contact_branding')->join('contacts', 'contacts.id', '=', 'contact_branding.contact_id')
                    ->whereNull('contacts.deleted_at'),
                'contact_branding.branding_id'
            ),
        };
        $leads = $kind === 'source' ? $count(Lead::query(), 'source_id') : null;

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['contacts' => (int) ($contacts[$id] ?? 0)]
                + ($leads !== null ? ['leads' => (int) ($leads[$id] ?? 0)] : []);
        }

        return $out;
    }

    private function row(Model $item, array $usage): array
    {
        return [
            'id'         => $item->id,
            'name'       => $item->name,
            'created_by' => $item->creator?->name,
            'created_at' => $item->created_at?->format('Y-m-d H:i:s'),
        ] + ($usage[$item->id] ?? []);
    }

    /**
     * Transport and Branding are soft-deleted, but the controllers' unique-name
     * rule still counts deleted rows, so the website answers "The name has
     * already been taken." for a name nobody can see. Say why instead.
     */
    private function assertNameNotReserved(array $cfg, int $adminId, ?string $name, ?int $ignoreId): void
    {
        if ($name === null || !in_array(SoftDeletes::class, class_uses_recursive($cfg['model']), true)) {
            return;
        }

        $reserved = $cfg['model']::onlyTrashed()->where('admin_id', $adminId)->where('name', $name)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();

        if ($reserved) {
            throw new McpToolException("A deleted {$cfg['label']} named \"{$name}\" still reserves that name, so the website rejects it too. Pick a different name.");
        }
    }

    /** Run the kind's web controller as the admin; a 403 becomes a tool error. */
    private function run(User $admin, array $cfg, Closure $action): mixed
    {
        try {
            return $this->actingAs($admin, fn () => $action(app($cfg['controller'])));
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 403) {
                throw new McpToolException("The tenant admin account does not have permission to manage the {$cfg['label']} list.");
            }
            throw $e;
        }
    }

    /** @return array{0: string, 1: array} */
    private function kind(array $args): array
    {
        $kind = $args['kind'] ?? null;
        if (!is_string($kind) || !isset(self::KINDS[$kind])) {
            throw new McpToolException('kind must be one of: ' . implode(', ', array_keys(self::KINDS)) . '.');
        }

        return [$kind, self::KINDS[$kind]];
    }

    private function owned(array $cfg, int $adminId, mixed $id): Model
    {
        if (empty($id)) {
            throw new McpToolException('id is required. Use list_lookups.');
        }

        return $cfg['model']::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("{$cfg['label']} {$id} was not found for this tenant. Use list_lookups.");
    }

    // --- Location (address fields)

    private function countries(array $args): array
    {
        return $this->paged('countries', $this->locations(fn (LocationController $c) => $c->countries()), $args);
    }

    private function states(array $args): array
    {
        $countryId = (int) ($args['country_id'] ?? 0);

        if (!$countryId && ($name = $this->text($args['country'] ?? null)) !== null) {
            $match     = collect($this->locations(fn (LocationController $c) => $c->countries()))
                ->first(fn ($c) => strcasecmp($c['name'], $name) === 0);
            $countryId = (int) ($match['id'] ?? 0)
                ?: throw new McpToolException("Country \"{$name}\" was not found. Use list_countries.");
        }
        if (!$countryId) {
            throw new McpToolException('Pass country_id (from list_countries) or country (its exact name).');
        }

        $states = $this->locations(fn (LocationController $c) => $c->states(
            Request::create('/location/states', 'GET', ['country_id' => $countryId])
        ));

        return ['country_id' => $countryId] + $this->paged('states', $states, $args);
    }

    /** The controller already filters by name and caps the answer at 300. */
    private function cities(array $args): array
    {
        $stateId = (int) ($args['state_id'] ?? 0);
        if (!$stateId) {
            throw new McpToolException('state_id is required. Use list_states.');
        }

        $cities = $this->locations(fn (LocationController $c) => $c->cities(
            Request::create('/location/cities', 'GET', ['state_id' => $stateId, 'q' => (string) $this->text($args['search'] ?? null)])
        ));

        return ['state_id' => $stateId] + $this->paged('cities', $cities, array_diff_key($args, ['search' => true]));
    }

    /**
     * The lookups read JSON files that ship outside git; when they are missing
     * the controller fails on the read, and the website's dropdowns are empty.
     */
    private function locations(Closure $call): array
    {
        try {
            $response = $call(app(LocationController::class));
        } catch (\ErrorException|\TypeError|\ValueError) {
            throw new McpToolException('Location data is not installed on this server (public/assets/json/countries.json, states.json and cities.json are missing), so the address dropdowns are empty on the website too.');
        }

        return json_decode($response->getContent(), true) ?: [];
    }

    private function paged(string $key, array $rows, array $args): array
    {
        [$limit, $page] = $this->paging($args);
        $search         = $this->text($args['search'] ?? null);

        if ($search !== null) {
            $rows = array_values(array_filter($rows, fn ($r) => stripos($r['name'], $search) !== false));
        }
        $total = count($rows);

        return [
            'total'    => $total,
            'page'     => $page,
            'limit'    => $limit,
            'has_more' => $page * $limit < $total,
            $key       => array_slice($rows, ($page - 1) * $limit, $limit),
        ];
    }

    // --- Shared

    /** @return array{0: int, 1: int} */
    private function paging(array $args): array
    {
        return [
            max(1, min(self::MAX_LIMIT, (int) ($args['limit'] ?? self::DEFAULT_LIMIT))),
            max(1, (int) ($args['page'] ?? 1)),
        ];
    }

    /** What the web middleware does to a form field: trimmed, and "" read as null. */
    private function text(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
