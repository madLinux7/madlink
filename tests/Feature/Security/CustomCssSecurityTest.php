<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Str;
use Override;
use Tests\TestCase;

class CustomCssSecurityTest extends TestCase
{
    private const string UNSAFE_CSS = 'a{content:"<\/style><script>window.__cssInjection=1;<\/script>"}';

    private Page $page;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();

        $this->page = Page::factory()->create();
        $this->user = User::factory()->create();
        PageAccess::create([
            'page_id' => $this->page->id,
            'user_id' => $this->user->id,
            'design' => 'write',
            'links' => 'write',
        ]);
    }

    public function test_page_update_rejects_an_escaped_style_breakout(): void
    {
        $this
            ->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => self::UNSAFE_CSS])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('custom_css');

        $this->assertNull($this->page->fresh()?->custom_css);
    }

    public function test_content_save_rejects_an_escaped_style_breakout(): void
    {
        $this
            ->actingAs($this->user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", [
                'revisions' => ['design' => 0],
                'design' => ['custom_css' => self::UNSAFE_CSS],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design.custom_css');

        $this->assertNull($this->page->fresh()?->custom_css);
        $this->assertSame(0, $this->page->fresh()?->design_revision);
    }

    public function test_preview_render_rejects_an_escaped_style_breakout(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/preview/render", [
                'revision' => 1,
                'page' => ['custom_css' => self::UNSAFE_CSS],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page.custom_css');
    }

    public function test_existing_unsafe_css_is_omitted_from_public_pages_and_previews(): void
    {
        $this->page->update(['custom_css' => self::UNSAFE_CSS]);

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertDontSee('__cssInjection', false);

        $this
            ->actingAs($this->user)
            ->get("/preview/{$this->page->slug}")
            ->assertOk()
            ->assertDontSee('__cssInjection', false);

        $this
            ->postJson("/api/v1/pages/{$this->page->slug}/preview/render", ['revision' => 1])
            ->assertOk()
            ->assertDontSee('__cssInjection', false);
    }

    public function test_safe_css_can_still_be_saved_and_rendered(): void
    {
        $css = '.release-safe { color: #abcdef; padding: 2rem; }';
        $this
            ->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => $css])
            ->assertOk()
            ->assertJsonPath('data.custom_css', $css);

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSee('.release-safe', false)
            ->assertSee('color: #abcdef', false);
    }

    public function test_content_save_rejects_escaped_url_in_link_css(): void
    {
        $this
            ->actingAs($this->user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", [
                'revisions' => ['links' => 0],
                'links' => ['items' => [[
                    'client_key' => 'draft',
                    'title' => 'Escaped',
                    'url' => 'https://example.com',
                    'custom_css' => 'background:\\75rl("https://attacker.example/p.gif")',
                ]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('links.items.0.custom_css');
    }

    public function test_stored_escaped_url_css_is_omitted_when_rendering(): void
    {
        $this->page->update(['custom_css' => 'a[x="'."\f".'"]{} b{background:\\75rl(https://attacker.example/p.gif)}']);
        Link::factory()->for($this->page)->create([
            'custom_css' => 'background:\\75rl("https://attacker.example/p.gif")',
        ]);

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertDontSee('url("https', false)
            ->assertDontSee('url(https', false)
            ->assertDontSee('attacker.example', false)
            ->assertHeaderMissing('Set-Cookie');

        $this
            ->actingAs($this->user)
            ->get("/preview/{$this->page->slug}")
            ->assertOk()
            ->assertDontSee('url("https', false)
            ->assertDontSee('url(https', false)
            ->assertDontSee('attacker.example', false);
    }
}
