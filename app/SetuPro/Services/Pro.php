<?php

namespace App\SetuPro\Services;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Small shared helpers: company scope, roles, names, phone keys, notifications. */
class Pro
{
    public static function adminId(?User $u = null): int
    {
        $u = $u ?: auth()->user();

        return (int) ($u->admin_id ?? $u->id);
    }

    /** Company admin or a privileged role: sees every lead (mirrors Lead::scopeVisibleTo). */
    public static function isManager(?User $u = null): bool
    {
        $u = $u ?: auth()->user();
        if (! $u) {
            return false;
        }

        return (int) $u->id === self::adminId($u) || (method_exists($u, 'hasAnyRole') && $u->hasAnyRole(['Super Admin', 'Admin', 'Manager']));
    }

    /** Days without activity after which a lead counts as "quiet" (AI connector screen, else .env). */
    public static function staleDays(?int $adminId = null): int
    {
        $adminId = $adminId ?: (auth()->check() ? self::adminId() : null);

        return max(1, (int) ($adminId ? Settings::get($adminId, 'stale_days', config('setupro.stale_days', 3)) : config('setupro.stale_days', 3)));
    }

    public static function canSee(int $leadId, ?User $u = null): bool
    {
        return Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo($u ?: auth()->user())->where('id', $leadId)->exists();
    }

    public static function userName($id): string
    {
        static $cache = [];
        if (! $id) {
            return 'Unassigned';
        }

        return $cache[$id] ??= (string) (DB::table('users')->where('id', $id)->value('name') ?? 'User #'.$id);
    }

    public static function digits(?string $v): string
    {
        return preg_replace('/\D+/', '', (string) $v);
    }

    /** Last 10 digits: numbers saved as +91 98…, 098…, 98… all match. */
    public static function phoneKey(?string $v): ?string
    {
        $d = self::digits($v);

        return strlen($d) >= 7 ? substr($d, -10) : null;
    }

    public static function phoneSql(string $col): string
    {
        $e = $col;
        foreach ([' ', '-', '+', '(', ')', '.'] as $ch) {
            $e = "REPLACE($e, '$ch', '')";
        }

        return "RIGHT($e, 10)";
    }

    /** "98•••••210" for people who may not see the lead. */
    public static function mask(?string $phone): string
    {
        $d = self::digits($phone);
        if (strlen($d) < 6) {
            return $d;
        }

        return substr($d, 0, 2).str_repeat('•', max(0, strlen($d) - 5)).substr($d, -3);
    }

    /**
     * Bell notification. $userIds: people it is meant for; it shows for them even when they
     * cannot see the lead (patched App\Models\Notification::scopeVisibleTo reads meta.notify_user_ids).
     */
    public static function notify(int $adminId, ?int $leadId, string $type, string $title, string $body, array $userIds = [], ?string $url = null, array $meta = []): void
    {
        try {
            DB::table('app_notifications')->insert([
                'admin_id' => $adminId, 'channel' => 'setu', 'type' => $type, 'lead_id' => $leadId,
                'contact_id' => $leadId ? DB::table('leads')->where('id', $leadId)->value('contact_id') : null,
                'title' => mb_substr($title, 0, 250), 'body' => mb_substr($body, 0, 1000),
                'meta' => json_encode($meta + ['notify_user_ids' => array_values(array_unique(array_map('intval', array_filter($userIds)))), 'url' => $url]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function leadUrl(int $leadId): string
    {
        $p = DB::table('leads')->where('id', $leadId)->value('pipeline_id');

        return url('pipelines').'?'.http_build_query(array_filter(['pipeline_id' => $p, 'lead_id' => $leadId]));
    }

    public static function history(int $leadId, ?int $userId, string $action, string $text, array $meta = []): void
    {
        DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $userId, 'action' => $action,
            'description' => mb_substr($text, 0, 1900), 'meta' => json_encode($meta + ['source' => 'setu-pro']),
            'created_at' => now(), 'updated_at' => now()]);
        Activity::touch($leadId);
    }
}
