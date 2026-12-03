<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

final readonly class PageDisplay
{
    /**
     * @param  array<string, mixed>  $theme_config
     * @param  list<array{platform: string, url: string}>  $social_links
     * @param  list<array{platform: string, url: string}>  $support_links
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        public ?string $bio,
        public string $theme,
        public array $theme_config,
        public array $social_links,
        public array $support_links,
        public bool $is_verified,
        public string $public_url,
        public bool $marketing_preferences,
    ) {}

    public function publicUrl(): string
    {
        return $this->public_url;
    }
}
