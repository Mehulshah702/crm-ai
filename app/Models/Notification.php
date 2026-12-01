<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A single in-app notification shown in the navbar bell. Channel-agnostic:
 * WhatsApp replies are the first producer, but SMS/email/etc. share this table
 * and only vary by `channel`/`type`. Read state is tracked per-user in
 * `notification_reads` (see {@see NotificationRead}) so one viewer marking it
 * read never clears it for another.
 */
class Notification extends Model
{
    use HasFactory;

    protected $table = 'app_notifications';

    /**
     * Maps a channel to the lead-panel tab its click-through opens. New channels
     * only add a line here (and, for SMS/email, a matching inbound producer).
     */
    public const CHANNEL_TAB = [
        'whatsapp' => 'whatsapp',
        'sms'      => 'sms',   // the lead panel's Messenger tab (Setu-SMS)
        // 'email' => 'notes',
    ];

    protected $fillable = [
        'admin_id',
        'channel',
        'type',
        'lead_id',
        'contact_id',
        'title',
        'body',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function reads()
    {
        return $this->hasMany(NotificationRead::class);
    }

    /**
     * The click-through URL — deep-links to the lead panel with the right
     * channel tab open. Null when there's no lead to open (e.g. an unattributed
     * reply) or the channel has no tab mapping.
     */
    public function deepLinkUrl(): ?string
    {
        if (! empty($this->meta['url'])) {
            return $this->meta['url'];
        }
        $tab = self::CHANNEL_TAB[$this->channel] ?? null;
        if (!$this->lead_id || !$tab) {
            return null;
        }

        $pipelineId = $this->lead?->pipeline_id;
        if (!$pipelineId) {
            return null;
        }

        return route('admin.pipelines.index', [
            'pipeline_id' => $pipelineId,
            'lead_id'     => $this->lead_id,
            'open_tab'    => $tab,
        ]);
    }

    /**
     * Restrict to the notifications a given user is allowed to see. Mirrors
     * {@see Lead::scopeVisibleTo}: everything is tenant-scoped by admin_id;
     * the tenant admin and privileged roles see all, while a regular user only
     * sees notifications for leads that are visible to them. (Access to the
     * feature at all is gated separately by the `notification.view` permission.)
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        $adminId = $user->admin_id ?? $user->id;
        $query->where('admin_id', $adminId);

        // Setu Pro: a notification addressed to named people shows only to them.
        $query->where(fn ($q) => $q->whereNull('meta->notify_user_ids')->orWhereJsonLength('meta->notify_user_ids', 0)->orWhereJsonContains('meta->notify_user_ids', (int) $user->id));

        $isTenantAdmin = ($user->id === $adminId);
        $hasPrivilegedRole = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole(['Super Admin', 'Admin', 'Manager'])
            : false;

        if ($isTenantAdmin || $hasPrivilegedRole) {
            return $query;
        }

        // Regular users: only notifications tied to a lead they can see. Rows
        // with no lead (unattributed replies) stay admin-only.
        return $query->where(fn ($q) => $q->whereIn('lead_id', Lead::visibleTo($user)->select('id'))
            ->orWhereJsonContains('meta->notify_user_ids', (int) $user->id));
    }
}
