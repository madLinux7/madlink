<?php

declare(strict_types=1);

namespace App\Enums;

enum InfrastructureStatus: string
{
    case NotUsed = 'not_used';
    case Configured = 'configured';
}
