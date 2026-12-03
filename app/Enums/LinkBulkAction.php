<?php

declare(strict_types=1);

namespace App\Enums;

enum LinkBulkAction: string
{
    case Enable = 'enable';
    case Disable = 'disable';
    case Delete = 'delete';
}
