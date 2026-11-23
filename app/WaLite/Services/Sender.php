<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Sends a message from the CRM through an employee's linked WhatsApp. */
class Sender
{
    protected $gateway;
    protected $ingestor;

    public function __construct(GatewayClient $gateway, MessageIngestor $ingestor)
    {
        $this->gateway = $gateway;
        $this->ingestor = $ingestor;
    }

    /** $replyTo: an earlier message of the same chat this one answers (sent as a WhatsApp reply). */
    public function send(WaLiteAccount $account, string $to, ?string $text, ?UploadedFile $file = null, ?WaLiteMessage $replyTo = null): WaLiteMessage
    {
        if (! $account->is_active) {
            throw new RuntimeException('This WhatsApp account is switched off.');
        }
        $text = $text !== null ? trim($text) : null;
        if (($text === null || $text === '') && ! $file) {
            throw new RuntimeException('Type a message or attach a file.');
        }

        $media = null;
        $upload = null;
        if ($file) {
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $name = $file->getClientOriginalName() ?: 'file';
            $bytes = file_get_contents($file->getRealPath());
            $type = Str::startsWith($mime, 'image/') ? 'image' : (Str::startsWith($mime, 'video/') ? 'video' : (Str::startsWith($mime, 'audio/') ? 'audio' : 'document'));
            $path = 'walite/'.$account->id.'/'.date('Y/m').'/'.Str::random(8).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            Storage::disk(config('walite.media_disk', 'local'))->put($path, $bytes);
            $media = ['base64' => base64_encode($bytes), 'mimetype' => $mime, 'filename' => $name];
            $upload = ['type' => $type, 'path' => $path, 'mime' => $mime, 'name' => mb_substr($name, 0, 250), 'size' => strlen($bytes)];
        }

        $quoted = $replyTo && $replyTo->wa_message_id ? [
            'id' => $replyTo->wa_message_id,
            'from_me' => (bool) $replyTo->from_me,
            'type' => $replyTo->type,
            'text' => $replyTo->body ?: $replyTo->media_name,
        ] : null;

        $sent = $this->gateway->send($account, $to, $text === '' ? null : $text, $media, $quoted);
        if (empty($sent['id']) || empty($sent['jid'])) {
            throw new RuntimeException('WhatsApp did not confirm the message.');
        }

        $message = $this->ingestor->recordOutgoing($account, $sent, $text === '' ? null : $text, $upload, (int) auth()->id(),
            $replyTo ? QuotedReply::columnsFor($replyTo) : null);
        if (auth()->id()) {
            \App\WaLite\Automation\Engine::onHumanReply($message->chat);   // a person took over: bots step aside
        }

        return $message;
    }
}
