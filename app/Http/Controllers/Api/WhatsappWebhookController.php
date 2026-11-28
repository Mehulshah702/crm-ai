<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappMessage;
use App\Services\NotificationService;
use App\Services\WhatsappApiService;
use App\Services\WhatsappReplyAutomationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Receives inbound WhatsApp events (customer replies) from MSG91 and stores
 * them as inbound rows in `whatsapp_messages` so they thread into the lead
 * panel's WhatsApp tab.
 *
 * Attribution (the hard part, because numbers and emails can be shared):
 *   - Tenant  → resolved from `integratedNumber` (the business WhatsApp number)
 *               via WhatsAppAccount → admin_id. This is the ONLY safe tenant
 *               discriminator; all phone matching is scoped to it so a reply
 *               can never surface under another admin's lead.
 *   - Lead    → 1) exact: the outbound message whose provider_message_id
 *               (MSG91 request_id) equals the reply's `requestId`;
 *               2) else the most recent outbound to that number in the tenant;
 *               3) else every lead of the matching contact(s) in the tenant.
 */
class WhatsappWebhookController extends Controller
{
    /**
     * Handle an incoming MSG91 WhatsApp webhook call.
     *
     * Intentionally unauthenticated — MSG91 calls it directly with no app creds.
     */
    public function handle(Request $request): JsonResponse
    {
        try {
            $p = $request->all();

            Log::info('MSG91 WhatsApp webhook received', [
                'ip'      => $request->ip(),
                'payload' => $p,
            ]);

            $customerNumber = $this->digits((string) ($p['customerNumber'] ?? ''));

            // No sender → nothing to attribute (e.g. a pure status callback).
            if ($customerNumber === '') {
                Log::info('WhatsApp inbound: skipped, payload carries no customerNumber (status callback or probe).');

                return response()->json(['success' => true, 'skipped' => 'no_sender'], 200);
            }

            $integrated  = $this->digits((string) ($p['integratedNumber'] ?? ''));
            $inboundId   = $p['uuid'] ?? null;        // wamid of THIS reply
            $requestId   = $p['requestId'] ?? null;   // request_id of the original send
            $replyToId   = $p['replyMsgId'] ?? null;  // wamid of the message replied to
            $contentType = strtolower((string) ($p['contentType'] ?? $p['messageType'] ?? 'text'));
            $body        = $this->extractBody($p, $contentType);
            $when        = $this->parseTimestamp($p['ts'] ?? $p['requestedAt'] ?? null);

            $adminId = $this->resolveAdminId($integrated);
            \App\TransactionLog\TxLog::company($adminId ? (int) $adminId : null);   // shown on the Transaction logs page

            // The tenant is resolved from the business number alone, so a number
            // that matches no WhatsAppAccount silently orphans every reply on it.
            // Worth a warning rather than a quiet null.
            if (!$adminId) {
                Log::warning("WhatsApp inbound: no WhatsAppAccount matches business number {$integrated} — the reply cannot be attributed to a tenant.");
            }

            $targets = $this->resolveTargets($adminId, $customerNumber, $requestId, $when);

            // Nothing matched — keep one audit row so the message is never lost.
            if (empty($targets)) {
                Log::warning("WhatsApp inbound: no lead or contact matched {$customerNumber} for admin " . ($adminId ?? 'null') . ' — storing an unattributed audit row.');

                $targets = [['admin_id' => $adminId, 'lead_id' => null, 'contact_id' => null]];
            }

            // The decisive line when "the reply never showed up": it names the
            // exact lead the message is about to be filed under. A phone number
            // shared across duplicate leads lands on the lead of the most recent
            // outbound, which is often not the thread being watched.
            Log::info('WhatsApp inbound: attributed', [
                'from'     => $customerNumber,
                'to'       => $integrated,
                'admin_id' => $adminId,
                'targets'  => array_map(fn ($t) => ['lead' => $t['lead_id'], 'contact' => $t['contact_id']], $targets),
                'body'     => mb_substr($body, 0, 120),
            ]);

            $meta = [
                'reply_to_msg_id' => $replyToId,
                'request_id'      => $requestId,
                'customer_name'   => $p['customerName'] ?? null,
                'content_type'    => $contentType,
            ] + $this->captureInboundMedia($p, $contentType, $adminId);

            $stored = 0;
            foreach ($targets as $t) {
                $stored += $this->storeInbound($t, $customerNumber, $body, $inboundId, $meta, $p['templateName'] ?? null, $when) ? 1 : 0;
            }

            Log::info("WhatsApp inbound: stored {$stored} row(s) for {$customerNumber}.");

            return response()->json(['success' => true, 'stored' => $stored], 200);
        } catch (Throwable $e) {
            Log::error('MSG91 WhatsApp webhook failed: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json(['success' => false, 'message' => 'Failed to process webhook.'], 500);
        }
    }

    /**
     * Resolve the owning admin/tenant from the business (integrated) number.
     */
    private function resolveAdminId(string $integratedDigits): ?int
    {
        if ($integratedDigits === '') return null;

        $last10 = substr($integratedDigits, -10);
        $account = WhatsAppAccount::where('integrated_number', 'like', '%' . $last10)->first();

        return $account?->admin_id;
    }

    /**
     * Resolve the single [admin_id, lead_id, contact_id] target this reply
     * belongs to. A phone number is shared across many leads, so the reply is
     * routed to the specific send it answers — NOT just "any lead with this
     * number".
     *
     * @return array<int, array{admin_id:?int, lead_id:?int, contact_id:?int}>
     */
    private function resolveTargets(?int $adminId, string $customerDigits, ?string $requestId, Carbon $replyAt): array
    {
        $last10 = substr($customerDigits, -10);

        // 1) Exact link: the customer quote-replied a specific message, so MSG91
        //    echoes its request_id. Match it to the outbound message we logged.
        //    request_id is globally unique, so it also recovers the tenant.
        if ($requestId) {
            $exact = WhatsappMessage::where('direction', 'outbound')
                ->where('provider_message_id', $requestId)
                ->where('phone', 'like', '%' . $last10)
                ->when($adminId, fn($q) => $q->where('admin_id', $adminId))
                ->latest('id')
                ->first();

            if ($exact) {
                return [[
                    'admin_id'   => $exact->admin_id ?? $adminId,
                    'lead_id'    => $exact->lead_id,
                    'contact_id' => $exact->contact_id,
                ]];
            }
        }

        // Phone-only matching is tenant-scoped to avoid cross-admin leakage.
        if (!$adminId) {
            return [];
        }

        // 2) Free-form reply (no request_id): route to the MOST RECENT actual
        //    send to this number that preceded the reply. The authoritative
        //    source is bulk_whatsapp_recipients (written synchronously at send
        //    time, so it always carries the correct lead + stage + pipeline —
        //    unlike the queue-written whatsapp_messages log, which can lag).
        $recent = $this->mostRecentSendTarget($adminId, $last10, $replyAt);
        if ($recent) {
            return [$recent];
        }

        // 3) Customer messaged first — no prior send to anchor to. Attach to the
        //    most recently active lead of the matching contact in this tenant.
        $contactIds = ContactCompanyPhone::whereNull('company_id')
            ->where('phone', 'like', '%' . $last10)
            ->pluck('contact_id')
            ->unique();

        if ($contactIds->isEmpty()) {
            return [];
        }

        $contactIds = Contact::whereIn('id', $contactIds)
            ->where('admin_id', $adminId)
            ->pluck('id');

        if ($contactIds->isEmpty()) {
            return [];
        }

        $lead = Lead::whereIn('contact_id', $contactIds)
            ->where('admin_id', $adminId)
            ->orderByDesc('updated_at')
            ->first();

        if ($lead) {
            return [['admin_id' => $adminId, 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id]];
        }

        // Contact with this number exists but has no lead — keep it at contact level.
        return [['admin_id' => $adminId, 'lead_id' => null, 'contact_id' => $contactIds->first()]];
    }

    /**
     * The lead/contact of the most recent send to this number (within the
     * tenant) that happened at or before the reply. Considers both campaign
     * sends (bulk_whatsapp_recipients — the complete, authoritative record) and
     * any other outbound we logged (automation), and returns whichever is later.
     *
     * @return array{admin_id:int, lead_id:?int, contact_id:?int}|null
     */
    private function mostRecentSendTarget(int $adminId, string $last10, Carbon $replyAt): ?array
    {
        $best   = null;
        $bestAt = null;

        $recipient = \App\Models\BulkWhatsappRecipient::where('phone', 'like', '%' . $last10)
            ->whereNotNull('lead_id')
            ->whereHas('batch', fn($q) => $q->where('admin_id', $adminId))
            ->where(fn($q) => $q->whereNull('sent_at')->orWhere('sent_at', '<=', $replyAt))
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        if ($recipient) {
            $best   = ['admin_id' => $adminId, 'lead_id' => $recipient->lead_id, 'contact_id' => $recipient->contact_id];
            $bestAt = $recipient->sent_at ?? $recipient->created_at;
        }

        $message = WhatsappMessage::where('direction', 'outbound')
            ->where('admin_id', $adminId)
            ->where('phone', 'like', '%' . $last10)
            ->whereNotNull('lead_id')
            ->where(fn($q) => $q->whereNull('sent_at')->orWhere('sent_at', '<=', $replyAt))
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->first();

        if ($message) {
            $messageAt = $message->sent_at ?? $message->created_at;
            if (!$best || ($messageAt && $bestAt && $messageAt->greaterThan($bestAt))) {
                $best = ['admin_id' => $adminId, 'lead_id' => $message->lead_id, 'contact_id' => $message->contact_id];
            }
        }

        return $best;
    }

    /**
     * Persist one inbound row, de-duplicating webhook retries by (wamid, lead).
     */
    private function storeInbound(array $target, string $phone, string $body, ?string $wamid, array $meta, ?string $templateName, Carbon $when): bool
    {
        if ($wamid) {
            $dupQuery = WhatsappMessage::where('provider_message_id', $wamid)
                ->where('direction', 'inbound');

            $target['lead_id'] === null
                ? $dupQuery->whereNull('lead_id')
                : $dupQuery->where('lead_id', $target['lead_id']);

            if ($dupQuery->exists()) {
                // A webhook retry, not a new message. Logged because from the
                // outside it looks identical to "the reply was dropped".
                Log::info("WhatsApp inbound: {$wamid} already stored for lead " . ($target['lead_id'] ?? 'none') . ' — duplicate delivery ignored.');

                return false;
            }
        }

        $msg = new WhatsappMessage([
            'admin_id'            => $target['admin_id'],
            'lead_id'             => $target['lead_id'],
            'contact_id'          => $target['contact_id'],
            'phone'               => $phone,
            'direction'           => 'inbound',
            'source'              => 'reply',
            'template_name'       => $templateName,
            'body'                => $body,
            'status'              => 'received',
            'provider_message_id' => $wamid,
            'meta'                => $meta,
            'sent_at'             => $when,
        ]);

        // Preserve the real message time for chronological ordering/display.
        $msg->timestamps = false;
        $msg->created_at = $when;
        $msg->updated_at = $when;
        $msg->save();

        Log::info("WhatsApp inbound: saved message #{$msg->id} on lead " . ($target['lead_id'] ?? 'none') . ' (contact ' . ($target['contact_id'] ?? 'none') . ').');

        // Answer the reply automatically when an active Reply Automation covers
        // it. Runs on the genuinely-new row only, for the same reason as the
        // notification below, and swallows its own errors so an automation
        // problem can never fail this webhook.
        WhatsappReplyAutomationService::handleInbound($msg);

        // Raise an in-app notification for the navbar bell. Only fires on a
        // genuinely-new inbound row (webhook retries are dropped above), so it
        // never double-notifies. A null lead_id becomes an admin-only
        // "unattributed reply" so nothing is silently lost.
        $customerName = $meta['customer_name'] ?? null;
        NotificationService::raise([
            'admin_id'   => $target['admin_id'],
            'channel'    => 'whatsapp',
            'type'       => 'whatsapp_reply',
            'lead_id'    => $target['lead_id'],
            'contact_id' => $target['contact_id'],
            'title'      => 'New WhatsApp reply' . ($customerName ? ' from ' . $customerName : ''),
            'body'       => $body,
            'meta'       => [
                'customer_name' => $customerName,
                'phone'         => $phone,
            ],
        ]);

        return true;
    }

    /** Inbound content types that carry a file worth showing in the thread. */
    private const MEDIA_CONTENT_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    /** Refuse anything larger than this rather than fill the disk from a webhook. */
    private const MEDIA_MAX_BYTES = 25 * 1024 * 1024;

    private const MEDIA_EXTENSIONS = [
        'image/jpeg' => 'jpg',  'image/png'  => 'png',  'image/webp' => 'webp',
        'image/gif'  => 'gif',  'video/mp4'  => 'mp4',  'video/3gpp' => '3gp',
        'video/quicktime' => 'mov', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg',
        'audio/aac'  => 'aac',  'audio/amr'  => 'amr',  'application/pdf' => 'pdf',
    ];

    /**
     * Pull down the file on a media reply and park it under public/whatsapp-media,
     * returning the meta keys the chat thread renders from.
     *
     * The copy is deliberate: MSG91 hands us a link on its own CDN, and those
     * links expire — rendering straight from it would give a thread that works
     * today and shows broken images next month. Downloading once at receipt is
     * the only way the message stays viewable, and it mirrors what the outbound
     * composer already does with attachments.
     *
     * Best-effort throughout. A reply must still be stored (and still notify)
     * when the media cannot be fetched, so every failure degrades to "we know a
     * file was sent, we just don't have it" rather than dropping the message.
     *
     * @return array{media_type?:string, media_url?:string, media_name?:string, media_source_url?:string, media_error?:string}
     */
    private function captureInboundMedia(array $p, string $contentType, ?int $adminId): array
    {
        if (!in_array($contentType, self::MEDIA_CONTENT_TYPES, true)) {
            return [];
        }

        // Recorded even when the fetch fails, so the thread can say "an image
        // was sent" instead of silently showing nothing.
        $out = ['media_type' => $contentType];

        $remote = trim((string) ($p['url'] ?? ''));
        if ($remote === '') {
            // Worth knowing about: it means this provider puts the link
            // somewhere else in the payload and this needs revisiting.
            Log::warning('WhatsApp inbound media had no url in the payload', [
                'content_type' => $contentType,
                'payload_keys' => array_keys($p),
            ]);

            return $out + ['media_error' => 'no_url_in_payload'];
        }

        $out['media_source_url'] = $remote;

        $authKey = $adminId
            ? WhatsAppAccount::where('admin_id', $adminId)->value('auth_key')
            : null;

        // The webhook is unauthenticated, so this URL is attacker-controllable —
        // never let it aim the server at its own network.
        if (!(new WhatsappApiService($authKey))->isFetchableUrl($remote)) {
            Log::warning('WhatsApp inbound media url rejected as unfetchable', ['url' => $remote]);
            return $out + ['media_error' => 'unfetchable_url'];
        }

        try {
            $response = Http::timeout(20)->withOptions(['allow_redirects' => true])->get($remote);

            // Some providers gate media behind the account key.
            if (in_array($response->status(), [401, 403], true) && $authKey) {
                $response = Http::timeout(20)
                    ->withHeaders(['authkey' => $authKey])
                    ->withOptions(['allow_redirects' => true])
                    ->get($remote);
            }

            if (!$response->successful()) {
                Log::warning('WhatsApp inbound media fetch failed', [
                    'url'    => $remote,
                    'status' => $response->status(),
                ]);

                return $out + ['media_error' => 'http_' . $response->status()];
            }

            $bytes = $response->body();
            if ($bytes === '' || strlen($bytes) > self::MEDIA_MAX_BYTES) {
                return $out + ['media_error' => $bytes === '' ? 'empty_file' : 'too_large'];
            }

            $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $name = $this->nonEmpty($p['filename'] ?? null);
            $ext  = self::MEDIA_EXTENSIONS[$mime]
                ?? ($name ? strtolower(pathinfo($name, PATHINFO_EXTENSION)) : '')
                ?: 'bin';

            $destDir = public_path('whatsapp-media');
            if (!file_exists($destDir)) {
                mkdir($destDir, 0755, true);
            }

            $fileName = 'in_' . time() . '_' . mt_rand(1000, 9999) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);
            file_put_contents($destDir . DIRECTORY_SEPARATOR . $fileName, $bytes);

            $out['media_url']  = asset('whatsapp-media/' . $fileName);
            $out['media_name'] = $name ?: ucfirst($contentType);

            return $out;
        } catch (Throwable $e) {
            Log::warning('WhatsApp inbound media capture failed: ' . $e->getMessage(), ['url' => $remote]);
            return $out + ['media_error' => 'exception'];
        }
    }

    /**
     * Human-readable body for the reply, handling non-text content types.
     */
    private function extractBody(array $p, string $contentType): string
    {
        $text = trim((string) ($p['text'] ?? ''));
        if ($text !== '') {
            return $text;
        }

        switch ($contentType) {
            case 'image':       return $this->nonEmpty($p['caption'] ?? null) ?? '[image]';
            case 'video':       return $this->nonEmpty($p['caption'] ?? null) ?? '[video]';
            case 'audio':       return '[audio message]';
            case 'document':    return $this->nonEmpty($p['filename'] ?? null) ? '[document: ' . $p['filename'] . ']' : '[document]';
            case 'location':    return '[location shared]';
            case 'button':      return $this->nonEmpty($p['button'] ?? null) ?? '[button reply]';
            case 'interactive': return is_string($p['interactive'] ?? null) && $p['interactive'] !== '' ? $p['interactive'] : '[interactive reply]';
            case 'reaction':    return $this->nonEmpty($p['reaction'] ?? null) ? '[reacted: ' . $p['reaction'] . ']' : '[reaction]';
            default:            return '[unsupported message]';
        }
    }

    private function nonEmpty($value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        return $value !== '' ? $value : null;
    }

    private function parseTimestamp($raw): Carbon
    {
        if (empty($raw)) {
            return now();
        }
        try {
            return Carbon::parse($raw);
        } catch (Throwable $e) {
            return now();
        }
    }

    private function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }
}
