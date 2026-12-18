<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Services\CssSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery\MockInterface;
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

    public function test_existing_unsafe_css_is_removed_by_resanitize_before_pages_and_previews_render(): void
    {
        $link = Link::factory()->for($this->page)->create();
        DB::table('pages')->where('id', $this->page->id)->update(['custom_css' => self::UNSAFE_CSS]);
        DB::table('links')->where('id', $link->id)->update(['custom_css' => 'background: url(https://remote.example/track);']);

        $this->artisan('css:resanitize')->assertSuccessful();

        $this->assertNull($this->storedCss('pages', $this->page->id));
        $this->assertNull($this->storedCss('links', $link->id));
        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertDontSee('remote.example', false)
            ->assertDontSee('__cssInjection', false);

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
        $this
            ->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => '.release-safe { color: #abcdef; padding: 2rem; }'])
            ->assertOk()
            ->assertJsonPath('data.custom_css', '.release-safe {color: #abcdef;padding: 2rem;}');

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSee('<style>.release-safe {color: #abcdef;padding: 2rem;}</style>', false);
    }

    public function test_saving_stores_and_returns_the_sanitized_css(): void
    {
        $this->actingAs($this->user);

        $this
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => 'a[title="<b>"]{color:red}'])
            ->assertOk()
            ->assertJsonPath('data.custom_css', 'a[title="<b>"] {color: red;}');
        $this->assertSame('a[title="<b>"] {color: red;}', $this->storedCss('pages', $this->page->id));

        $linkId = $this
            ->postJson("/api/v1/pages/{$this->page->slug}/links", [
                'title' => 'Styled',
                'url' => 'https://example.com',
                'custom_css' => 'color: red; padding: 1rem;',
            ])
            ->assertCreated()
            ->assertJsonPath('data.custom_css', 'color:red;padding:1rem')
            ->json('data.id');
        $this->assertSame('color:red;padding:1rem', $this->storedCss('links', $linkId));

        $this
            ->putJson("/api/v1/pages/{$this->page->slug}/links/{$linkId}", ['custom_css' => 'color: blue;'])
            ->assertOk()
            ->assertJsonPath('data.custom_css', 'color:blue');
        $this->assertSame('color:blue', $this->storedCss('links', $linkId));

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", [
                'revisions' => ['design' => $this->page->fresh()?->design_revision, 'links' => $this->page->fresh()?->links_revision],
                'design' => ['custom_css' => '.content-save{color:green}'],
                'links' => ['items' => [[
                    'id' => $linkId,
                    'title' => 'Styled',
                    'url' => 'https://example.com',
                    'custom_css' => 'color: green;',
                ]]],
            ])
            ->assertOk()
            ->assertJsonPath('data.custom_css', '.content-save {color: green;}');
        $this->assertSame('.content-save {color: green;}', $this->storedCss('pages', $this->page->id));
        $this->assertSame('color:green', $this->storedCss('links', $linkId));
    }

    public function test_public_view_prints_stored_css_without_sanitizing_and_escapes_less_than(): void
    {
        $link = Link::factory()->for($this->page)->create(['title' => 'Stored']);
        DB::table('pages')->where('id', $this->page->id)->update(['custom_css' => '.stored{color:red} a[title="<b>"]{color:blue}']);
        DB::table('links')->where('id', $link->id)->update(['custom_css' => 'color: red;   padding:1rem']);
        $this->mock(CssSanitizer::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sanitizeStylesheet', 'sanitizeDeclarations');
        });

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSee('<style>.stored{color:red} a[title="\3C b>"]{color:blue}</style>', false)
            ->assertSee('style="color: red;   padding:1rem"', false);
    }

    public function test_draft_preview_sanitizes_only_the_changed_fields(): void
    {
        $changed = Link::factory()->for($this->page)->create(['title' => 'Changed', 'sort_order' => 0]);
        $untouched = Link::factory()->for($this->page)->create(['title' => 'Untouched', 'sort_order' => 1]);
        DB::table('links')->where('id', $changed->id)->update(['custom_css' => 'color: red;   padding:1rem']);
        DB::table('links')->where('id', $untouched->id)->update(['custom_css' => 'color: blue;   padding:2rem']);

        $html = $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/preview/render", [
                'revision' => 1,
                'page' => ['custom_css' => '.draft{color:green}'],
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $changed->id, 'custom_css' => 'color: green;   margin:1px']],
                ],
            ])
            ->assertOk()
            ->json('data.html');

        $this->assertStringContainsString('<style>.draft {color: green;}</style>', $html);
        $this->assertStringContainsString('style="color:green;margin:1px"', $html);
        $this->assertStringContainsString('style="color: blue;   padding:2rem"', $html);
    }

    public function test_link_css_is_limited_to_two_thousand_characters_on_save(): void
    {
        $link = Link::factory()->for($this->page)->create();
        $this->actingAs($this->user);

        $this
            ->postJson("/api/v1/pages/{$this->page->slug}/links", ['title' => 'Long', 'url' => 'https://example.com', 'custom_css' => self::linkCss(2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('custom_css');
        $this
            ->postJson("/api/v1/pages/{$this->page->slug}/links", ['title' => 'Long', 'url' => 'https://example.com', 'custom_css' => self::linkCss(2000)])
            ->assertCreated();

        $this
            ->putJson("/api/v1/pages/{$this->page->slug}/links/{$link->id}", ['custom_css' => self::linkCss(2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('custom_css');
        $this
            ->putJson("/api/v1/pages/{$this->page->slug}/links/{$link->id}", ['custom_css' => self::linkCss(2000)])
            ->assertOk();

        $contentSave = fn (int $length) => $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", [
                'revisions' => ['links' => $this->page->fresh()?->links_revision],
                'links' => ['items' => [[
                    'id' => $link->id,
                    'title' => 'Long',
                    'url' => 'https://example.com',
                    'custom_css' => self::linkCss($length),
                ]]],
            ]);
        $contentSave(2001)->assertUnprocessable()->assertJsonValidationErrors('links.items.0.custom_css');
        $contentSave(2000)->assertOk();
    }

    public function test_page_css_is_limited_by_its_formatted_length_so_stored_css_saves_again(): void
    {
        $this->actingAs($this->user);
        $growsPastLimit = str_repeat('.a{color:red}', 700);
        $this->assertSame(9100, \strlen($growsPastLimit));

        $this
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => $growsPastLimit])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['custom_css' => 'once formatted']);
        $this
            ->postJson("/api/v1/pages/{$this->page->slug}/preview/render", ['revision' => 1, 'page' => ['custom_css' => $growsPastLimit]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page.custom_css');

        $this
            ->putJson("/api/v1/pages/{$this->page->slug}", ['custom_css' => str_repeat('.a{color:red}', 500)])
            ->assertOk();
        $stored = $this->storedCss('pages', $this->page->id);
        $this->assertNotNull($stored);

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", [
                'revisions' => ['design' => $this->page->fresh()?->design_revision],
                'design' => ['custom_css' => $stored],
            ])
            ->assertOk();
        $this->assertSame($stored, $this->storedCss('pages', $this->page->id));
    }

    public function test_link_css_is_limited_to_two_thousand_characters_in_previews(): void
    {
        $link = Link::factory()->for($this->page)->create();
        $preview = fn (int $length) => $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/preview/render", [
                'revision' => 1,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'custom_css' => self::linkCss($length)]],
                    'creates' => [[
                        'client_key' => 'draft',
                        'title' => 'Draft',
                        'url' => 'https://example.com',
                        'custom_css' => self::linkCss($length),
                    ]],
                ],
            ]);

        $preview(2001)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['link_delta.patches.0.custom_css', 'link_delta.creates.0.custom_css']);
        $preview(2000)->assertOk();
    }

    private static function linkCss(int $length): string
    {
        $css = 'font-family:"'.str_repeat('a', $length - 14).'"';
        self::assertSame($length, \strlen($css));

        return $css;
    }

    private function storedCss(string $table, string $id): ?string
    {
        return DB::table($table)->where('id', $id)->value('custom_css');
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
