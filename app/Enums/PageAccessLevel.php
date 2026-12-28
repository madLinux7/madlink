<?php

declare(strict_types=1);

namespace App\Enums;

enum PageAccessLevel: string
{
    case None = 'none';
    case Read = 'read';
    case Write = 'write';

    public function allowsRead(): bool
    {
        return $this !== self::None;
    }

    public function allowsWrite(): bool
    {
        return $this === self::Write;
    }

    public function exceeds(self $limit): bool
    {
        return $this->limitedTo($limit) !== $this;
    }

    /** The lower of the two levels. */
    public function limitedTo(self $limit): self
    {
        return match (true) {
            $this->allowsWrite() => $limit,
            $limit->allowsWrite() => $this,
            default => $this === $limit ? $this : self::None,
        };
    }
}
