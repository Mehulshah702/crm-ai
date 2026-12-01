<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationRead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Full "View all notifications" page. */
    public function index(Request $request)
    {
        $this->authorizeView();
        $user = $request->user();

        $notifications = Notification::visibleTo($user)
            ->with(['lead:id,pipeline_id', 'reads' => fn ($q) => $q->where('user_id', $user->id)])
            ->latest()
            ->paginate(30);

        return view('admin.notifications.index', compact('notifications'));
    }

    /** JSON feed for the navbar bell (polled ~every 25s). */
    public function feed(Request $request): JsonResponse
    {
        $this->authorizeView();
        $user = $request->user();

        $notifications = Notification::visibleTo($user)
            ->with(['lead:id,pipeline_id', 'reads' => fn ($q) => $q->where('user_id', $user->id)])
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (Notification $n) => $this->present($n));

        $unreadCount = Notification::visibleTo($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->count();

        return response()->json([
            'success'      => true,
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    /**
     * Lead ids that have at least one unread WhatsApp notification for the
     * current user. Drives the live card highlight on the pipeline board — same
     * "unread" definition and visibility rules as {@see self::feed()}.
     */
    public function whatsappUnreadLeads(Request $request): JsonResponse
    {
        $this->authorizeView();
        $user = $request->user();

        $leadIds = Notification::visibleTo($user)
            ->where('channel', 'whatsapp')
            ->whereNotNull('lead_id')
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->distinct()
            ->pluck('lead_id')
            ->all();

        return response()->json(['success' => true, 'lead_ids' => $leadIds]);
    }

    /** Lead ids with an unread SMS reply (Messenger tab): the board lights those cards, as it does for WhatsApp. */
    public function smsUnreadLeads(Request $request): JsonResponse
    {
        $this->authorizeView();
        $user = $request->user();

        $leadIds = Notification::visibleTo($user)
            ->where('channel', 'sms')
            ->whereNotNull('lead_id')
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->distinct()
            ->pluck('lead_id')
            ->all();

        return response()->json(['success' => true, 'lead_ids' => $leadIds]);
    }

    /** Mark one notification read for the current user. */
    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $this->authorizeView();
        $user = $request->user();

        // Enforce visibility — route binding alone does not scope to the tenant.
        $visible = Notification::visibleTo($user)->whereKey($notification->id)->exists();
        if (!$visible) {
            abort(403);
        }

        NotificationRead::updateOrCreate(
            ['notification_id' => $notification->id, 'user_id' => $user->id],
            ['read_at' => now()]
        );

        return response()->json(['success' => true]);
    }

    /** Mark every currently-visible unread notification read for this user. */
    public function markAllRead(Request $request): JsonResponse
    {
        $this->authorizeView();
        $user = $request->user();
        $now  = now();

        $ids = Notification::visibleTo($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->pluck('id');

        $rows = $ids->map(fn ($id) => [
            'notification_id' => $id,
            'user_id'         => $user->id,
            'read_at'         => $now,
            'created_at'      => $now,
            'updated_at'      => $now,
        ])->all();

        if (!empty($rows)) {
            NotificationRead::insert($rows);
        }

        return response()->json(['success' => true, 'marked' => count($rows)]);
    }

    /** Shape a notification for the frontend, including its click-through URL. */
    private function present(Notification $n): array
    {
        return [
            'id'       => $n->id,
            'channel'  => $n->channel,
            'type'     => $n->type,
            'title'    => $n->title,
            'body'     => $n->body,
            'url'      => $n->deepLinkUrl(),
            'is_read'  => $n->reads->isNotEmpty(),
            'time_ago' => optional($n->created_at)->diffForHumans(),
        ];
    }

    /**
     * The tenant admin always has access; anyone else needs `notification.view`.
     */
    private function authorizeView(): void
    {
        $user = auth()->user();
        $isTenantAdmin = ($user->id === ($user->admin_id ?? $user->id));

        if (!$isTenantAdmin && !$user->can('notification.view')) {
            abort(403);
        }
    }
}
