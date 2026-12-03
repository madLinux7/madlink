<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Theming\Rendering\LinkDisplay;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkHideTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_hide_title_is_saved_through_the_link_and_content_endpoints(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $link = Link::factory()->for($page)->create();
        $this->actingAs($user);
        $base = "/api/v1/pages/{$page->slug}";

        $this->assertFalse($link->fresh()->hide_title);
        $this
            ->putJson("{$base}/links/{$link->id}", ['hide_title' => true])
            ->assertOk()
            ->assertJsonPath('data.hide_title', true);
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("{$base}/content", [
                'revisions' => ['links' => 1],
                'links' => [
                    'items' => [
                        ['id' => $link->id, 'title' => $link->title, 'url' => $link->url, 'hide_title' => false],
                    ],
                ],
            ])
            ->assertOk();
        $this->assertFalse($link->fresh()->hide_title);
        $this->putJson("{$base}/links/{$link->id}", ['hide_title' => 'maybe'])->assertUnprocessable();
    }

    public static function components(): iterable
    {
        yield 'button' => ['link-button'];
        yield 'tile' => ['link-tile'];
        yield 'top tile' => ['link-tile-top'];
    }

    #[DataProvider('components')]
    public function test_title_is_transparent_only_while_a_thumbnail_is_shown(string $component): void
    {
        $render = fn (?string $thumbnailUrl, bool $hideTitle): string => view("pages.components.{$component}", [
            'isPreview' => false,
            'link' => new LinkDisplay(
                id: null,
                key: 'key',
                title: 'Kept for assistive technology',
                url: 'https://example.org',
                thumbnail_url: $thumbnailUrl,
                hide_title: $hideTitle,
            ),
        ])->render();
        $hidden = 'style="color: transparent; text-shadow: none"';

        $withThumbnail = $render('https://example.org/thumb.png', true);
        $this->assertStringContainsString($hidden, $withThumbnail);
        $this->assertStringContainsString('Kept for assistive technology</span>', $withThumbnail);
        $this->assertStringNotContainsString($hidden, $render(null, true));
        $this->assertStringNotContainsString($hidden, $render('https://example.org/thumb.png', false));
    }
}
