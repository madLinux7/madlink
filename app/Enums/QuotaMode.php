<?php

declare(strict_types=1);

namespace App\Enums;

enum QuotaMode: string
{
    case Inherit = 'inherit';
    case Custom = 'custom';
    case Unlimited = 'unlimited';
}
