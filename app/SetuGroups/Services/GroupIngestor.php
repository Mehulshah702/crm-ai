<?php

namespace App\SetuGroups\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Gateway events for WhatsApp groups:
 *  group_meta      name, description and members (sent for every group, so a member can choose what to share)
 *  group_messages  messages; stored only for shared groups
 *  group_statuses  ticks for messages the CRM sent
 * The same group can come in on several linked numbers: rows are per company, messages de-duplicated by WhatsApp id.
 */
class GroupIngestor
{
    protected const STATUS_RANK = ['failed' => 0, 'pending' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4, 'played' => 5];

    public function __construct(protected GatewayClient $gateway)
    {
    }

    public function handle(WaLiteAccount $account, string $event, array $data): void
    {
        try {
            if ($event === 'group_meta' && ! empty($data['group']['jid'])) {
                $this->meta($account, (array) $data['group']);
            } elseif ($event === 'group_messages') {
                foreach ((array) ($data['messages'] ?? []) as $m) {
                    try {
                        $this->message($account, (array) $m);
                    } catch (\Throwable $e) {
                        Log::error('[Groups] message '.($m['id'] ?? '?').' failed: '.$e->getMessage());
                    }
                }
            } elseif ($event === 'group_statuses') {
                foreach ((array) ($data['statuses'] ?? []) as $s) {
                    $status = (string) ($s['status'] ?? '');
                    if (empty($s['id']) || ! isset(self::STATUS_RANK[$status])) {
                        continue;
                    }
                    // Ticks only move forward: a late "delivered" from one member never undoes "read".
                    $lower = array_keys(array_filter(self::STATUS_RANK, fn ($r) => $r < self::STATUS_RANK[$status]));
                    DB::table('walite_group_messages')->where('wa_message_id', $s['id'])->where('from_me', 1)
                        ->whereIn('group_id', DB::table('walite_groups')->where('admin_id', $account->admin_id)->select('id'))
                        ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', array_merge($lower, [''])))
                        ->update(['status' => $status, 'updated_at' => now()]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('[Groups] '.$event.' failed: '.$e->getMessage());
        }
    }

    public static function validJid(?string $jid): bool
    {
        return (bool) preg_match('/^[0-9-]{5,40}@g\.us$/', (string) $jid);
    }

    /** Find or create the company's row for a group, and note that this number is in it. */
    public function groupFor(WaLiteAccount $account, string $jid, ?string $subject = null): object
    {
        $g = DB::table('walite_groups')->where('admin_id', $account->admin_id)->where('jid', $jid)->first();
        if (! $g) {
            $id = DB::table('walite_groups')->insertGetId([
                'admin_id' => $account->admin_id, 'jid' => $jid, 'subject' => mb_substr((string) $subject, 0, 255),
                'download_media' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $g = DB::table('walite_groups')->where('id', $id)->first();
        }
        $g = Groups::forgetDeadLead($g);   // its lead may have been deleted: meta() and message() then make a new one
        $this->membership($g, $account, true);

        return $g;
    }

    public function membership(object $group, WaLiteAccount $account, bool $member): void
    {
        $row = DB::table('walite_group_accounts')->where('group_id', $group->id)->where('account_id', $account->id)->first();
        if (! $row) {
            DB::table('walite_group_accounts')->insert(['group_id' => $group->id, 'account_id' => $account->id, 'is_member' => $member,
                'shared' => 0, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ((bool) $row->is_member !== $member) {
            DB::table('walite_group_accounts')->where('id', $row->id)->update(['is_member' => $member, 'updated_at' => now()]);
        }
    }

    public function meta(WaLiteAccount $account, array $info): void
    {
        $jid = (string) $info['jid'];
        if (! self::validJid($jid)) {
            return;
        }
        $g = $this->groupFor($account, $jid, $info['subject'] ?? '');
        DB::table('walite_groups')->where('id', $g->id)->update([
            'subject' => mb_substr((string) ($info['subject'] ?? $g->subject), 0, 255),
            'description' => isset($info['description']) ? mb_substr((string) $info['description'], 0, 5000) : null,
            'size' => (int) ($info['size'] ?? count($info['participants'] ?? [])),
            'announce' => ! empty($info['announce']),
            'meta_at' => now(),
            'updated_at' => now(),
        ]);
        $g = DB::table('walite_groups')->where('id', $g->id)->first();

        $participants = (array) ($info['participants'] ?? []);
        if ($participants) {
            Groups::syncMembers($g, $participants);
            // Is this number still in the group? (it may have left or been removed)
            $myKey = CrmBridge::phoneKey($account->phone);
            if ($myKey) {
                $in = collect($participants)->contains(fn ($p) => CrmBridge::phoneKey($p['phone'] ?? null) === $myKey);
                $this->membership($g, $account, $in);
            }
        }
        if (! $g->lead_id && Groups::isShared($g)) {
            Shares::ensureGroupLead($g, $account);   // shared group → its own lead on the board
        } elseif ($g->lead_id) {
            Shares::syncGroup($g);   // members joined or left: who the lead is shared with follows
        }
    }

    public function message(WaLiteAccount $account, array $m): void
    {
        $jid = (string) ($m['group_jid'] ?? $m['jid'] ?? '');
        if (empty($m['id']) || ! self::validJid($jid)) {
            return;
        }
        $g = $this->groupFor($account, $jid);
        if (! Groups::isShared($g)) {
            return;   // private group: nothing is stored
        }
        if (! $g->lead_id && Groups::on((int) $g->admin_id, 'groups.create_leads')) {
            Shares::ensureGroupLead($g, $account);
            $g = DB::table('walite_groups')->where('id', $g->id)->first();
        }
        $fromMe = (bool) ($m['from_me'] ?? false);
        $existing = DB::table('walite_group_messages')->where('group_id', $g->id)->where('wa_message_id', $m['id'])->first();
        if ($existing) {
            if ($fromMe && ! empty($m['status'])) {
                DB::table('walite_group_messages')->where('id', $existing->id)->update(['status' => substr((string) $m['status'], 0, 20)]);
            }

            return;   // already stored (another member's number, or sent from the CRM)
        }

        $senderPhone = ! empty($m['sender_phone']) ? CrmBridge::digits($m['sender_phone']) : ($fromMe ? CrmBridge::digits($account->phone) : null);
        $senderName = null;
        if ($fromMe) {
            $senderName = $account->name;
        } else {
            $key = CrmBridge::phoneKey($senderPhone);
            $senderName = ($key ? DB::table('walite_group_members')->where('group_id', $g->id)->where('phone_key', $key)->value('name') : null)
                ?: ($m['push_name'] ?? null);
        }
        $history = (bool) ($m['history'] ?? false);
        $sentAt = Carbon::createFromTimestamp((int) ($m['timestamp'] ?? time()));
        $row = [
            'group_id' => $g->id,
            'wa_message_id' => substr((string) $m['id'], 0, 100),
            'account_id' => $account->id,
            'sender_jid' => isset($m['sender_jid']) ? substr((string) $m['sender_jid'], 0, 80) : null,
            'sender_phone' => $senderPhone ?: null,
            'sender_name' => $senderName ? mb_substr($senderName, 0, 190) : null,
            'from_me' => $fromMe,
            'type' => substr((string) ($m['type'] ?? 'text'), 0, 20),
            'body' => $m['text'] ?? null,
            'status' => isset($m['status']) ? substr((string) $m['status'], 0, 20) : null,
            'is_history' => $history,
            'sent_at' => $sentAt,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (! empty($m['media'])) {
            $media = (array) $m['media'];
            $row['media_mime'] = $media['mimetype'] ?? null;
            $row['media_name'] = isset($media['filename']) ? mb_substr((string) $media['filename'], 0, 250) : null;
            $row['media_size'] = $media['size'] ?? null;
            $row['media_pending'] = ! empty($media['on_request']);
        }
        if (! empty($m['quoted']['id'])) {
            $row['quoted_wa_id'] = substr((string) $m['quoted']['id'], 0, 100);
            $row['quoted_type'] = isset($m['quoted']['type']) ? substr((string) $m['quoted']['type'], 0, 20) : null;
            $row['quoted_text'] = isset($m['quoted']['text']) ? mb_substr((string) $m['quoted']['text'], 0, 2000) : null;
        }
        try {
            $id = DB::table('walite_group_messages')->insertGetId($row);
        } catch (\Illuminate\Database\QueryException $e) {
            return;   // the same message arrived on two numbers at once
        }
        \App\Services\Webhooks\WaLiteWebhooks::groupMessage($id);

        if (! empty($row['media_pending']) && $g->download_media && Groups::on((int) $g->admin_id, 'groups.download_media')) {
            $this->fetchMedia($id, $account);
        }

        if (! $g->last_message_at || $sentAt->gte(Carbon::parse($g->last_message_at))) {
            $who = $fromMe ? 'You' : ($senderName ?: ($senderPhone ? '+'.$senderPhone : ''));
            DB::table('walite_groups')->where('id', $g->id)->update([
                'last_message_at' => $sentAt,
                'last_preview' => mb_substr(($who ? $who.': ' : '').Groups::preview($row['type'], $row['body'], $row['media_name'] ?? null), 0, 255),
                'updated_at' => now(),
            ]);
        }
        if ($g->lead_id && ! $history && class_exists(\App\SetuPro\Services\Activity::class)) {
            try { \App\SetuPro\Services\Activity::touch((int) $g->lead_id); } catch (\Throwable $e) { /* ordering only */ }
        }
    }

    /** Download a group message's media through a number that is in the group. */
    public function fetchMedia(int $messageId, ?WaLiteAccount $account = null): bool
    {
        $msg = DB::table('walite_group_messages')->where('id', $messageId)->first();
        if (! $msg || ! $msg->media_pending) {
            return (bool) ($msg->media_path ?? false);
        }
        $account = $account ?: WaLiteAccount::find($msg->account_id);
        if (! $account) {
            return false;
        }
        $bytes = $this->gateway->groupMedia($account, $msg->wa_message_id);
        if ($bytes === null) {
            return false;
        }
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'audio/ogg; codecs=opus' => 'ogg', 'audio/ogg' => 'ogg', 'application/pdf' => 'pdf'][$msg->media_mime] ?? 'bin';
        $path = 'walite/groups/'.$msg->group_id.'/'.date('Y/m').'/'.Str::random(10).'.'.$ext;
        Storage::disk(config('walite.media_disk', 'local'))->put($path, $bytes);
        DB::table('walite_group_messages')->where('id', $messageId)->update(['media_path' => $path, 'media_pending' => 0, 'updated_at' => now()]);

        return true;
    }
}
