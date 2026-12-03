<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create([
            'slug' => 'test-page',
        ]);
    }

    public function test_it_imports_profile_and_links(): void
    {
        Http::fake([
            'https://www.google.com/s2/favicons*' => Http::response('favicon-content', 200),
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/setup-import", [
                'import_name' => true,
                'import_description' => true,
                'import_social_links' => true,
                'import_links' => true,
                'import_picture' => false,
                'profile' => [
                    'name' => 'New Name',
                    'description' => 'New Bio',
                    'social_links' => [
                        ['platform' => 'github', 'url' => 'https://github.com/test'],
                    ],
                ],
                'links' => [
                    ['title' => 'Link 1', 'url' => 'https://example.com/1'],
                ],
            ]);

        $response->assertOk();
        $this->page->refresh();

        $this->assertSame('New Name', $this->page->title);
        $this->assertSame('New Bio', $this->page->bio);
        $this->assertCount(1, $this->page->social_links);
        $this->assertCount(1, $this->page->links);
    }
}
