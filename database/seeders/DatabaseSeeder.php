<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\GradientPreset;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::create([
            'name' => 'Demo User',
            'email' => 'demo@madlink.local',
            'email_verified_at' => now(),
            'password' => 'madlink',
            'locale' => 'en',
        ]);

        $page = Page::create([
            'user_id' => $user->id,
            'slug' => 'demo',
            'title' => 'Demo User',
            'bio' => 'Welcome to my madlink page! This is a privacy-first link-in-bio platform.',
            'theme' => 'aviditas',
            'theme_config' => [
                'gradient' => GradientPreset::BrandDefault->value,
            ],
            'social_links' => [
                ['platform' => 'github', 'url' => 'https://github.com/madlink'],
                ['platform' => 'twitter', 'url' => 'https://x.com/madlink'],
            ],
            'is_published' => true,
        ]);

        $links = [
            [
                'title' => 'My Portfolio',
                'url' => 'https://example.com/portfolio',
                'is_top' => true,
                'sort_order' => 0,
            ],
            [
                'title' => 'GitHub',
                'url' => 'https://github.com/madlink',
                'sort_order' => 1,
            ],
            [
                'title' => 'YouTube Channel',
                'url' => 'https://youtube.com/@madlink',
                'sort_order' => 2,
            ],
            [
                'title' => 'Blog',
                'url' => 'https://blog.example.com',
                'sort_order' => 3,
            ],
            [
                'title' => 'Twitter / X',
                'url' => 'https://x.com/madlink',
                'sort_order' => 4,
            ],
            [
                'title' => 'Instagram',
                'url' => 'https://instagram.com/madlink',
                'sort_order' => 5,
            ],
            [
                'title' => 'Contact',
                'url' => 'mailto:hello@madl.ink',
                'sort_order' => 6,
            ],
            [
                'title' => 'Newsletter',
                'url' => 'https://newsletter.example.com',
                'sort_order' => 7,
            ],
        ];

        foreach ($links as $linkData) {
            Link::create([
                'page_id' => $page->id,
                'is_visible' => true,
                ...$linkData,
            ]);
        }
    }
}
