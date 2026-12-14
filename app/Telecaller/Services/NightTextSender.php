<?php

namespace App\Telecaller\Services;

use App\Models\Lead;

/**
 * How the "thank you for calling" text after a night call actually leaves. One method per channel; each returns null when
 * the text was handed over, or the reason it was not. Tests bind a fake, so nothing real is ever sent from a test.
 */
interface NightTextSender
{
    /** WhatsApp Lite, from the workspace's connected number. */
    public function whatsapp(Lead $lead, string $number, string $text): ?string;

    /** Setu-SMS (never MSG91), from the phone that Setu-SMS chooses. $ref makes a repeat of the same text go out once. */
    public function sms(Lead $lead, string $text, string $ref): ?string;
}
