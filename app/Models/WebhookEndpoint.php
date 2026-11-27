<?php

namespace App\Models;

use App\Support\WebhookEventCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WebhookEndpoint extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'admin_id',
        'created_by',
        'name',
        'url',
        'secret',
        'events',
        'description',
        'is_active',
        'consecutive_failures',
        'disabled_reason',
        'last_delivery_at',
        'last_success_at',
        'last_failure_at',
        // webhooks v2 (bulk gate); the defaults keep the legacy behaviour
        'api_version',
        'delivery_mode',
        'batch_interval_seconds',
        'batch_max',
        'bulk_events',
        'signature_scheme',
    ];

    protected $casts = [
        'secret' => 'encrypted',   // stored encrypted with APP_KEY
        'events' => 'array',
        'is_active' => 'boolean',
        'last_delivery_at' => 'datetime',
        'last_success_at' => 'datetime',
        'last_failure_at' => 'datetime',
        'api_version' => 'integer',
        'batch_interval_seconds' => 'integer',
        'batch_max' => 'integer',
    ];

    protected $hidden = ['secret'];

    protected static function booted(): void
    {
        // The dispatcher caches each company's endpoint list; any change
        // to an endpoint clears that company's cache.
        $forget = function (self $endpoint) {
            Cache::forget(self::cacheKey($endpoint->admin_id));
            Cache::forget(self::v2CacheKey($endpoint->admin_id));
        };

        static::saved($forget);
        static::deleted($forget);
        static::restored($forget);
    }

    public static function cacheKey(int $adminId): string
    {
        return "webhooks:endpoints:{$adminId}";
    }

    /** Cache of the company's active webhooks v2 endpoints (App\BulkGate\Webhooks\V2FanOut). */
    public static function v2CacheKey(int $adminId): string
    {
        return "webhooks:v2endpoints:{$adminId}";
    }

    public function isV2(): bool
    {
        return (int) ($this->api_version ?? 1) === 2;
    }

    public static function generateSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Endpoints of the logged-in user's company only. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('admin_id', $user->admin_id ?? $user->id);
    }

    public function listensTo(string $event): bool
    {
        $events = $this->events ?? [];

        return in_array('*', $events, true) || in_array($event, $events, true);
    }

    /** Labels for the list page, e.g. "All events" or "Lead created, Lead stage changed". */
    public function eventsSummary(): string
    {
        $events = $this->events ?? [];

        if (in_array('*', $events, true)) {
            return 'All events';
        }

        return collect($events)->map(fn ($e) => WebhookEventCatalogue::label($e))->implode(', ');
    }

    public function recordSuccess(): void
    {
        $this->forceFill([
            'consecutive_failures' => 0,
            'last_delivery_at' => now(),
            'last_success_at' => now(),
        ])->saveQuietly();
    }

    /**
     * Called once per event that failed every attempt (not once per attempt).
     * Too many in a row switches the endpoint off so a dead URL does not
     * keep filling the queue.
     */
    public function recordFailure(string $reason): void
    {
        $failures = $this->consecutive_failures + 1;
        $limit = (int) config('webhooks.disable_after_failures', 25);

        $this->forceFill([
            'consecutive_failures' => $failures,
            'last_delivery_at' => now(),
            'last_failure_at' => now(),
        ]);

        if ($limit > 0 && $failures >= $limit) {
            $this->is_active = false;
            $this->disabled_reason = "Switched off automatically after {$failures} failed events in a row. Last error: "
                .Str::limit($reason, 150);
        }

        // save() (not quietly) so the cached endpoint list is refreshed when
        // the endpoint is switched off.
        $this->save();
    }
}
