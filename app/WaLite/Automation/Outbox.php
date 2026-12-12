<?php

namespace App\WaLite\Automation;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends automated WhatsApp Lite messages (Salesbot, broadcasts, templates with
 * a saved attachment) and fills the placeholders the template editor offers.
 */
class Outbox
{
    public const PLACEHOLDERS = [
        'contact_name' => 'Contact name',
        'first_name' => 'First name',
        'lead_title' => 'Lead title',
        'company_name' => 'Company',
        'stage' => 'Stage',
        'owner_name' => 'Responsible user',
        'my_name' => 'Your name',
        'my_phone' => 'Your WhatsApp number',
        'today' => "Today's date",
    ];

    /**
     * @param  array|null  $media  ['path' => on the WaLite media disk, 'mime' => ..., 'name' => ...]
     */
    public static function send(WaLiteAccount $account, string $to, ?string $text, ?array $media, string $automation, ?int $leadId = null, int $userId = 0): WaLiteMessage
    {
        if ($account->trashed() || ! $account->is_active) {
            throw new RuntimeException('The WhatsApp number "'.$account->name.'" is switched off or removed.');
        }
        if (! $account->isConnected()) {
            throw new RuntimeException('The WhatsApp number "'.$account->name.'" is not connected.');
        }
        $text = $text !== null ? trim($text) : null;
        $payload = null;
        $upload = null;
        if ($media && ! empty($media['path'])) {
            $disk = Storage::disk(config('walite.media_disk', 'local'));
            if (! $disk->exists($media['path'])) {
                throw new RuntimeException('The attachment "'.($media['name'] ?? 'file').'" is missing.');
            }
            $mime = $media['mime'] ?: 'application/octet-stream';
            $type = Str::startsWith($mime, 'image/') ? 'image' : (Str::startsWith($mime, 'video/') ? 'video' : (Str::startsWith($mime, 'audio/') ? 'audio' : 'document'));
            // No 'store': this file is an attachment the CRM owns (template, broadcast, Salesbot) and sends again and again.
            // The message just points at it, so no second copy is made anywhere, however many people receive it.
            // On a local disk the gateway gets the file's path (GatewayClient::send: from disk, or read there), so the
            // brochure is never loaded into PHP's memory either.
            $local = config('filesystems.disks.'.config('walite.media_disk', 'local').'.driver') === 'local';
            $payload = $local
                ? ['file' => $disk->path($media['path']), 'mimetype' => $mime, 'filename' => $media['name'] ?: 'file']
                : ['base64' => base64_encode($disk->get($media['path'])), 'mimetype' => $mime, 'filename' => $media['name'] ?: 'file'];
            $upload = ['type' => $type, 'path' => $media['path'], 'mime' => $mime, 'name' => mb_substr($media['name'] ?: 'file', 0, 250), 'size' => (int) $disk->size($media['path'])];
        }
        if (($text === null || $text === '') && ! $payload) {
            throw new RuntimeException('Nothing to send.');
        }

        $gateway = app(GatewayClient::class);
        $sent = $gateway->send($account, $to, $text === '' ? null : $text, $payload);
        if (empty($sent['id']) || empty($sent['jid'])) {
            throw new RuntimeException('WhatsApp did not confirm the message.');
        }
        $message = app(MessageIngestor::class)->recordOutgoing($account, $sent, $text === '' ? null : $text, $upload, $userId);
        $message->forceFill(['automation' => mb_substr($automation, 0, 40)])->saveQuietly();

        $chat = $message->chat;
        if ($leadId && $chat && ! $chat->lead_id) {
            $lead = CrmBridge::lead($leadId);
            $chat->update(['lead_id' => $leadId, 'contact_id' => $lead->{config('walite.crm.lead_contact_column')} ?? null]);
            CrmBridge::writeTimeline($leadId, $message, $account, $chat->name);
        }

        return $message;
    }

    /** Replace {placeholders} for one lead (any may be missing). */
    public static function fill(?string $text, ?int $leadId, ?WaLiteAccount $account = null, ?string $fallbackName = null): string
    {
        $text = (string) $text;
        if (! str_contains($text, '{')) {
            return $text;
        }
        $v = self::values($leadId, $account, $fallbackName);

        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $v) ? $v[$m[1]] : $m[0], $text);
    }

    public static function values(?int $leadId, ?WaLiteAccount $account = null, ?string $fallbackName = null): array
    {
        $lead = $leadId ? DB::table('leads')->where('id', $leadId)->first() : null;
        $contact = $lead && $lead->contact_id ? DB::table('contacts')->where('id', $lead->contact_id)->first() : null;
        $company = $contact ? DB::table('contact_companies')->where('contact_id', $contact->id)->value('name') : null;
        $name = $contact && $contact->name && $contact->name !== 'Unknown' ? $contact->name : ($fallbackName ?: '');
        $owner = $lead && $lead->assigned_to ? DB::table('users')->where('id', $lead->assigned_to)->value('name') : null;
        $me = $account && $account->user_id ? DB::table('users')->where('id', $account->user_id)->value('name') : null;
        $stage = $lead ? DB::table(config('walite.crm.stages_table', 'pipleline_stages'))->where('id', $lead->stage_id)->value('name') : null;

        return [
            'contact_name' => $name ?: 'there',
            'first_name' => $name ? strtok($name, ' ') : 'there',
            'lead_title' => $lead->title ?? '',
            'company_name' => $company ?: '',
            'stage' => $stage ? ucwords(strtolower($stage)) : '',
            'owner_name' => $owner ?: ($me ?: ''),
            'my_name' => $me ?: ($account->wa_name ?? ''),
            'my_phone' => $account && $account->phone ? '+'.$account->phone : '',
            'today' => now()->format('d M Y'),
        ];
    }
}
