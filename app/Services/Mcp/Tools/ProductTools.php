<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ProductApiSourceController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductVariableDefaultController;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductApiSource;
use App\Models\ProductVariableDefault;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sidebar "Product List": product categories, products, and the Product
 * Settings modal on the Products page — the catalogue APIs products are pulled
 * from, and the text a {{product_*:id}} follow-up tag prints once its product
 * is gone.
 *
 * Every write runs the web controller as the admin, so validation, per-tenant
 * name/SKU uniqueness and a sync's side effects (it adds, updates and deletes
 * the rows it owns) are the UI's own. Ids are checked against the tenant first
 * because route-model binding does not. Products have no image on the website,
 * so there is none here. An API source's URL carries its key, so only the host
 * and the URL's last 4 characters are ever returned.
 */
class ProductTools implements ToolModule
{
    use ActsAsAdmin;

    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT     = 200;

    /** decimal(10,2): anything larger is a database error, not a validation one. */
    private const MAX_PRICE = 99999999.99;

    private const PRODUCT_FIELDS = ['category_id', 'sku', 'name', 'description', 'mrp', 'sale_price'];
    private const DEFAULT_FIELDS = ['default_name', 'default_price', 'default_sku'];

    public function tools(): array
    {
        $int    = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str    = fn (string $d) => ['type' => 'string', 'description' => $d];
        $null   = fn (string $type, string $d) => ['type' => [$type, 'null'], 'description' => $d];
        $schema = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
        $paging = [
            'limit' => $int('Rows per page (default 50, max 200).'),
            'page'  => $int('1-based page number (default 1).'),
        ];
        $productProps = [
            'category_id' => $int('Product category, from list_product_categories.'),
            'sku'         => $null('string', 'Optional; unique within this tenant. null clears it.'),
            'name'        => $str('Product name (max 255).'),
            'description' => $null('string', 'Free text. null clears it.'),
            'mrp'         => $null('number', 'MRP in rupees. null clears it.'),
            'sale_price'  => $null('number', 'Sale price in rupees; what {{product_price:id}} prints. null clears it.'),
        ];

        return [
            'list_product_categories' => [
                'description' => 'List product categories (sidebar: Product List → Category), newest first, with how many products each holds and the API source a synced one came from.',
                'schema'      => $schema(['search' => $str('Match part of the name.')] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listCategories($admin, $args),
            ],
            'create_product_category' => [
                'description' => 'Create a product category (Product List → Category → Add). Names are unique per tenant.',
                'schema'      => $schema(['name' => $str('Category name (max 255).')], ['name']),
                'handler'     => fn (User $admin, array $args) => $this->createCategory($admin, $args),
            ],
            'update_product_category' => [
                'description' => 'Rename a product category. A category created by an API sync keeps its link to the API, so the new name survives later syncs.',
                'schema'      => $schema([
                    'category_id' => $int('From list_product_categories.'),
                    'name'        => $str('New name (max 255).'),
                ], ['category_id', 'name']),
                'handler'     => fn (User $admin, array $args) => $this->updateCategory($admin, $args),
            ],
            'delete_product_category' => [
                'description' => 'Delete a product category. As on the website, this also deletes every product in it — so a category that holds products needs confirm: true.',
                'schema'      => $schema([
                    'category_id' => $int('From list_product_categories.'),
                    'confirm'     => ['type' => 'boolean', 'description' => 'Required (true) when the category still holds products; they are deleted with it.'],
                ], ['category_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteCategory($admin, $args),
            ],
            'list_products' => [
                'description' => 'List products (sidebar: Product List → Products), newest first. Filter by category, name/SKU text, or whether a row is synced from a product API.',
                'schema'      => $schema([
                    'category_id'   => $int('Only this category (from list_product_categories).'),
                    'search'        => $str('Match part of the name or SKU.'),
                    'origin'        => ['type' => 'string', 'enum' => ['manual', 'synced'], 'description' => 'manual = typed in (or left behind by a disconnected API); synced = owned by a connected product API.'],
                    'api_source_id' => $int('Only products synced from this API source (from get_product_settings).'),
                ] + $paging),
                'handler'     => fn (User $admin, array $args) => $this->listProducts($admin, $args),
            ],
            'get_product' => [
                'description' => 'One product with its category, sync origin and the {{product_name:id}} / {{product_price:id}} / {{product_sku:id}} tags follow-up templates use to print it.',
                'schema'      => $schema(['product_id' => $int('From list_products.')], ['product_id']),
                'handler'     => fn (User $admin, array $args) => $this->getProduct($admin, $args),
            ],
            'create_product' => [
                'description' => 'Add a product by hand (Products → Add Product). Manual products are never touched by an API sync.',
                'schema'      => $schema($productProps, ['category_id', 'name']),
                'handler'     => fn (User $admin, array $args) => $this->createProduct($admin, $args),
            ],
            'update_product' => [
                'description' => 'Edit a product; send only the fields to change. On a product synced from an API, the next sync overwrites its name, category and sale price (the result warns when that applies).',
                'schema'      => $schema(['product_id' => $int('From list_products.')] + $productProps, ['product_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateProduct($admin, $args),
            ],
            'delete_product' => [
                'description' => 'Delete a product. Follow-ups that name it print the tenant\'s variable defaults instead (see get_product_settings). A synced product comes back on the next sync while its API still lists it.',
                'schema'      => $schema(['product_id' => $int('From list_products.')], ['product_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteProduct($admin, $args),
            ],
            'get_product_settings' => [
                'description' => 'The Products page\'s Product Settings: connected product APIs (host and masked URL only — the URL holds the API key — with last sync outcome and product count) and the follow-up variable defaults printed for a missing product.',
                'schema'      => $schema([]),
                'handler'     => fn (User $admin, array $args) => $this->settings($admin),
            ],
            'connect_product_api_source' => [
                'description' => 'Connect a product catalogue API (Product Settings → Connect an API → Save & Sync) and pull from it straight away: products and "Category N" categories are created. The endpoint must answer GET with {"success":true,"data":[{id,name,slug,price,category_id}]}; if it cannot be read, nothing is saved.',
                'schema'      => $schema([
                    'name' => $str('Label shown in the list (max 100), e.g. "Website Catalogue".'),
                    'url'  => $str('The GET endpoint, including any key it needs (max 1000).'),
                ], ['name', 'url']),
                'handler'     => fn (User $admin, array $args) => $this->connectSource($admin, $args),
            ],
            'sync_product_api_sources' => [
                'description' => 'Pull products again from one connected API (source_id) or from all of them (Products → Sync). Each sync adds new products, updates names/prices that changed, and deletes the products that API no longer lists; manual products are untouched.',
                'schema'      => $schema(['source_id' => $int('One source, from get_product_settings. Omit to sync every source.')]),
                'handler'     => fn (User $admin, array $args) => $this->syncSources($admin, $args),
            ],
            'disconnect_product_api_source' => [
                'description' => 'Disconnect a product API. Its products are kept as manual entries and stop updating.',
                'schema'      => $schema(['source_id' => $int('From get_product_settings.')], ['source_id']),
                'handler'     => fn (User $admin, array $args) => $this->disconnectSource($admin, $args),
            ],
            'update_product_variable_defaults' => [
                'description' => 'Set what {{product_name:id}}, {{product_price:id}} and {{product_sku:id}} print when the product no longer exists (Product Settings → Follow-up Variable Defaults). Send only the fields to change; null or "" falls back to "-".',
                'schema'      => $schema([
                    'default_name'  => $null('string', 'Printed for a missing product\'s name (max 255).'),
                    'default_price' => $null('string', 'Printed for a missing product\'s price (max 50).'),
                    'default_sku'   => $null('string', 'Printed for a missing product\'s SKU (max 100).'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->updateDefaults($admin, $args),
            ],
        ];
    }

    // --- Categories (sidebar: Product List → Category)

    private function listCategories(User $admin, array $args): array
    {
        [$limit, $page] = $this->paging($args);
        $search         = $this->text($args['search'] ?? null);

        $query = Category::with(['creator:id,name', 'apiSource:id,name'])
            ->select('categories.*')
            ->addSelect(['products_count' => Product::selectRaw('COUNT(*)')->whereColumn('products.category_id', 'categories.id')])
            ->where('admin_id', $this->adminIdOf($admin))
            ->when($search !== null, fn ($q) => $q->where('name', 'like', $this->like($search)));

        $total = (clone $query)->count();
        $rows  = $query->latest()->orderByDesc('id')->forPage($page, $limit)->get();

        return $this->page($total, $page, $limit) + [
            'categories' => $rows->map(fn (Category $c) => $this->categoryRow($c))->values(),
        ];
    }

    private function createCategory(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $name    = $this->text($args['name'] ?? null);

        $this->run($admin, 'create product categories', fn () => app(CategoryController::class)->store(
            Request::create('/category', 'POST', ['name' => $name])
        ));

        $category = Category::where('admin_id', $adminId)->where('name', $name)->latest('id')->first()
            ?? throw new McpToolException('The category was saved but could not be reloaded. Use list_product_categories.');

        return ['category' => $this->categoryRow($this->withCount($category))];
    }

    private function updateCategory(User $admin, array $args): array
    {
        $category = $this->ownedCategory($this->adminIdOf($admin), $args['category_id'] ?? null);
        $previous = $category->name;
        $name     = $this->text($args['name'] ?? null);

        $this->run($admin, 'edit product categories', fn () => app(CategoryController::class)->update(
            Request::create("/category/{$category->id}", 'PUT', ['name' => $name]),
            $category
        ));

        return ['category' => $this->categoryRow($this->withCount($category->fresh())), 'previous_name' => $previous];
    }

    private function deleteCategory(User $admin, array $args): array
    {
        $category = $this->ownedCategory($this->adminIdOf($admin), $args['category_id'] ?? null);
        $products = Product::where('category_id', $category->id)->count();

        if ($products > 0 && ($args['confirm'] ?? false) !== true) {
            throw new McpToolException("Category {$category->id} (\"{$category->name}\") holds {$products} product(s), which are deleted with it. Pass confirm: true to go ahead, or move them first with update_product.");
        }

        $this->run($admin, 'delete product categories', fn () => app(CategoryController::class)->destroy($category));

        return ['deleted_category_id' => $category->id, 'name' => $category->name, 'products_deleted' => $products];
    }

    // --- Products (sidebar: Product List → Products)

    private function listProducts(User $admin, array $args): array
    {
        $adminId        = $this->adminIdOf($admin);
        [$limit, $page] = $this->paging($args);
        $search         = $this->text($args['search'] ?? null);
        $origin         = $args['origin'] ?? null;

        if ($origin !== null && !in_array($origin, ['manual', 'synced'], true)) {
            throw new McpToolException('origin must be manual or synced.');
        }
        if (!empty($args['category_id'])) {
            $this->ownedCategory($adminId, $args['category_id']);
        }
        if (!empty($args['api_source_id'])) {
            $this->ownedSource($adminId, $args['api_source_id'], 'api_source_id');
        }

        $query = Product::with(['category:id,name', 'apiSource:id,name', 'creator:id,name'])
            ->where('admin_id', $adminId)
            ->when(!empty($args['category_id']), fn ($q) => $q->where('category_id', (int) $args['category_id']))
            ->when(!empty($args['api_source_id']), fn ($q) => $q->where('product_api_source_id', (int) $args['api_source_id'])->whereNotNull('external_id'))
            ->when($search !== null, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like($search))->orWhere('sku', 'like', $this->like($search))))
            // Mirrors Product::isSynced(): a sync owns a row only while it has both.
            ->when($origin === 'synced', fn ($q) => $q->whereNotNull('product_api_source_id')->whereNotNull('external_id'))
            ->when($origin === 'manual', fn ($q) => $q->where(fn ($w) => $w->whereNull('product_api_source_id')->orWhereNull('external_id')));

        $total = (clone $query)->count();
        $rows  = $query->latest()->orderByDesc('id')->forPage($page, $limit)->get();

        return $this->page($total, $page, $limit) + [
            'products' => $rows->map(fn (Product $p) => $this->productRow($p))->values(),
        ];
    }

    private function getProduct(User $admin, array $args): array
    {
        return ['product' => $this->productDetail($this->ownedProduct($this->adminIdOf($admin), $args['product_id'] ?? null))];
    }

    private function createProduct(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $this->ownedCategory($adminId, $args['category_id'] ?? null);

        $payload = $this->productPayload(array_fill_keys(self::PRODUCT_FIELDS, null), $args);
        $lastId  = (int) Product::where('admin_id', $adminId)->max('id');

        $this->run($admin, 'create products', fn () => app(ProductController::class)->store(
            $this->productRequest('POST', $payload, null)
        ));

        // The controller redirects without the new id; it is this tenant's newest
        // row of that name created after the call started.
        $product = Product::where('admin_id', $adminId)->where('id', '>', $lastId)
            ->where('name', $payload['name'])->latest('id')->first()
            ?? throw new McpToolException('The product was saved but could not be reloaded. Use list_products.');

        return ['product' => $this->productDetail($product)];
    }

    /**
     * The edit form always posts every field, so the stored values fill in
     * whatever the caller left out — a partial update never clears a field.
     */
    private function updateProduct(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $product = $this->ownedProduct($adminId, $args['product_id'] ?? null);

        if (!array_intersect_key($args, array_flip(self::PRODUCT_FIELDS))) {
            throw new McpToolException('Nothing to update — pass at least one of: ' . implode(', ', self::PRODUCT_FIELDS) . '.');
        }
        if (array_key_exists('category_id', $args)) {
            $this->ownedCategory($adminId, $args['category_id']);
        }

        $current = $product->only(self::PRODUCT_FIELDS);
        $payload = $this->productPayload($current, $args);

        $this->run($admin, 'edit products', fn () => app(ProductController::class)->update(
            $this->productRequest('PUT', $payload, $product),
            $product
        ));

        $fresh = $product->fresh();
        $out   = ['product' => $this->productDetail($fresh)];

        if ($fresh->isSynced() && $fresh->apiSource) {
            $out['warning'] = "This product is synced from \"{$fresh->apiSource->name}\": the next sync overwrites its name, category and sale price with the API's values.";
        }

        return $out;
    }

    private function deleteProduct(User $admin, array $args): array
    {
        $product = $this->ownedProduct($this->adminIdOf($admin), $args['product_id'] ?? null);
        $synced  = $product->isSynced() ? $product->apiSource : null;

        $this->run($admin, 'delete products', fn () => app(ProductController::class)->destroy($product));

        return ['deleted_product_id' => $product->id, 'name' => $product->name] + ($synced ? [
            'warning' => "This product was synced from \"{$synced->name}\"; the next sync adds it back while that API still lists it. Disconnect the source to stop that.",
        ] : []);
    }

    // --- Product Settings modal (API sources + follow-up variable defaults)

    private function settings(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);

        return [
            'api_sources'       => $this->sources($adminId),
            'variable_defaults' => $this->defaultsRow($adminId),
        ];
    }

    private function connectSource(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $name    = $this->text($args['name'] ?? null);
        $url     = $this->text($args['url'] ?? null);

        $flash = $this->run($admin, 'connect product APIs', fn () => app(ProductApiSourceController::class)->store(
            Request::create('/product/api-sources', 'POST', ['name' => $name, 'url' => $url])
        ));

        if ($flash['error'] !== null) {
            $existing = ProductApiSource::where('admin_id', $adminId)->where('url', $url)->first();
            throw new McpToolException($this->scrub($flash['error'], $adminId, $url)
                . ($existing ? " It is source {$existing->id}; use sync_product_api_sources to pull it again." : ''));
        }

        $source = ProductApiSource::where('admin_id', $adminId)->where('url', $url)->withCount('products')->first()
            ?? throw new McpToolException('The API source was saved but could not be reloaded. Use get_product_settings.');

        return ['message' => $this->scrub((string) $flash['success'], $adminId), 'api_source' => $this->sourceRow($source)];
    }

    private function syncSources(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);

        if (!empty($args['source_id'])) {
            $source = $this->ownedSource($adminId, $args['source_id']);
            $flash  = $this->run($admin, 'sync product APIs', fn () => app(ProductApiSourceController::class)->sync($source));

            if ($flash['error'] !== null) {
                throw new McpToolException($this->scrub($flash['error'], $adminId));
            }

            return [
                'message'     => $this->scrub((string) $flash['success'], $adminId),
                'api_sources' => $this->sources($adminId, $source->id),
            ];
        }

        $flash = $this->run($admin, 'sync product APIs', fn () => app(ProductApiSourceController::class)->syncAll());

        // syncAll reports a partial run as success + error; only an outright
        // refusal (nothing connected) comes back as an error alone.
        if ($flash['success'] === null) {
            throw new McpToolException($this->scrub((string) $flash['error'], $adminId) . ' Use connect_product_api_source.');
        }

        return [
            'message'     => $this->scrub($flash['success'], $adminId),
            'failed'      => $flash['error'] !== null ? $this->scrub($flash['error'], $adminId) : null,
            'api_sources' => $this->sources($adminId),
        ];
    }

    private function disconnectSource(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $source  = $this->ownedSource($adminId, $args['source_id'] ?? null);
        $kept    = $source->products()->count();

        $this->run($admin, 'disconnect product APIs', fn () => app(ProductApiSourceController::class)->destroy($source));

        return ['disconnected_source_id' => $source->id, 'name' => $source->name, 'products_kept_as_manual' => $kept];
    }

    /** Only the fields sent are posted, so the controller leaves the others as they were. */
    private function updateDefaults(User $admin, array $args): array
    {
        $payload = [];
        foreach (self::DEFAULT_FIELDS as $field) {
            if (array_key_exists($field, $args)) {
                $value           = $args[$field];
                $payload[$field] = $this->text(is_int($value) || is_float($value) ? (string) $value : $value);
            }
        }

        if (!$payload) {
            throw new McpToolException('Nothing to update — pass at least one of: ' . implode(', ', self::DEFAULT_FIELDS) . '.');
        }

        $this->run($admin, 'edit product settings', fn () => app(ProductVariableDefaultController::class)->update(
            Request::create('/product/variable-defaults', 'POST', $payload)
        ));

        return ['variable_defaults' => $this->defaultsRow($this->adminIdOf($admin))];
    }

    // --- Shared

    /**
     * Run a web controller action as the admin and return the flash messages
     * its redirect carries. The redirector gets a throwaway session for the
     * call, so a message left by an earlier call is never read as this one's.
     *
     * @return array{success: ?string, error: ?string}
     */
    private function run(User $admin, string $what, Closure $action): array
    {
        $redirector = app('redirect');
        $session    = new Store('mcp', new ArraySessionHandler(1));
        $redirector->setSession($session);

        try {
            $this->actingAs($admin, $action);
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 403) {
                throw new McpToolException("The tenant admin account does not have permission to {$what}.");
            }
            throw $e;
        } finally {
            $redirector->setSession(app('session.store'));
        }

        return ['success' => $session->get('success'), 'error' => $session->get('error')];
    }

    /**
     * The product form request, as the router would hand it over: its SKU
     * uniqueness check ignores the product being edited via the bound route.
     */
    private function productRequest(string $method, array $payload, ?Product $product): ProductRequest
    {
        $request = ProductRequest::create($product ? "/product/{$product->id}" : '/product', $method, $payload);

        if ($product) {
            $route = (new Route([$method], 'product/{product}', []))->bind($request);
            $route->setParameter('product', $product);
            $request->setRouteResolver(fn () => $route);
        }

        $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        return $request;
    }

    /**
     * Merge the caller's fields over $base the way the web middleware would
     * read the form (trimmed, "" as null), and reject what the columns cannot
     * hold — ProductRequest has no bound for those, so they would otherwise
     * surface as a database error.
     */
    private function productPayload(array $base, array $args): array
    {
        $payload = $base;
        foreach (self::PRODUCT_FIELDS as $field) {
            if (!array_key_exists($field, $args)) {
                continue;
            }
            $value           = $args[$field];
            $payload[$field] = is_string($value) ? $this->text($value) : $value;
        }

        if (is_string($payload['sku']) && mb_strlen($payload['sku']) > 255) {
            throw new McpToolException('sku must be 255 characters or fewer.');
        }
        if (is_string($payload['description']) && strlen($payload['description']) > 65535) {
            throw new McpToolException('description must be 65,535 bytes or fewer.');
        }
        foreach (['mrp', 'sale_price'] as $field) {
            if (is_numeric($payload[$field]) && abs((float) $payload[$field]) > self::MAX_PRICE) {
                throw new McpToolException("{$field} must be at most 99,999,999.99.");
            }
        }

        return $payload;
    }

    private function sources(int $adminId, ?int $onlyId = null): array
    {
        return ProductApiSource::where('admin_id', $adminId)
            ->when($onlyId, fn ($q) => $q->whereKey($onlyId))
            ->withCount('products')->orderBy('name')->get()
            ->map(fn (ProductApiSource $s) => $this->sourceRow($s))->values()->all();
    }

    private function sourceRow(ProductApiSource $source): array
    {
        return [
            'id'               => $source->id,
            'name'             => $source->name,
            'host'             => $source->host,
            'url_masked'       => $this->mask($source->url),
            'products'         => (int) ($source->products_count ?? $source->products()->count()),
            'last_synced_at'   => $source->last_synced_at?->format('Y-m-d H:i:s'),
            'last_sync_result' => $source->last_sync_result !== null
                ? $this->scrub($source->last_sync_result, (int) $source->admin_id) : null,
            'created_at'       => $source->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function defaultsRow(int $adminId): array
    {
        // Read the row itself, not ProductVariableDefault::forAdmin(), whose
        // per-process cache may predate this call.
        $row = ProductVariableDefault::firstWhere('admin_id', $adminId);

        $values = $prints = [];
        foreach (self::DEFAULT_FIELDS as $field) {
            $value          = $row?->{$field};
            $values[$field] = $value;
            // What the follow-up actually shows, e.g. prints.product_name.
            $prints[str_replace('default_', 'product_', $field)] = $value !== null && $value !== ''
                ? $value : ProductVariableDefault::MISSING;
        }

        return $values + ['prints' => $prints];
    }

    /** Host plus the URL's last 4 characters: enough to tell sources apart, never the key. */
    private function mask(string $url): string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
        $host   = parse_url($url, PHP_URL_HOST) ?: '';

        return "{$scheme}://{$host}/***" . mb_substr($url, -4);
    }

    /** Swap any of the tenant's full API URLs (and $extra) for their masked form. */
    private function scrub(string $text, int $adminId, ?string $extra = null): string
    {
        $urls = ProductApiSource::where('admin_id', $adminId)->pluck('url')->push($extra)->filter()->unique();

        foreach ($urls as $url) {
            $text = str_replace($url, $this->mask($url), $text);
        }

        return $text;
    }

    private function categoryRow(Category $category): array
    {
        return [
            'id'          => $category->id,
            'name'        => $category->name,
            'products'    => (int) $category->products_count,
            'synced_from' => $category->product_api_source_id && $category->apiSource
                ? ['id' => $category->apiSource->id, 'name' => $category->apiSource->name] : null,
            'created_by'  => $category->creator?->name,
            'created_at'  => $category->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function withCount(Category $category): Category
    {
        $category->products_count = Product::where('category_id', $category->id)->count();

        return $category;
    }

    private function productRow(Product $product): array
    {
        $synced = $product->isSynced();

        return [
            'id'          => $product->id,
            'sku'         => $product->sku,
            'name'        => $product->name,
            'description' => $product->description,
            'mrp'         => $product->mrp,
            'sale_price'  => $product->sale_price,
            'category'    => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
            'synced'      => $synced,
            'api_source'  => $synced && $product->apiSource ? ['id' => $product->apiSource->id, 'name' => $product->apiSource->name] : null,
            'synced_at'   => $synced ? $product->synced_at?->format('Y-m-d H:i:s') : null,
            'created_by'  => $product->creator?->name,
            'created_at'  => $product->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function productDetail(Product $product): array
    {
        $product->loadMissing(['category:id,name', 'apiSource:id,name', 'creator:id,name']);

        return $this->productRow($product) + [
            'template_tags' => [
                'name'  => "{{product_name:{$product->id}}}",
                'price' => "{{product_price:{$product->id}}}",
                'sku'   => "{{product_sku:{$product->id}}}",
            ],
        ];
    }

    private function ownedCategory(int $adminId, mixed $id): Category
    {
        if (empty($id)) {
            throw new McpToolException('category_id is required. Use list_product_categories.');
        }

        return Category::with(['creator:id,name', 'apiSource:id,name'])->where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("Product category {$id} was not found for this tenant. Use list_product_categories.");
    }

    private function ownedProduct(int $adminId, mixed $id): Product
    {
        if (empty($id)) {
            throw new McpToolException('product_id is required. Use list_products.');
        }

        return Product::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("Product {$id} was not found for this tenant. Use list_products.");
    }

    private function ownedSource(int $adminId, mixed $id, string $field = 'source_id'): ProductApiSource
    {
        if (empty($id)) {
            throw new McpToolException("{$field} is required. Use get_product_settings.");
        }

        return ProductApiSource::where('admin_id', $adminId)->find((int) $id)
            ?? throw new McpToolException("Product API source {$id} was not found for this tenant. Use get_product_settings.");
    }

    /** @return array{0: int, 1: int} */
    private function paging(array $args): array
    {
        return [
            max(1, min(self::MAX_LIMIT, (int) ($args['limit'] ?? self::DEFAULT_LIMIT))),
            max(1, (int) ($args['page'] ?? 1)),
        ];
    }

    private function page(int $total, int $page, int $limit): array
    {
        return ['total' => $total, 'page' => $page, 'limit' => $limit, 'has_more' => $page * $limit < $total];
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

    private function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }
}
