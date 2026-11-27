<?php

namespace App\BulkGate\Ops;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the super admins: webhooks of some companies are late, or failing. */
class DeliveryAlertMail extends Mailable
{
    use Queueable;

    /** @param array<int, array{company: string, problem: string, detail: string}> $alerts */
    public function __construct(public array $alerts) {}

    public function envelope(): Envelope
    {
        $n = count($this->alerts);

        return new Envelope(subject: '⚠️ SetuCRM: webhook delivery problem'.($n > 1 ? "s ({$n})" : '').' — '.$this->alerts[0]['company']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.delivery-alert', with: [
            'alerts' => $this->alerts,
            'url' => route('superadmin.delivery-health.index'),
        ]);
    }
}
