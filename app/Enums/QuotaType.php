<?php

declare(strict_types=1);

namespace App\Enums;

enum QuotaType: string
{
    case Pages = 'pages';
    case Links = 'links';
    case StorageBytes = 'storage_bytes';
    case Employees = 'employees';
}
