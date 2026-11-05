<?php

namespace App\Telecaller\Services;

use RuntimeException;

/**
 * An event SetuCRM cannot file as sent (no workspace for its company, sync paused, a body it
 * can't use). Answered with a 4xx, so Telecaller marks it Failed instead of retrying; it can be
 * retried there once the cause is fixed.
 */
class Refusal extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
