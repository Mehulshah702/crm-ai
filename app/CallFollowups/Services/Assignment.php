<?php

namespace App\CallFollowups\Services;

/** The assigner's answer: who (or nobody), the plain reason, and how it was decided (auto | owner | manager). */
final class Assignment
{
    public function __construct(
        public readonly ?int $userId,
        public readonly string $reason,
        public readonly ?string $by,
    ) {
    }

    public static function nobody(string $reason): self
    {
        return new self(null, $reason, null);
    }
}
