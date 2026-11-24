<?php

namespace App\Mail;

use App\Models\CompanyDeletionRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Warning to the SetuCRM super admin(s): a company delete was requested; review and approve via the link. */
class CompanyDeleteRequestedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CompanyDeletionRequest $deletion, public ?string $requestedByName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '⚠️ SetuCRM: delete requested for company "'.$this->deletion->company_name.'"');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.company-delete-requested', with: [
            'd' => $this->deletion,
            'by' => $this->requestedByName,
            'url' => $this->deletion->reviewUrl(),
        ]);
    }
}
