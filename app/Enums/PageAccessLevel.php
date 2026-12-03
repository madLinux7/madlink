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
}
