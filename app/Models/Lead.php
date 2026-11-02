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

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class);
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
        });
    }
}
