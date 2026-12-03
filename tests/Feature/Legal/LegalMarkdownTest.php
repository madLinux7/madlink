<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\User;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalMarkdownTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_tos_creates_with_markdown_and_renders_html(): void
    {
        $markdown = "# AGB\n\n- Punkt 1\n- Punkt 2";

        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => $markdown,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.type', 'terms_of_service')
            ->assertJsonPath('data.content_markdown', $markdown);

        $html = $response->json('data.content_html');
        $this->assertNotNull($html);
        $this->assertStringContainsString('<h1>AGB</h1>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('Punkt 1', $html);
    }

    public function test_cancellation_policy_accepts_markdown(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'cancellation_policy',
            'content_markdown' => '## Widerruf\nDu kannst widerrufen.',
        ]);

        $response->assertCreated();
        $this->assertStringContainsString('Widerruf', $response->json('data.content_html'));
    }

    public function test_markdown_required_for_tos_without_external_url(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', ['name' => 'Test Legal', 'type' => 'terms_of_service'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.content_markdown.0', fn ($m) => str_contains((string) $m, 'content_markdown'));
    }

    public function test_raw_html_in_markdown_is_escaped_not_rendered(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => '<script>alert(1)</script>',
        ]);

        $response->assertCreated();
        $html = $response->json('data.content_html');

        // Raw <script> tag must be escaped, not preserved as live HTML.
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('script', $html);
    }

    public function test_update_re_renders_markdown_when_content_changes(): void
    {
        $legal = Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::TermsOfService,
            'content_markdown' => '# Old',
        ]);

        $this->actingAs($this->user)->putJson("/api/v1/legals/{$legal->id}", [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => '# New Title',
        ])->assertOk();

        $legal->refresh();
        $this->assertStringContainsString('New Title', (string) $legal->content_html);
        $this->assertStringNotContainsString('Old', (string) $legal->content_html);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function imageMarkdownProvider(): array
    {
        return [
            'inline image' => ['![Logo](https://attacker.example/p.gif)', 'Logo'],
            'reference image' => ["![Logo][b]\n\n[b]: https://attacker.example/p.gif", 'Logo'],
        ];
    }

    #[DataProvider('imageMarkdownProvider')]
    public function test_markdown_images_are_replaced_by_their_alt_text(string $markdown, string $alt): void
    {
        $html = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => $markdown,
        ])->assertCreated()->json('data.content_html');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('attacker.example/p.gif', $html);
        $this->assertStringContainsString($alt, $html);
    }

    public function test_image_inside_link_keeps_link_and_text(): void
    {
        $html = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => '[![Logo](https://attacker.example/p.gif)](https://example.com/page)',
        ])->assertCreated()->json('data.content_html');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('<a href="https://example.com/page">Logo</a>', $html);
    }

    public function test_raw_img_tag_stays_escaped(): void
    {
        $html = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => '<img src="https://attacker.example/p.gif">',
        ])->assertCreated()->json('data.content_html');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    public function test_update_drops_a_previously_stored_image(): void
    {
        $legal = Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::TermsOfService,
            'content_markdown' => 'old',
            'content_html' => '<p><img src="https://attacker.example/p.gif" alt="Logo"></p>',
        ]);

        $this->actingAs($this->user)->putJson("/api/v1/legals/{$legal->id}", [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'content_markdown' => '![Logo](https://attacker.example/p.gif)',
        ])->assertOk();

        $this->assertStringNotContainsString('<img', (string) $legal->refresh()->content_html);
    }

    public function test_imprint_does_not_render_markdown(): void
    {
        // Imprint uses structured fields; content_markdown/content_html stay null.
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'imprint',
            'company' => 'Co',
            'address' => 'Addr',
            'email' => 'e@example.com',
        ]);

        $response->assertCreated();
        $this->assertNull($response->json('data.content_html'));
        $this->assertNull($response->json('data.content_markdown'));
    }
}
