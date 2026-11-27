<?php

namespace App\BulkGate\Changes;

use RuntimeException;

/** A sync_changes call that cannot be answered; $reason is a stable machine-readable code. */
class ChangeFeedException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** HTTP status for the REST endpoint. */
    public function status(): int
    {
        return match ($this->reason) {
            'change_log_disabled' => 403,
            'cursor_expired' => 410,
            default => 422,
        };
    }
}
