<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PreviewControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createAssignedUserWithPage(): array
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['is_published' => true]);

        PageAccess::create([
            'user_id' => $user->id,
            'page_id' => $page->id,
            'links' => 'read',
        ]);

        return [$user, $page];
    }

    public function test_preview_requires_an_authenticated_session(): void
    {
        [, $page] = $this->createAssignedUserWithPage();

        $this->get("/preview/{$page->slug}")->assertForbidden();
    }

    public function test_preview_ignores_tokens_in_the_query_string(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();
        $token = $user->createToken('future-automation')->plainTextToken;

        $this->get("/preview/{$page->slug}?token={$token}")->assertForbidden();
    }

    public function test_preview_renders_custom_avatar_radius(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();
        $page->update([
            'theme' => 'aura',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '8%',
                ],
            ],
        ]);

        $this
            ->actingAs($user)
            ->get("/preview/{$page->slug}")
            ->assertOk()
            ->assertSee('--avatar-border-radius: 8%', false);
    }

    public function test_preview_renders_custom_avatar_breakpoints_widest_first(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();
        $page->update([
            'theme' => 'aura',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'breakpoints' => [
                        ['x' => 320, 'max-width' => 100, 'max-height' => 110],
                        ['x' => 900, 'max-width' => 300, 'max-height' => 310],
                    ],
                ],
            ],
        ]);

        $html = $this->actingAs($user)->get("/preview/{$page->slug}")->assertOk()->getContent();

        $this->assertStringContainsString('@media (max-width: 900px)', $html);
        $this->assertStringContainsString('.aura-avatar-wrapper', $html);
        $this->assertLessThan(strpos($html, '@media (max-width: 320px)'), strpos($html, '@media (max-width: 900px)'));
    }

    public function test_public_page_renders_theme_default_avatar_breakpoints(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'aura',
            'theme_config' => [],
        ]);

        $this
            ->get("/{$page->slug}")
            ->assertOk()
            ->assertSee('data-avatar-breakpoints', false)
            ->assertSee('@media (max-width: 1000px)', false)
            ->assertSee('.aura-avatar-wrapper', false)
            ->assertSee('max-width: 200px', false);
    }

    public function test_public_page_omits_avatar_breakpoint_css_for_empty_and_unsupported_themes(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'aura',
            'theme_config' => ['avatar' => ['custom' => true, 'breakpoints' => []]],
        ]);

        $this->get("/{$page->slug}")->assertOk()->assertDontSee('data-avatar-breakpoints', false);

        $page->update(['theme' => 'aviditas', 'theme_config' => []]);
        $this->get("/{$page->slug}")->assertOk()->assertDontSee('data-avatar-breakpoints', false);
    }

    public function test_preview_omits_avatar_breakpoint_css_for_empty_override_and_unsupported_theme(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();
        $page->update([
            'theme' => 'aura',
            'theme_config' => ['avatar' => ['custom' => true, 'breakpoints' => []]],
        ]);

        $this
            ->actingAs($user)
            ->get("/preview/{$page->slug}")
            ->assertOk()
            ->assertDontSee('data-avatar-breakpoints', false);

        $page->update(['theme' => 'aviditas', 'theme_config' => []]);
        $this
            ->actingAs($user)
            ->get("/preview/{$page->slug}")
            ->assertOk()
            ->assertDontSee('.aura-avatar-wrapper', false)
            ->assertDontSee('.humilis-avatar {', false);
    }

    public function test_preview_color_resolution_never_mutates_the_page(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();
        Media::create([
            'account_owner_id' => $page->owner_user_id,
            'disk' => 'local',
            'path' => 'profiles/missing.webp',
            'display_name' => 'Missing',
            'mime_type' => 'image/webp',
            'bytes' => 100,
        ]);
        $page->update([
            'theme' => 'humilis',
            'image_path' => 'profiles/missing.webp',
            'theme_config' => ['background' => 'profile_pic'],
        ]);
        $updatedAt = $page->fresh()->updated_at;

        $this->actingAs($user)->get("/preview/{$page->slug}")->assertOk();

        $freshPage = $page->fresh();
        $this->assertSame($updatedAt->toISOString(), $freshPage->updated_at->toISOString());
        $this->assertArrayNotHasKey('computed_accent_color', $freshPage->theme_config);
    }

    public function test_preview_renders_the_enabled_qr_code(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();

        $this
            ->actingAs($user)
            ->get("/preview/{$page->slug}")
            ->assertOk()
            ->assertSee('class="madlink-qr', false);
    }

    public function test_preview_uses_relative_built_core_runtime_asset_url(): void
    {
        [$user, $page] = $this->createAssignedUserWithPage();

        $response = $this
            ->actingAs($user)
            ->get("/preview/{$page->slug}")
            ->assertOk();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($response->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $scripts = new DOMXPath($document)->query(
            '//script[@type="module" and @data-core-runtime and @data-preview-bridge]',
        );

        $this->assertCount(1, $scripts);
        $script = $scripts->item(0);
        $this->assertInstanceOf(DOMElement::class, $script);
        $this->assertMatchesRegularExpression('~^/build/assets/app-[^/]+\\.js$~', $script->getAttribute('src'));
    }

    public function test_preview_rejects_an_unassigned_account(): void
    {
        [, $page] = $this->createAssignedUserWithPage();
        $otherUser = User::factory()->create();

        $this
            ->actingAs($otherUser)
            ->get("/preview/{$page->slug}")
            ->assertForbidden();
    }
}
