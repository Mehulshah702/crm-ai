<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductApiSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pulls a remote catalogue into the local products table.
 *
 * The response is treated as the truth for the products it owns: rows it no
 * longer lists are removed, rows it changed are updated, new rows are created.
 * Only products carrying this source's id are touched — anything typed in by
 * hand is left alone.
 *
 * Expected payload (either shape):
 *   {"success": true, "data": [{id, name, slug, price, category_id}, ...]}
 *   [{id, name, slug, price, category_id}, ...]
 */
class ProductApiSyncService
{
    /** Where products arrive when the endpoint gives them no category. */
    private const FALLBACK_CATEGORY = 'Uncategorized';

    /** Resolved on first use so a clean catalogue never grows an empty bucket. */
    private ?int $fallbackCategoryId = null;

    /**
     * @return array{created:int, updated:int, deleted:int, unchanged:int, skipped:int}
     *
     * @throws RuntimeException when the endpoint is unreachable or malformed.
     */
    public function sync(ProductApiSource $source, ?int $userId = null): array
    {
        $items = $this->fetchItems($source->url);

        $result = DB::transaction(function () use ($source, $items, $userId) {
            return $this->apply($source, $items, $userId);
        });

        $source->update([
            'last_synced_at'   => now(),
            'last_sync_result' => $this->summarize($result),
        ]);

        return $result;
    }

    /** One-line recap of a sync run, for flash messages and the source list. */
    public function summarize(array $result): string
    {
        return sprintf(
            '%d added, %d updated, %d removed',
            $result['created'],
            $result['updated'],
            $result['deleted']
        );
    }

    /**
     * Call the endpoint and normalise it into a list keyed by remote id.
     *
     * @return array<int, array{external_id:int, name:string, slug:string, price:?float, external_category_id:?int}>
     */
    public function fetchItems(string $url): array
    {
        try {
            $response = Http::timeout(30)->acceptJson()->get($url);
        } catch (\Throwable $e) {
            Log::error('Product API fetch failed', ['url' => $url, 'error' => $e->getMessage()]);
            // Drop cURL's trailing doc link — the flash message has no room for it.
            $reason = trim(preg_replace('/\s*\(see https?:\/\/\S+\).*$/', '', $e->getMessage()));
            throw new RuntimeException('Could not reach the API: ' . $reason, 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('The API responded with HTTP ' . $response->status() . '.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('The API did not return valid JSON.');
        }

        if (array_key_exists('success', $payload) && ! $payload['success']) {
            throw new RuntimeException('The API reported a failure ("success" is false).');
        }

        if (isset($payload['data']) && is_array($payload['data'])) {
            $rows = $payload['data'];
        } elseif (array_is_list($payload)) {
            $rows = $payload;
        } else {
            throw new RuntimeException('The API response has no "data" array of products.');
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $externalId = isset($row['id']) ? (int) $row['id'] : 0;
            $name       = trim((string) ($row['name'] ?? ''));

            // A row with no id cannot be tracked across syncs, and a nameless
            // product has nothing to show in the list — skip both.
            if ($externalId <= 0 || $name === '') {
                continue;
            }

            // Keyed by remote id, so a duplicated row collapses instead of
            // breaking the (source, external_id) unique index.
            $items[$externalId] = [
                'external_id'          => $externalId,
                'name'                 => mb_substr($name, 0, 255),
                'slug'                 => mb_substr(trim((string) ($row['slug'] ?? '')), 0, 255),
                // Formatted the way decimal(10,2) reads back, so an unchanged
                // price compares equal and the row is not rewritten every run.
                'price'                => isset($row['price']) && is_numeric($row['price'])
                    ? number_format((float) $row['price'], 2, '.', '')
                    : null,
                'external_category_id' => isset($row['category_id']) && is_numeric($row['category_id'])
                    ? (int) $row['category_id']
                    : null,
            ];
        }

        if (empty($items)) {
            throw new RuntimeException('The API returned no usable products.');
        }

        return $items;
    }

    /**
     * Write the fetched set against what is already stored for this source.
     */
    private function apply(ProductApiSource $source, array $items, ?int $userId): array
    {
        $adminId   = (int) $source->admin_id;
        $createdBy = $userId ?? (int) $source->created_by;
        $now       = now();

        $categoryMap = $this->resolveCategories($source, $items, $createdBy);

        $existing = Product::where('product_api_source_id', $source->id)
            ->whereNotNull('external_id')
            ->get()
            ->keyBy('external_id');

        // SKUs are unique per admin. The remote slug is only borrowed when it
        // is free, so a sync can never fail on someone else's SKU.
        $takenSkus = Product::where('admin_id', $adminId)
            ->whereNotNull('sku')
            ->pluck('sku')
            ->flip();

        $created = $updated = 0;
        // Rows the API left alone still need their synced_at stamped; collected
        // here and written in one statement instead of a save() per product.
        $untouchedIds = [];

        foreach ($items as $item) {
            $categoryId = $item['external_category_id'] !== null
                ? ($categoryMap[$item['external_category_id']] ?? $this->fallbackCategoryId($adminId, $createdBy))
                : $this->fallbackCategoryId($adminId, $createdBy);

            $product = $existing->get($item['external_id']);

            if ($product) {
                $product->fill([
                    'name'        => $item['name'],
                    'category_id' => $categoryId,
                    'sale_price'  => $item['price'],
                ]);

                // MRP is the CRM's own field; only seed it while it is empty so a
                // margin entered here is not wiped by the next run.
                if ($product->mrp === null && $item['price'] !== null) {
                    $product->mrp = $item['price'];
                }

                if ($product->isDirty()) {
                    $product->synced_at = $now;
                    $product->save();
                    $updated++;
                } else {
                    $untouchedIds[] = $product->id;
                }

                continue;
            }

            $sku = $item['slug'] !== '' && ! $takenSkus->has($item['slug']) ? $item['slug'] : null;
            if ($sku !== null) {
                $takenSkus->put($sku, true);
            }

            Product::create([
                'category_id'           => $categoryId,
                'product_api_source_id' => $source->id,
                'external_id'           => $item['external_id'],
                'sku'                   => $sku,
                'name'                  => $item['name'],
                'description'           => null,
                'mrp'                   => $item['price'],
                'sale_price'            => $item['price'],
                'admin_id'              => $adminId,
                'created_by'            => $createdBy,
                'synced_at'             => $now,
            ]);

            $created++;
        }

        foreach (array_chunk($untouchedIds, 500) as $chunk) {
            Product::whereIn('id', $chunk)->update(['synced_at' => $now]);
        }

        // Gone upstream, so gone here. Scoped to this source's rows, which means
        // manually added products are never caught by the prune.
        $deleted = Product::where('product_api_source_id', $source->id)
            ->whereNotNull('external_id')
            ->whereNotIn('external_id', array_keys($items))
            ->delete();

        return [
            'created'   => $created,
            'updated'   => $updated,
            'deleted'   => $deleted,
            'unchanged' => count($untouchedIds),
            'skipped'   => 0,
        ];
    }

    /**
     * Map each remote category id to a local category id, creating what is missing.
     *
     * The endpoint publishes category ids but no names, so a new category is
     * created as "Category 43". Matching is by (source, remote id), so renaming
     * it here survives every later sync.
     *
     * @return array<int, int>
     */
    private function resolveCategories(ProductApiSource $source, array $items, int $createdBy): array
    {
        $adminId = (int) $source->admin_id;

        $externalIds = collect($items)
            ->pluck('external_category_id')
            ->filter(fn ($id) => $id !== null)
            ->unique()
            ->values();

        if ($externalIds->isEmpty()) {
            return [];
        }

        $known = Category::where('admin_id', $adminId)
            ->where('product_api_source_id', $source->id)
            ->whereIn('external_id', $externalIds)
            ->get()
            ->keyBy('external_id');

        $map = [];

        foreach ($externalIds as $externalId) {
            $category = $known->get($externalId) ?? Category::create([
                'name'                  => 'Category ' . $externalId,
                'admin_id'              => $adminId,
                'product_api_source_id' => $source->id,
                'external_id'           => $externalId,
                'created_by'            => $createdBy,
            ]);

            $map[$externalId] = $category->id;
        }

        return $map;
    }

    /** The shared bucket for products the endpoint sends without a category. */
    private function fallbackCategoryId(int $adminId, int $createdBy): int
    {
        return $this->fallbackCategoryId ??= Category::firstOrCreate(
            ['admin_id' => $adminId, 'name' => self::FALLBACK_CATEGORY],
            ['created_by' => $createdBy]
        )->id;
    }
}
