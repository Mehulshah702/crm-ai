<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductApiSource;
use App\Services\ProductApiSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Connect a remote catalogue to the product list and pull from it.
 *
 * Products can still be added by hand; a sync only ever touches the rows it
 * created itself (see ProductApiSyncService).
 */
class ProductApiSourceController extends Controller
{
    public function __construct(private ProductApiSyncService $syncService)
    {
    }

    private function adminId(): int
    {
        return auth()->user()->admin_id ?? auth()->id();
    }

    /**
     * Save an endpoint and pull from it straight away.
     *
     * A source that cannot be read is not kept — otherwise the list fills up
     * with URLs that silently do nothing.
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'url'  => 'required|url|max:1000',
        ]);

        $adminId = $this->adminId();

        $duplicate = ProductApiSource::where('admin_id', $adminId)
            ->where('url', $validated['url'])
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'That API URL is already connected.');
        }

        $source = ProductApiSource::create([
            'name'       => $validated['name'],
            'url'        => $validated['url'],
            'admin_id'   => $adminId,
            'created_by' => auth()->id(),
        ]);

        try {
            $result = $this->syncService->sync($source, auth()->id());
        } catch (RuntimeException $e) {
            $source->delete();

            return back()->with('error', 'API source not saved — ' . $e->getMessage());
        } catch (\Throwable $e) {
            $source->delete();
            Log::error('Product API sync failed on connect', [
                'url'   => $validated['url'],
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'API source not saved — the sync failed unexpectedly.');
        }

        return redirect()->route('admin.product.index')
            ->with('success', "\"{$source->name}\" connected. " . $this->syncService->summarize($result) . '.');
    }

    /** Pull one source. */
    public function sync(ProductApiSource $source)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403);
        }
        $this->authorizeSource($source);

        try {
            $result = $this->syncService->sync($source, auth()->id());
        } catch (RuntimeException $e) {
            $source->update(['last_sync_result' => 'Failed: ' . $e->getMessage()]);

            return back()->with('error', "\"{$source->name}\" sync failed — " . $e->getMessage());
        }

        return back()->with('success', "\"{$source->name}\" synced. " . $this->syncService->summarize($result) . '.');
    }

    /**
     * Pull every connected source, reporting each one's outcome.
     *
     * One bad endpoint does not stop the others — the failures are collected
     * and shown alongside whatever did go through.
     */
    public function syncAll()
    {
        if (! auth()->user()->can('product.create')) {
            abort(403);
        }

        $sources = ProductApiSource::where('admin_id', $this->adminId())->get();

        if ($sources->isEmpty()) {
            return back()->with('error', 'No product API is connected yet. Add one first.');
        }

        $totals = ['created' => 0, 'updated' => 0, 'deleted' => 0];
        $failed = [];

        foreach ($sources as $source) {
            try {
                $result = $this->syncService->sync($source, auth()->id());
                foreach (array_keys($totals) as $key) {
                    $totals[$key] += $result[$key];
                }
            } catch (RuntimeException $e) {
                $source->update(['last_sync_result' => 'Failed: ' . $e->getMessage()]);
                $failed[] = "{$source->name} ({$e->getMessage()})";
            }
        }

        $summary = $this->syncService->summarize($totals);

        if (! empty($failed)) {
            return back()
                ->with('success', 'Synced with issues. ' . $summary . '.')
                ->with('error', 'Failed: ' . implode('; ', $failed));
        }

        return back()->with('success', 'Products synced. ' . $summary . '.');
    }

    /**
     * Disconnect a source. Its products stay behind as ordinary manual rows —
     * removing a URL should not wipe a catalogue someone is working against.
     */
    public function destroy(ProductApiSource $source)
    {
        if (! auth()->user()->can('product.delete')) {
            abort(403);
        }
        $this->authorizeSource($source);

        $name = $source->name;
        $source->delete();

        return back()->with('success', "\"{$name}\" disconnected. Its products were kept and are now manual entries.");
    }

    private function authorizeSource(ProductApiSource $source): void
    {
        abort_if((int) $source->admin_id !== (int) $this->adminId(), 403);
    }
}
