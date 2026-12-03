<?php

declare(strict_types=1);

namespace App\Theming\Assets;

final readonly class ThemeAsset
{
    public function __construct(
        public string $bytes,
        public string $contentType,
        public string $revision,
    ) {}
}
