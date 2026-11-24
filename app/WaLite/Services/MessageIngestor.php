<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Turns gateway events into chats, messages, lead links and timeline entries. */
class MessageIngestor
{
    protected $gateway;

    public function __construct(GatewayClient $gateway)
    {
        $this->gateway = $gateway;
    }

    public function handle(WaLiteAccount $account, string $event, array $data): void
    {
        switch ($event) {
            case 'connection':
                $this->connection($account, $data);
                break;
            case 'messages':
                foreach ((array) ($data['messages'] ?? []) as $m) {
                    try {
                        $this->message($account, (array) $m);
                    } catch (\Throwable $e) {
                        Log::error('[WaLite] failed to store message '.($m['id'] ?? '?').': '.$e->getMessage());
                    }
                }
                break;
            case 'group_meta':
            case 'group_messages':
            case 'group_statuses':
                // v5: WhatsApp groups (App\SetuGroups). Without that module these events are ignored.
                if (class_exists(\App\SetuGroups\Services\GroupIngestor::class)) {
                    app(\App\SetuGroups\Services\GroupIngestor::class)->handle($account, $event, $data);
                }
                break;
            case 'message_changes':
                // A message edited or deleted for everyone on WhatsApp (chats and groups).
                foreach ((array) ($data['changes'] ?? []) as $c) {
                    app(MessageChanges::class)->fromGateway($account, (array) $c);
                }
                break;
            case 'statuses':
                foreach ((array) ($data['statuses'] ?? []) as $s) {
                    if (! empty($s['id'])) {
                        $this->applyStatus($account, (string) $s['id'], (string) ($s['status'] ?? ''));
                    }
                }
                break;
        }
    }

    protected const STATUS_RANK = ['failed' => 0, 'pending' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4, 'played' => 5];

    /** Ticks only move forward (sent → delivered → read); a late "delivered" never undoes "read". */
    protected function applyStatus(WaLiteAccount $account, string $waId, string $status): void
    {
        $status = substr($status, 0, 20);
        $new = self::STATUS_RANK[$status] ?? null;
        if ($new === null) {
            return;
        }
        $message = WaLiteMessage::where('account_id', $account->id)->where('wa_message_id', $waId)->first();
        if (! $message) {
            // The receipt beat the CRM's own save of the sent message: keep it for recordOutgoing().
            Cache::put("walite:status:{$account->id}:{$waId}", $status, 600);

            return;
        }
        $old = self::STATUS_RANK[(string) $message->status] ?? -1;
        if ($new > $old) {
            $message->update(['status' => $status]);
        }
    }

    protected function connection(WaLiteAccount $account, array $data): void
    {
        $status = (string) ($data['status'] ?? 'idle');
        $update = ['status' => $status, 'status_changed_at' => now()];
        if ($status === 'connected') {
            $update['connected_at'] = now();
            if (! empty($data['phone'])) {
                $update['phone'] = CrmBridge::digits($data['phone']);
            }
            if (! empty($data['name'])) {
                $update['wa_name'] = $data['name'];
            }
        }
        $account->update($update);
    }

    /** Find or create the chat a message belongs to. */
    public function chatFor(WaLiteAccount $account, string $jid, ?string $phone, ?string $pushName = null, bool $fromMe = false): WaLiteChat
    {
        $phone = $phone ? CrmBridge::digits($phone) : null;
        $chat = WaLiteChat::where('account_id', $account->id)->where('jid', $jid)->first();

        // The same person can appear under a phone JID and a privacy "LID" JID; merge by number.
        if (! $chat && $phone) {
            $chat = WaLiteChat::where('account_id', $account->id)->where('phone', $phone)->first();
        }
        if (! $chat) {
            $chat = WaLiteChat::create([
                'account_id' => $account->id,
                'jid' => $jid,
                'phone' => $phone,
                'phone_key' => CrmBridge::phoneKey($phone),
                'name' => $fromMe ? null : $pushName,
            ]);
        } else {
            $dirty = false;
            if ($phone && ! $chat->phone) {
                $chat->phone = $phone;
                $chat->phone_key = CrmBridge::phoneKey($phone);
                $dirty = true;
            }
            if (! $fromMe && $pushName && ! $chat->name) {
                $chat->name = $pushName;
                $dirty = true;
            }
            if ($dirty) {
                $chat->save();
            }
        }

        if (! $chat->lead_id && $chat->phone_key) {
            $this->linkLead($chat, $account);
        }

        return $chat;
    }

    /**
     * Link the chat to the number's lead. With $allowCreate a new number gets a lead
     * (see LeadSettings / CrmBridge::newLeadRoute for where it goes).
     *
     * @param  string  $direction  'in' (they wrote first) or 'out' (we did)
     */
    public function linkLead(WaLiteChat $chat, WaLiteAccount $account, bool $allowCreate = false, string $direction = 'in'): void
    {
        // v5: office / company people are colleagues, never leads
        if (class_exists(\App\SetuGroups\Services\Office::class) && \App\SetuGroups\Services\Office::is((int) $account->admin_id, $chat->phone_key)) {
            return;
        }
        $lead = CrmBridge::findLeadForPhone($chat->phone_key, $account);
        if (! $lead && $allowCreate && $chat->phone) {
            $lead = CrmBridge::createLead($account, $chat->phone, $chat->name, ['direction' => $direction]);
        }
        if ($lead) {
            $chat->lead_id = $lead->id;
            $chat->contact_id = $lead->{config('walite.crm.lead_contact_column')} ?? null;
            $chat->save();
        }
    }

    protected function message(WaLiteAccount $account, array $m): void
    {
        if (empty($m['id']) || empty($m['jid'])) {
            return;
        }
        $fromMe = (bool) ($m['from_me'] ?? false);
        $history = (bool) ($m['history'] ?? false);
        $sentAt = Carbon::createFromTimestamp((int) ($m['timestamp'] ?? time()));
        // A customer's message that arrived while the number was offline comes through the
        // history sync, but it is new to us: treat it as live (lead, unread, timeline, webhook).
        if ($history && ! $fromMe && $this->missedWhileOffline($account, $sentAt)) {
            $history = false;
        }

        $stored = null;   // [chat, message] for automation, set when a new message is saved
        DB::transaction(function () use ($account, $m, $fromMe, $history, $sentAt, &$stored) {
            $existing = WaLiteMessage::where('account_id', $account->id)->where('wa_message_id', $m['id'])->lockForUpdate()->first();
            if ($existing) {
                // Already stored (e.g. sent from the CRM a moment ago) — only refresh status.
                if (! empty($m['status'])) {
                    $this->applyStatus($account, (string) $m['id'], (string) $m['status']);
                }

                return;
            }

            $chat = $this->chatFor($account, $m['jid'], $m['phone'] ?? null, $m['push_name'] ?? null, $fromMe);
            // A new number becomes a lead (history imports never do; numbers we write to first only when switched on).
            // The lead goes to the pipeline of the WhatsApp number it wrote to (CrmBridge::newLeadRoute).
            if (! $chat->lead_id && ! $history && LeadSettings::shouldCreate($account, $fromMe, $chat->phone_key)) {
                $this->linkLead($chat, $account, true, $fromMe ? 'out' : 'in');
            }

            $message = new WaLiteMessage([
                'account_id' => $account->id,
                'chat_id' => $chat->id,
                'wa_message_id' => $m['id'],
                'from_me' => $fromMe,
                'type' => substr((string) ($m['type'] ?? 'text'), 0, 20),
                'body' => $m['text'] ?? null,
                'status' => $m['status'] ?? null,
                'is_history' => $history,
                'sent_at' => $sentAt,
            ]);
            if (! empty($m['quoted']['id'])) {
                $message->quoted_wa_id = substr((string) $m['quoted']['id'], 0, 100);
                $message->quoted_type = isset($m['quoted']['type']) ? substr((string) $m['quoted']['type'], 0, 20) : null;
                $message->quoted_text = isset($m['quoted']['text']) ? mb_substr((string) $m['quoted']['text'], 0, 2000) : null;
            }
            if (! empty($m['media'])) {
                $media = (array) $m['media'];
                $message->media_mime = $media['mimetype'] ?? null;
                $message->media_name = isset($media['filename']) ? mb_substr($media['filename'], 0, 250) : null;
                $message->media_size = $media['size'] ?? null;
                if (! empty($media['path'])) {
                    $message->media_path = $this->storeMedia($account, $media['path']);
                }
            }
            $message->save();

            if (! $chat->last_message_at || $sentAt->gte($chat->last_message_at)) {
                $chat->last_message_at = $sentAt;
                $chat->last_message_preview = ($fromMe ? 'You: ' : '').$message->preview();
            }
            if (! $fromMe && ! $history) {
                $chat->unread_count++;
            }
            $chat->save();

            if ($chat->lead_id) {
                CrmBridge::writeTimeline((int) $chat->lead_id, $message, $account, $chat->name);
            }
            $stored = [$chat, $message];
        });

        // Salesbot / broadcast replies — only live incoming messages, never history or our own,
        // and not to a missed message that is already old (a bot answering hours later reads wrong).
        $fresh = $sentAt->gte(now()->subMinutes(max(1, (int) config('walite.bot_reply_max_age_minutes', 30))));
        if ($stored && ! $fromMe && ! $history && $fresh) {
            \App\WaLite\Automation\Engine::onInbound($account, $stored[0]->fresh(), $stored[1]);
        }
    }

    /**
     * Sent after this number was linked to the CRM, and recently: the customer wrote while the
     * phone / gateway was offline, so it is news, not an old chat being imported.
     */
    protected function missedWhileOffline(WaLiteAccount $account, Carbon $sentAt): bool
    {
        $days = (int) config('walite.missed_message_days', 7);
        if ($days <= 0 || ! $account->created_at) {
            return false;
        }

        return $sentAt->gte($account->created_at) && $sentAt->gte(now()->subDays($days)) && $sentAt->lte(now()->addMinutes(5));
    }

    protected function storeMedia(WaLiteAccount $account, string $gatewayPath): ?string
    {
        $bytes = $this->gateway->downloadMedia($gatewayPath);
        if ($bytes === null) {
            return null;
        }
        $path = 'walite/'.$account->id.'/'.date('Y/m').'/'.Str::random(8).'-'.basename($gatewayPath);
        Storage::disk(config('walite.media_disk', 'local'))->put($path, $bytes);

        return $path;
    }

    /** Record a message the CRM just sent through the gateway. */
    public function recordOutgoing(WaLiteAccount $account, array $sent, ?string $text, ?array $upload, int $userId, ?array $quoted = null): WaLiteMessage
    {
        return DB::transaction(function () use ($account, $sent, $text, $upload, $userId, $quoted) {
            $chat = $this->chatFor($account, $sent['jid'], $sent['phone'] ?? null, null, true);
            if (! $chat->lead_id && LeadSettings::shouldCreate($account, true, $chat->phone_key)) {
                $this->linkLead($chat, $account, true, 'out');
            }
            $message = WaLiteMessage::where('account_id', $account->id)->where('wa_message_id', $sent['id'])->lockForUpdate()->first();
            $isNew = ! $message;
            $message = $message ?: new WaLiteMessage([
                'account_id' => $account->id,
                'chat_id' => $chat->id,
                'wa_message_id' => $sent['id'],
                'from_me' => true,
                'sent_at' => Carbon::createFromTimestamp((int) ($sent['timestamp'] ?? time())),
            ]);
            $message->sent_by_user_id = $userId;
            $message->status = $message->status ?: 'sent';
            $early = Cache::pull("walite:status:{$account->id}:{$sent['id']}");
            if ($early && (self::STATUS_RANK[$early] ?? -1) > (self::STATUS_RANK[(string) $message->status] ?? -1)) {
                $message->status = $early;
            }
            if ($isNew) {
                $message->body = $text;
                $message->type = $upload['type'] ?? 'text';
            }
            // Sent as a reply: remember which message it answers (unless WhatsApp's echo already did).
            if ($quoted && ! $message->quoted_wa_id) {
                $message->quoted_wa_id = $quoted['quoted_wa_id'];
                $message->quoted_type = $quoted['quoted_type'];
                $message->quoted_text = $quoted['quoted_text'];
            }
            if ($upload) {
                $message->media_path = $upload['path'];
                $message->media_mime = $upload['mime'];
                $message->media_name = $upload['name'];
                $message->media_size = $upload['size'];
            }
            $message->save();

            $chat->last_message_at = $message->sent_at;
            $chat->last_message_preview = 'You: '.$message->preview();
            $chat->unread_count = 0;
            $chat->save();

            if ($isNew && $chat->lead_id) {
                CrmBridge::writeTimeline((int) $chat->lead_id, $message, $account, $chat->name);
            }

            return $message;
        });
    }
}
