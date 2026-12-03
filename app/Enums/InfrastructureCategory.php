<?php

declare(strict_types=1);

namespace App\Enums;

enum InfrastructureCategory: string
{
    case Hosting = 'hosting';
    case Database = 'database';
    case Storage = 'storage';
    case Backups = 'backups';
    case Mail = 'mail';
    case Proxy = 'proxy';
    case Monitoring = 'monitoring';
}
