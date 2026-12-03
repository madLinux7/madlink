<?php

declare(strict_types=1);

namespace App\Enums;

enum AccountRole: string
{
    case Superadmin = 'superadmin';
    case Owner = 'owner';
    case Employee = 'employee';
}
