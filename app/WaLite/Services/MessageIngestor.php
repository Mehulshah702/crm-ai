<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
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
                $retry = null;
                foreach ((array) ($data['messages'] ?? []) as $m) {
                    try {
                        $this->message($account, self::gatewayMessage($account, (array) $m, (bool) ($data['history'] ?? false)));
                    } catch (\Throwable $e) {
                        if (self::isTransient($e)) {
                            // The rest of the batch is still stored; the webhook answers 503 so the gateway sends it again.
                            $retry = $e;
                            Log::warning('[WaLite] message '.($m['id'] ?? '?').' not stored yet, the gateway will retry: '.$e->getMessage());
                        } else {
                            Log::error('[WaLite] failed to store message '.($m['id'] ?? '?').': '.$e->getMessage());
                        }
                    }
                }
                if ($retry) {
                    throw new IngestRetryException('Some messages could not be stored yet: '.$retry->getMessage(), 0, $retry);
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
            case 'message_status':   // gateway v2 name, list in "updates"
                foreach ((array) ($data['statuses'] ?? $data['updates'] ?? []) as $s) {
                    if (! empty($s['id'])) {
                        $this->applyStatus($account, (string) $s['id'], (string) ($s['status'] ?? ''));
                    }
                }
                break;
        }
    }

    /**
     * Accept both gateway payload shapes. Gateway v2 (wa-gateway/src/normalize.js) sends the text as
     * "body", media as {mime, name, file}, the reply id as "quoted_id" and "history" once per batch;
     * the CRM reads "text", media {mimetype, filename, path}, "quoted" {id} and "history" per message.
     * Without this, every message from v2 was stored with an empty body (blank bubbles).
     */
    public static function gatewayMessage(WaLiteAccount $account, array $m, bool $batchHistory = false): array
    {
        if (! array_key_exists('text', $m) && array_key_exists('body', $m)) {
            $m['text'] = $m['body'];
        }
        if (! array_key_exists('history', $m)) {
            $m['history'] = $batchHistory;
        }
        if (empty($m['quoted']['id']) && ! empty($m['quoted_id'])) {
            $m['quoted'] = ['id' => $m['quoted_id']];
        }
        if (! empty($m['media']) && is_array($m['media'])) {
            $media = $m['media'];
            $media['mimetype'] = $media['mimetype'] ?? $media['mime'] ?? null;
            $media['filename'] = $media['filename'] ?? $media['name'] ?? null;
            if (empty($media['path']) && ! empty($media['file'])) {
                $media['path'] = '/media/'.rawurlencode((string) $account->session_key).'/'.rawurlencode((string) $media['file']);
            }
            $m['media'] = $media;
        }

        return $m;
    }

    /**
     * Whether trying the same message again later can work: a database deadlock, a lock wait timeout,
     * a duplicate key (another request just wrote the same row), or our own "busy" answer.
     * Anything else (bad data, a bug) would fail again, so it is logged and not retried.
     */
    public static function isTransient(\Throwable $e): bool
    {
        if ($e instanceof IngestRetryException) {
            return true;
        }
        if ($e instanceof QueryException) {
            return in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205, 1062], true)   // deadlock, lock wait timeout, duplicate entry
                || (string) $e->getCode() === '40001';                                  // serialization failure
        }

        return false;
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
            try {
                $chat = WaLiteChat::create([
                    'account_id' => $account->id,
                    'jid' => $jid,
                    'phone' => $phone,
                    'phone_key' => CrmBridge::phoneKey($phone),
                    'name' => $fromMe ? null : $pushName,
                ]);
            } catch (QueryException $e) {
                // Another request made this very chat a moment ago (one chat per number + jid). Use theirs
                // instead of losing the message. A locking read: a plain one would show this transaction's
                // older snapshot, which does not have their row yet.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $chat = WaLiteChat::where('account_id', $account->id)->where('jid', $jid)->lockForUpdate()->first() ?? throw $e;
            }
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

        // The lead this chat was linked to may have been deleted since (one lead, a bulk delete, a
        // contact delete, raw SQL: none of them touch walite_chats). Drop the dead link, so the number
        // is linked to its current lead below, or gets a new one from the caller (see message()).
        if ($chat->lead_id && ! CrmBridge::leadExists($chat->lead_id)) {
            $chat->lead_id = null;
            $chat->contact_id = null;
            $chat->save();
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

    /**
     * Run $fn while holding this customer's lock, so two messages of one customer (even on two of our
     * numbers) are never stored at the same moment. Without it both see "no lead yet" and make one each,
     * or both try to create the same chat and one message is lost. Taken BEFORE the transaction opens and
     * released after it commits: the next message then sees everything the first one wrote.
     *
     * Numbers whose phone is not known yet (privacy ids) are locked per chat id instead.
     * If the cache cannot lock at all, messages are still stored, just without this protection.
     *
     * @throws IngestRetryException when the customer's previous message is still being stored after the wait
     */
    protected function serialized(WaLiteAccount $account, ?string $phone, ?string $jid, callable $fn)
    {
        $who = CrmBridge::phoneKey($phone) ?: 'jid-'.md5($account->id.'|'.$jid);
        try {
            $lock = Cache::lock('walite:customer:'.(int) $account->admin_id.':'.$who, 30);
        } catch (\Throwable $e) {
            Log::warning('[WaLite] no ingest lock available, storing without it: '.$e->getMessage());

            return $fn();
        }
        try {
            $lock->block((int) config('walite.ingest_lock_wait', 10));
        } catch (LockTimeoutException $e) {
            throw new IngestRetryException('Another message of this customer is still being stored.', 0, $e);
        }
        try {
            return $fn();
        } finally {
            $lock->release();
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

        $stored = $this->serialized($account, $m['phone'] ?? null, $m['jid'], fn () => $this->storeMessage($account, $m, $fromMe, $history));

        // Salesbot / broadcast replies — only live incoming messages, never history or our own, and not to a
        // missed message that is already old (a bot answering hours later reads wrong).
        // After the lock is released: a bot may send messages, which must not hold up the customer's next one.
        $fresh = $sentAt->gte(now()->subMinutes(max(1, (int) config('walite.bot_reply_max_age_minutes', 30))));
        if ($stored && ! $fromMe && ! $history && $fresh) {
            \App\WaLite\Automation\Engine::onInbound($account, $stored[0]->fresh(), $stored[1]);
        }
    }

    /** @return array|null [chat, message] when a new message was saved */
    protected function storeMessage(WaLiteAccount $account, array $m, bool $fromMe, bool $history): ?array
    {
        $stored = null;   // [chat, message] for automation, set when a new message is saved
        $sentAt = Carbon::createFromTimestamp((int) ($m['timestamp'] ?? time()));
        // A few attempts: MySQL may pick this transaction as the victim of a deadlock with another one.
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
        }, 3);

        return $stored;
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

        // The first minutes after linking are WhatsApp's initial history import, never "missed" messages.
        $linkedAt = $account->created_at->copy()->addMinutes(max(0, (int) config('walite.missed_message_link_grace_minutes', 30)));

        return $sentAt->gte($linkedAt) && $sentAt->gte(now()->subDays($days)) && $sentAt->lte(now()->addMinutes(5));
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
        // Same lock as an incoming message of this customer (they can arrive together: our reply and their next message).
        try {
            return $this->serialized($account, $sent['phone'] ?? null, $sent['jid'] ?? null, fn () => $this->storeOutgoing($account, $sent, $text, $upload, $userId, $quoted));
        } catch (IngestRetryException $e) {
            // The message has already gone out through WhatsApp. Record it anyway rather than report a failure
            // for something that was sent (only reached when the lock stayed busy for the whole wait).
            Log::warning('[WaLite] recording a sent message without the customer lock: '.$e->getMessage());

            return $this->storeOutgoing($account, $sent, $text, $upload, $userId, $quoted);
        }
    }

    protected function storeOutgoing(WaLiteAccount $account, array $sent, ?string $text, ?array $upload, int $userId, ?array $quoted): WaLiteMessage
    {
        // The gateway returns the text as it went out (a bare "example.com" becomes "https://example.com" for the
        // link preview card): store that, so the CRM shows what the customer received.
        if (isset($sent['text']) && is_string($sent['text']) && $sent['text'] !== '') {
            $text = $sent['text'];
        }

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
        }, 3);
    }
}
