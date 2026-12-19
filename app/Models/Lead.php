<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use App\Events\LeadPriorityChanged;
use App\Services\SmsService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use HasFactory, SoftDeletes;

    public const PRIORITIES = ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'];

    /** Global scope that hides Data Source leads (leads in a mirror pipeline). */
    public const DATASOURCE_SCOPE = 'datasource';

    protected static function booted(): void
    {
        // Data Source leads live in hidden mirror pipelines and only show on
        // the Data Source page. Use withoutGlobalScope(Lead::DATASOURCE_SCOPE)
        // to include them.
        static::addGlobalScope(self::DATASOURCE_SCOPE, function (Builder $query) {
            $table = $query->getModel()->getTable();
            $query->whereNotIn($table . '.pipeline_id', function ($q) {
                $q->select('id')->from('pipelines')->whereNotNull('datasource_pipeline_id');
            });
        });

        // One lead per person per project: refuse a lead whose mobile number or
        // email already belongs to a lead in any pipeline of the project.
        static::creating(function (Lead $lead) {
            \App\Services\LeadDuplicateGuard::assertUnique($lead);
        });

        // A Data Source lead moved to another Data Source stage from the lead
        // panel: keep the contact's Data Source stage in step.
        static::updated(function (Lead $lead) {
            if ($lead->wasChanged('stage_id')) {
                \App\Services\DataSourceLeads::syncContactStage($lead);
            }
        });

        // A deleted lead stays deleted: its contact does not fall back onto the
        // Data Source board to be opened or converted again as a new lead.
        static::deleted(function (Lead $lead) {
            \App\Services\DataSourceLeads::leadDeleted($lead);
        });

        // Owner rule 19 Dec 2026: a lead coming into a pipeline (new, or from the Data Source) gets a "First call" card.
        static::created(function (Lead $lead) {
            try {
                \App\Services\FirstCallCard::onCreated($lead);
            } catch (\Throwable $e) {
                report($e);                                   // never block creating a lead
            }
        });
        static::updated(function (Lead $lead) {
            if ($lead->wasChanged('stage_id')) {
                try {
                    \App\Services\FirstCallCard::onStageChanged($lead, $lead->getOriginal('stage_id') ? (int) $lead->getOriginal('stage_id') : null);
                } catch (\Throwable $e) {
                    report($e);                               // never block a stage change
                }
            }
        });
    }

    /** Route-model binding finds Data Source leads too, so every /leads/{lead}/… endpoint works for them. */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()
            ->withoutGlobalScope(self::DATASOURCE_SCOPE)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    /**
     * Data Source leads are the company's shared raw data: everyone who may open the
     * Data Source page (datasource.view) may open them, whoever opened them first.
     */
    public function openableAsDatasourceBy(?User $user): bool
    {
        return $user
            && (int) $this->admin_id === (int) ($user->admin_id ?? $user->id)
            && $user->can('datasource.view')
            && $this->isDatasource();
    }

    /** True when the lead sits in a Data Source mirror pipeline. */
    public function isDatasource(): bool
    {
        return (bool) Pipeline::withoutGlobalScope(Pipeline::DATASOURCE_SCOPE)
            ->whereKey($this->pipeline_id)
            ->whereNotNull('datasource_pipeline_id')
            ->exists();
    }

    protected $fillable = [
        'contact_id',
        'source_id',
        'title',
        'assigned_to',
        'pipeline_id',
        'stage_id',
        'status',
        'value',
        'priority',
        'admin_id',
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'ai_changed_at' => 'datetime',
    ];

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class)->withoutGlobalScope(Pipeline::DATASOURCE_SCOPE);
    }

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'stage_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function orders()
    {
        return $this->hasMany(LeadOrder::class);
    }

    public function followups()
    {
        return $this->hasMany(Followup::class, 'lead_id');
    }

    public function shiftPriority(string $direction): bool
    {
        $priorities = self::PRIORITIES;
        $currentIndex = array_search($this->priority, $priorities);

        if ($currentIndex === false) {
            return false;
        }

        $newIndex = ($direction === 'up') ? $currentIndex - 1 : $currentIndex + 1;

        if (isset($priorities[$newIndex])) {
            $oldPriority = $this->priority;
            $updated = $this->update(['priority' => $priorities[$newIndex]]);

            if ($updated) {
                event(new LeadPriorityChanged($this, $oldPriority));
            }

            return $updated;
        }

        return false;
    }

    /**
     * The shareable link for this lead: the workspace owner's website with
     * the contact's details as query params, e.g.
     * https://example.com/setucrm?phone=919876543210&email=a%40b.com&name=Asha%20Rao
     *
     * Every param is always sent; a missing value goes out empty (`email=`)
     * rather than being dropped, so the receiving page sees the same keys
     * every time. Null when the owner has not set a domain on their profile.
     */
    public function shareLink(): ?string
    {
        $domain = User::whereKey($this->admin_id)->value('domain');

        if (!$domain) {
            return null;
        }

        $contact = $this->contact;
        $phone   = $contact?->phones->first()?->phone;

        return $domain . '/setucrm?' . http_build_query([
            // Stored phones are mixed (+91…, bare 10 digits); send the canonical 91XXXXXXXXXX.
            'phone' => $phone ? app(SmsService::class)->normalizePhone($phone) : '',
            'email' => $contact?->emails->first()?->email ?? '',
            'name'  => $contact?->name ?? '',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Scope a query to only include leads visible to the given user.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        $adminId = $user->admin_id ?? $user->id;
        $query->where('admin_id', $adminId);

        $isTenantAdmin = ($user->id === $adminId);
        $hasPrivilegedRole = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole(['Super Admin', 'Admin', 'Manager'])
            : false;

        if ($isTenantAdmin || $hasPrivilegedRole) {
            return $query;
        }

        // v5 shared leads (App\SetuGroups): leads shared with this person, unless we are asking "without shares"
        $shared = class_exists(\App\SetuGroups\Services\Shares::class) && ! \App\SetuGroups\Services\Shares::$bypass
            ? \App\SetuGroups\Services\Shares::sharedLeadIds($user) : [];

        return $query->where(function ($q) use ($user, $shared) {
            $q->where('assigned_to', $user->id)
                ->orWhereHas('pipeline.responsibles', function ($rq) use ($user) {
                    $rq->where('responsible_id', $user->id);
                });
            if ($shared) {
                $q->orWhereIn($q->getModel()->getTable().'.id', $shared);
            }
            // Data Source leads: open to everyone with the Data Source permission (see openableAsDatasourceBy).
            if (method_exists($user, 'can') && $user->can('datasource.view')) {
                $adminId = $user->admin_id ?? $user->id;
                $q->orWhereIn($q->getModel()->getTable().'.pipeline_id', function ($s) use ($adminId) {
                    $s->select('id')->from('pipelines')->where('admin_id', $adminId)->whereNotNull('datasource_pipeline_id');
                });
            }
        });
    }
}
