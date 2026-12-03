<?php

declare(strict_types=1);

namespace App\Enums;

enum LinkType: string
{
    case LinkButton = 'link_button';
    case LinkTile = 'link_tile';
}
