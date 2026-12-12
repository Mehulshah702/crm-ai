<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Http\UploadedFile;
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
            $type = Str::startsWith($mime, 'image/') ? 'image' : (Str::startsWith($mime, 'video/') ? 'video' : (Str::startsWith($mime, 'audio/') ? 'audio' : 'document'));
            // 'store': the gateway keeps the file and answers with where. The CRM writes nothing: one copy, on the gateway.
            // 'file': GatewayClient::send gives the gateway the upload's path (send from disk), or reads it there.
            $media = ['file' => $file->getRealPath(), 'mimetype' => $mime, 'filename' => $name, 'store' => true];
            $upload = ['type' => $type, 'path' => null, 'mime' => $mime, 'name' => mb_substr($name, 0, 250), 'size' => (int) $file->getSize()];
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
        if ($upload) {
            // Where the gateway kept it. Null when it could not (disk full) or is an older gateway that does not say:
            // the message is recorded anyway, the chat then shows the file as "open on phone".
            $upload['path'] = GatewayMedia::ref((string) ($sent['media']['path'] ?? ''));
        }

        $message = $this->ingestor->recordOutgoing($account, $sent, $text === '' ? null : $text, $upload, (int) auth()->id(),
            $replyTo ? QuotedReply::columnsFor($replyTo) : null);
        if (auth()->id()) {
            \App\WaLite\Automation\Engine::onHumanReply($message->chat);   // a person took over: bots step aside
        }

        return $message;
    }
}
