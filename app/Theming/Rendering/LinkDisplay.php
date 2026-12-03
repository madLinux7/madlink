<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

final readonly class LinkDisplay
{
    public function __construct(
        public ?string $id,
        public string $key,
        public string $title,
        public string $url,
        public ?string $thumbnail_url = null,
        public ?string $favicon_url = null,
        public string $thumbnail_position = 'left',
        public string $thumbnail_type = 'rect',
        public string $favicon_position = 'top-left',
        public string $title_position = 'center',
        public bool $hide_title = false,
        public bool $is_top = false,
        public int $sort_order = 0,
        public ?string $custom_css = null,
    ) {}
}
