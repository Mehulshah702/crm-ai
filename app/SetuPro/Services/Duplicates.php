<?php

namespace App\SetuPro\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Duplicate control.
 *  - find(): every lead in the company that matches a phone / email / name, with owner, pipeline and stage.
 *    People who cannot see a lead get its owner and stage only (masked number, no details).
 *  - touched(): records that a person was in contact with a lead on a channel. When that person is not the
 *    lead's owner, both are told once per alert window, and the lead's timeline says so.
 */
class Duplicates
{
    public static function find(int $adminId, string $q, ?User $viewer = null, int $limit = 20): array
    {
        $viewer = $viewer ?: auth()->user();
        $q = trim($q);
        if (mb_strlen($q) < 3) {
            return [];
        }
        $byId = (bool) preg_match('/^lead:\d+$/', $q);
        $digits = Pro::digits($q);
        $contactIds = collect();
        if (! $byId && strlen($digits) >= 6) {
            $key = substr($digits, -10);
            $contactIds = $contactIds->merge(DB::table('contact_company_phones')->join('contacts', 'contacts.id', '=', 'contact_company_phones.contact_id')
                ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
                ->whereRaw(Pro::phoneSql('contact_company_phones.phone').(strlen($key) >= 10 ? ' = ?' : ' LIKE ?'), [strlen($key) >= 10 ? $key : '%'.$key.'%'])
                ->limit(50)->pluck('contacts.id'));
        }
        if (str_contains($q, '@')) {
            $contactIds = $contactIds->merge(DB::table('contact_company_emails')->join('contacts', 'contacts.id', '=', 'contact_company_emails.contact_id')
                ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
                ->whereRaw('LOWER(contact_company_emails.email) = ?', [mb_strtolower($q)])->limit(50)->pluck('contacts.id'));
        }
        $leads = DB::table('leads')->where('leads.admin_id', $adminId)->whereNull('leads.deleted_at');
        if (preg_match('/^lead:(\d+)$/', $q, $m)) {              // a link from a notification
            $leads->where('leads.id', (int) $m[1]);
        } elseif ($contactIds->isNotEmpty()) {
            $leads->whereIn('leads.contact_id', $contactIds->unique()->all());
        } elseif (strlen($digits) < 6 && ! str_contains($q, '@')) {
            $like = '%'.$q.'%';
            $leads->where(fn ($w) => $w->where('leads.title', 'like', $like)
                ->orWhereIn('leads.contact_id', DB::table('contacts')->where('admin_id', $adminId)->where('name', 'like', $like)->select('id'))
                ->orWhereIn('leads.contact_id', DB::table('contact_companies')->where('name', 'like', $like)->select('contact_id')));
        } else {
            return [];
        }
        $rows = $leads->leftJoin('pipelines', 'pipelines.id', '=', 'leads.pipeline_id')
            ->leftJoin('pipleline_stages as st', 'st.id', '=', 'leads.stage_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'leads.contact_id')
            ->orderByRaw("leads.status = 'open' DESC")->orderByDesc('leads.last_activity_at')->limit($limit)
            ->get(['leads.id', 'leads.title', 'leads.status', 'leads.assigned_to', 'leads.pipeline_id', 'leads.created_at', 'leads.last_activity_at',
                'pipelines.name as pipeline', 'st.name as stage', 'contacts.name as contact', 'contacts.id as contact_id']);
        if ($rows->isEmpty()) {
            return [];
        }
        $visible = \App\Models\Lead::visibleTo($viewer)->whereIn('id', $rows->pluck('id'))->pluck('id')->flip();
        $phones = DB::table('contact_company_phones')->whereIn('contact_id', $rows->pluck('contact_id')->filter())->orderBy('id')->get(['contact_id', 'phone'])->groupBy('contact_id');
        $pending = DB::table('setu_lead_requests')->where('requester_id', $viewer->id)->where('status', 'pending')->whereIn('lead_id', $rows->pluck('id'))->pluck('lead_id')->flip();

        return $rows->map(function ($r) use ($visible, $phones, $viewer, $pending) {
            $can = isset($visible[$r->id]);
            $phone = optional(($phones[$r->contact_id] ?? collect())->first())->phone;

            return [
                'id' => $r->id, 'can_open' => $can, 'mine' => (int) $r->assigned_to === (int) $viewer->id,
                'title' => $can ? $r->title : ($r->contact ?: 'Lead #'.$r->id),
                'contact' => $r->contact, 'phone' => $can ? $phone : Pro::mask($phone),
                'owner' => Pro::userName($r->assigned_to), 'owner_id' => $r->assigned_to,
                'pipeline' => $r->pipeline, 'stage' => $r->stage, 'status' => $r->status,
                'last_activity' => $r->last_activity_at ? \Illuminate\Support\Carbon::parse($r->last_activity_at)->diffForHumans() : null,
                'created' => \Illuminate\Support\Carbon::parse($r->created_at)->format('d M Y'),
                'url' => $can ? Pro::leadUrl($r->id) : null, 'requested' => isset($pending[$r->id]),
            ];
        })->all();
    }

    /**
     * $userId talked with the lead's person on $channel. When $userId is not the owner, tell both
     * (and write it on the lead) at most once per alert window.
     */
    public static function touched(int $leadId, ?int $userId, string $channel, ?string $preview = null): void
    {
        if (! $leadId || ! $userId) {
            return;
        }
        try {
            $lead = DB::table('leads')->where('id', $leadId)->whereNull('deleted_at')->first(['id', 'admin_id', 'assigned_to', 'title', 'stage_id']);
            if (! $lead) {
                return;
            }
            $now = now();
            DB::table('setu_lead_touches')->updateOrInsert(
                ['lead_id' => $leadId, 'user_id' => $userId, 'channel' => $channel],
                ['admin_id' => $lead->admin_id, 'preview' => $preview ? mb_substr($preview, 0, 250) : null, 'last_at' => $now, 'updated_at' => $now]
            );
            DB::table('setu_lead_touches')->where('lead_id', $leadId)->where('user_id', $userId)->where('channel', $channel)->whereNull('created_at')->update(['created_at' => $now]);

            $owner = (int) $lead->assigned_to;
            if (! $owner || $owner === $userId || (int) $lead->admin_id === $userId) {
                return;
            }
            $hours = (int) config('setupro.cross_owner_alert_hours', 12);
            $lock = 'setupro:xo:'.$leadId.':'.$userId;
            if (! Cache::add($lock, 1, now()->addHours($hours))) {
                return;
            }
            DB::table('setu_lead_touches')->where('lead_id', $leadId)->where('user_id', $userId)->where('channel', $channel)->update(['alerted_at' => $now]);
            $stage = DB::table('pipleline_stages')->where('id', $lead->stage_id)->value('name');
            $ownerName = Pro::userName($owner);
            $otherName = Pro::userName($userId);
            $how = ['whatsapp' => 'messaged '.$otherName.'\'s WhatsApp', 'call' => 'was on a call with '.$otherName, 'instagram' => 'messaged '.$otherName.' on Instagram',
                'facebook' => 'messaged '.$otherName.' on Messenger', 'lead' => 'was entered again by '.$otherName][$channel] ?? 'was in contact with '.$otherName;
            $text = '"'.$lead->title.'" '.$how.'. This lead belongs to '.$ownerName.' ('.($stage ?: 'no stage').').'.($preview ? ' Message: "'.mb_substr($preview, 0, 160).'"' : '');
            Pro::history($leadId, $userId, 'duplicate_contact', $text, ['other_user_id' => $userId, 'channel' => $channel]);
            Pro::notify((int) $lead->admin_id, $leadId, 'duplicate_contact', 'Your lead contacted '.$otherName,
                $text, [$owner], Pro::leadUrl($leadId), ['other_user_id' => $userId]);
            Pro::notify((int) $lead->admin_id, $leadId, 'duplicate_contact', 'This contact is already '.$ownerName.'\'s lead',
                $text.' Talk to '.$ownerName.' or press "Request this lead" in Find lead.', [$userId], url('pro/lookup').'?q=lead:'.$leadId, ['owner_id' => $owner]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Other people in contact with each lead in the last 30 days (board badge "Also with …"). */
    public static function othersFor(array $leadIds): array
    {
        if (! $leadIds) {
            return [];
        }
        $owners = DB::table('leads')->whereIn('id', $leadIds)->pluck('assigned_to', 'id');
        $out = [];
        foreach (DB::table('setu_lead_touches')->whereIn('lead_id', $leadIds)->where('last_at', '>=', now()->subDays(30))->get(['lead_id', 'user_id']) as $t) {
            if ((int) $t->user_id !== (int) ($owners[$t->lead_id] ?? 0) && (int) ($owners[$t->lead_id] ?? 0)) {
                $out[$t->lead_id][$t->user_id] = Pro::userName($t->user_id);
            }
        }

        return array_map('array_values', $out);
    }
}
