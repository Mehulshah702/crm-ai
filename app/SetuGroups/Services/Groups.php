<?php

namespace App\SetuGroups\Services;

use App\SetuPro\Services\Perm;
use App\SetuPro\Services\Settings;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\CrmBridge;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp groups in the CRM: who sees which group, who can post, and the settings.
 *
 * Privacy: a group is private until one of its members shares it from their number
 * (Groups → Choose groups) or the company turns on "share all groups". Only then are its
 * messages stored. Who sees a shared group: CRM users whose linked WhatsApp number is in it,
 * users whose profile phone is a member (setting), and people allowed to see every group.
 */
class Groups
{
    public const DEFAULTS = [
        'groups.auto_share_all' => '0',       // every group of every linked number is shared
        'groups.match_profile_phone' => '1',  // a user whose profile phone is a member sees the group (read only unless a company number posts)
        'groups.post_mode' => 'own',          // own = members post from their own number; company = also via the group's posting number
        'groups.prefix_name' => '1',          // a company number puts "Name:" in front of the text
        'groups.download_media' => '1',
        'groups.create_leads' => '1',         // every shared group gets its own lead on the board ("group lead")
        'groups.lead_stage_id' => '',         // stage for group leads; empty = a "Group…" stage of the number's pipeline, else its first stage
        'shares.enabled' => '1',
        'shares.auto_from_groups' => '1',     // linking a group to a lead shares the lead with the group's CRM members
        'shares.allow_edit' => '0',           // people the lead is shared with may change fields, stage and owner
        'shares.default_stage_id' => '',      // where shared leads land when a person has not chosen
    ];

    public static function adminId($user = null): int
    {
        $user = $user ?: auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }

    public static function settings(int $adminId): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $d) {
            $out[$k] = (string) Settings::get($adminId, $k, $d);
        }

        return $out;
    }

    public static function setting(int $adminId, string $key): string
    {
        return self::settings($adminId)[$key] ?? (string) (self::DEFAULTS[$key] ?? '');
    }

    public static function on(int $adminId, string $key): bool
    {
        return self::setting($adminId, $key) === '1';
    }

    /** Sees every shared group of the company. */
    public static function seesAll($user = null): bool
    {
        return Perm::allows('whatsapp_lite.groups_manage', $user) || Perm::allows('inbox.view_all', $user);
    }

    public static function myAccountIds($user = null): array
    {
        $user = $user ?: auth()->user();

        return WaLiteAccount::where('admin_id', self::adminId($user))->where('user_id', $user->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** Groups that are shared into the CRM. */
    protected static function sharedQuery(int $adminId)
    {
        $q = DB::table('walite_groups')->where('walite_groups.admin_id', $adminId)->whereNull('walite_groups.removed_at');
        if (! self::on($adminId, 'groups.auto_share_all')) {
            $q->whereExists(fn ($e) => $e->from('walite_group_accounts as s')->whereColumn('s.group_id', 'walite_groups.id')->where('s.shared', 1));
        }

        return $q;
    }

    public static function isShared(object $group): bool
    {
        return self::sharedQuery((int) $group->admin_id)->where('walite_groups.id', $group->id)->exists();
    }

    /**
     * The group row, with a link to a deleted lead cleared. Deleting a lead (one, many, a contact, raw
     * SQL) never touches walite_groups.lead_id, and the code that makes group leads only looks at
     * "is lead_id empty?". Clearing the dead link lets the next group message or update make the
     * group's lead again (ensureGroupLead), as it does for a group that never had one.
     */
    public static function forgetDeadLead(object $group): object
    {
        if ($group->lead_id && ! CrmBridge::leadExists((int) $group->lead_id)) {
            DB::table('walite_groups')->where('id', $group->id)->update(['lead_id' => null, 'updated_at' => now()]);
            $group->lead_id = null;
        }

        return $group;
    }

    /** Ids of the shared groups this user may open. */
    public static function visibleIds($user = null): array
    {
        $user = $user ?: auth()->user();
        $adminId = self::adminId($user);
        $q = self::sharedQuery($adminId);
        if (! self::seesAll($user)) {
            $accounts = self::myAccountIds($user);
            $key = self::on($adminId, 'groups.match_profile_phone') ? CrmBridge::phoneKey($user->phone ?? null) : null;
            $q->where(function ($w) use ($accounts, $key) {
                $w->whereExists(fn ($e) => $e->from('walite_group_accounts as m')->whereColumn('m.group_id', 'walite_groups.id')
                    ->whereIn('m.account_id', $accounts ?: [0])->where('m.is_member', 1));
                if ($key) {
                    $w->orWhereExists(fn ($e) => $e->from('walite_group_members as gm')->whereColumn('gm.group_id', 'walite_groups.id')->where('gm.phone_key', $key));
                }
            });
        }

        return $q->pluck('walite_groups.id')->map(fn ($v) => (int) $v)->all();
    }

    public static function canSee(object $group, $user = null): bool
    {
        $user = $user ?: auth()->user();

        return (int) $group->admin_id === self::adminId($user) && in_array((int) $group->id, self::visibleIds($user), true);
    }

    public static function find(int $id, $user = null): object
    {
        $g = DB::table('walite_groups')->where('id', $id)->first();
        abort_unless($g && self::canSee($g, $user), 404, 'Group not found, or it is not shared with you.');

        return $g;
    }

    /** CRM users who are in a shared group (for shared leads). Does not include "sees all" people. */
    public static function userIds(object $group): array
    {
        $adminId = (int) $group->admin_id;
        if (! self::isShared($group)) {
            return [];
        }
        $ids = DB::table('walite_group_accounts as m')->join('walite_accounts as a', fn ($j) => $j->on('a.id', '=', 'm.account_id')->whereNull('a.deleted_at'))
            ->where('m.group_id', $group->id)->where('m.is_member', 1)->whereNotNull('a.user_id')->pluck('a.user_id')->all();
        if (self::on($adminId, 'groups.match_profile_phone')) {
            $ids = array_merge($ids, DB::table('walite_group_members')->where('group_id', $group->id)->whereNotNull('user_id')->pluck('user_id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * The number this user posts from: their own number in the group (connected first),
     * else the group's posting number when the company allows it. Null = read only.
     */
    public static function postingAccount(object $group, $user = null): ?WaLiteAccount
    {
        $user = $user ?: auth()->user();
        $mine = DB::table('walite_group_accounts as m')->join('walite_accounts as a', fn ($j) => $j->on('a.id', '=', 'm.account_id')->whereNull('a.deleted_at'))
            ->where('m.group_id', $group->id)->where('m.is_member', 1)->where('a.user_id', $user->id)
            ->orderByRaw("a.status = 'connected' DESC")->orderBy('a.id')->value('a.id');
        if ($mine) {
            return WaLiteAccount::find($mine);
        }
        if ($group->posting_account_id && (self::setting((int) $group->admin_id, 'groups.post_mode') === 'company' || self::seesAll($user))) {
            $ok = DB::table('walite_group_accounts')->where('group_id', $group->id)->where('account_id', $group->posting_account_id)->where('is_member', 1)->exists();

            return $ok ? WaLiteAccount::find($group->posting_account_id) : null;
        }

        return null;
    }

    /** A connected number that is in the group (to read members or fetch media). */
    public static function anyMemberAccount(object $group): ?WaLiteAccount
    {
        $id = DB::table('walite_group_accounts as m')->join('walite_accounts as a', fn ($j) => $j->on('a.id', '=', 'm.account_id')->whereNull('a.deleted_at'))
            ->where('m.group_id', $group->id)->where('m.is_member', 1)
            ->orderByRaw("a.status = 'connected' DESC")->orderBy('a.id')->value('a.id');

        return $id ? WaLiteAccount::find($id) : null;
    }

    /** Members with what the CRM knows about them: colleague, lead, group admin. */
    public static function members(object $group): array
    {
        $users = DB::table('users')->where(fn ($w) => $w->where('id', $group->admin_id)->orWhere('admin_id', $group->admin_id))->pluck('name', 'id');
        $byKey = [];
        foreach (DB::table('walite_accounts')->where('admin_id', $group->admin_id)->whereNull('deleted_at')->whereNotNull('phone')->get(['phone', 'user_id', 'name']) as $a) {
            if ($k = CrmBridge::phoneKey($a->phone)) {
                $byKey[$k] = $a;
            }
        }
        $office = Office::keys((int) $group->admin_id);
        $marked = DB::table('setu_office_contacts')->where('admin_id', $group->admin_id)->pluck('id', 'phone_key');
        $leadIds = DB::table('walite_group_members')->where('group_id', $group->id)->whereNotNull('lead_id')->pluck('lead_id')->all();
        $leads = $leadIds ? DB::table('leads')->whereIn('id', $leadIds)->whereNull('deleted_at')->pluck('title', 'id') : collect();

        return DB::table('walite_group_members')->where('group_id', $group->id)->orderByRaw('admin IS NULL')->orderBy('name')->get()
            ->map(function ($m) use ($users, $byKey, $leads, $office, $marked) {
                $acc = $m->phone_key ? ($byKey[$m->phone_key] ?? null) : null;
                $uid = $m->user_id ?: ($acc->user_id ?? null);

                return [
                    'id' => (int) $m->id,
                    'name' => $m->name ?: ($m->phone ? '+'.$m->phone : 'Member'),
                    'phone' => $m->phone,
                    'admin' => $m->admin,
                    'user' => $uid ? ($users[$uid] ?? null) : null,
                    'user_id' => $uid ? (int) $uid : null,
                    'number' => $acc->name ?? null,
                    'office' => ! $uid && $m->phone_key && isset($office[$m->phone_key]),
                    'office_id' => $m->phone_key && isset($marked[$m->phone_key]) ? (int) $marked[$m->phone_key] : null,
                    'lead_id' => $m->lead_id && isset($leads[$m->lead_id]) ? (int) $m->lead_id : null,
                    'lead' => $m->lead_id ? ($leads[$m->lead_id] ?? null) : null,
                ];
            })->all();
    }

    /** Replace a group's members with what WhatsApp says (the gateway's group_meta event). */
    public static function syncMembers(object $group, array $participants): void
    {
        $adminId = (int) $group->admin_id;
        $userByKey = [];
        foreach (DB::table('users')->where(fn ($w) => $w->where('id', $adminId)->orWhere('admin_id', $adminId))->whereNotNull('phone')->get(['id', 'phone']) as $u) {
            if ($k = CrmBridge::phoneKey($u->phone)) {
                $userByKey[$k] = (int) $u->id;
            }
        }
        foreach (DB::table('walite_accounts')->where('admin_id', $adminId)->whereNull('deleted_at')->whereNotNull('user_id')->whereNotNull('phone')->get(['phone', 'user_id']) as $a) {
            if ($k = CrmBridge::phoneKey($a->phone)) {
                $userByKey[$k] = $userByKey[$k] ?? (int) $a->user_id;
            }
        }
        $proxy = WaLiteAccount::where('admin_id', $adminId)->first();
        $keep = [];
        $now = now();
        foreach ($participants as $p) {
            $jid = substr((string) ($p['jid'] ?? ''), 0, 80);
            if ($jid === '') {
                continue;
            }
            $phone = ! empty($p['phone']) ? CrmBridge::digits($p['phone']) : null;
            $key = CrmBridge::phoneKey($phone);
            $leadId = null;
            if ($key && $proxy && ! isset($userByKey[$key]) && ! Office::is($adminId, $key)) {
                $lead = CrmBridge::findLeadForPhone($key, $proxy);
                $leadId = $lead->id ?? null;
            }
            $row = [
                'phone' => $phone,
                'phone_key' => $key,
                'admin' => isset($p['admin']) ? substr((string) $p['admin'], 0, 20) : null,
                'user_id' => $key ? ($userByKey[$key] ?? null) : null,
                'lead_id' => $leadId,
                'updated_at' => $now,
            ];
            if (! empty($p['name'])) {
                $row['name'] = mb_substr((string) $p['name'], 0, 190);
            }
            $exists = DB::table('walite_group_members')->where('group_id', $group->id)->where('jid', $jid)->value('id');
            if ($exists) {
                DB::table('walite_group_members')->where('id', $exists)->update($row);
            } else {
                DB::table('walite_group_members')->insert($row + ['group_id' => $group->id, 'jid' => $jid, 'created_at' => $now]);
            }
            $keep[] = $jid;
        }
        if ($keep) {
            DB::table('walite_group_members')->where('group_id', $group->id)->whereNotIn('jid', $keep)->delete();
        }
    }

    /** Short text for the group list and the timeline. */
    public static function preview(?string $type, ?string $body, ?string $mediaName = null): string
    {
        $body = trim((string) $body);
        $label = ['image' => 'Photo', 'video' => 'Video', 'audio' => 'Voice message', 'document' => 'Document', 'sticker' => 'Sticker', 'location' => 'Location', 'contact' => 'Contact'][$type] ?? null;
        if ($label) {
            return trim($label.($mediaName && $type === 'document' ? ': '.$mediaName : '').($body !== '' ? ' · '.$body : ''));
        }

        return $body !== '' ? $body : 'Message';
    }
}
