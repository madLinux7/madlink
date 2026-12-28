<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaCatalogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class MediaToolsTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $owner;

    private Page $page;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->owner = User::factory()->owner()->create();
        $this->page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $this->token = $this->plainToken($this->tokenFor($this->owner));
    }

    public function test_upload_address_takes_a_corrected_file_after_a_rejected_one(): void
    {
        $address = $this->toolResult($this->token, 'create_image_upload', [
            'page' => $this->page->slug, 'revisions' => ['profile' => 0], 'slot' => 'profile-image',
        ]);
        $upload = fn (int $width, int $height) => $this
            ->withoutToken()
            ->postJson($address['url'], ['file' => UploadedFile::fake()->image('me.jpg', $width, $height)]);

        $upload(1200, 800)->assertUnprocessable()->assertJsonPath('errors.file.params.width', 1200);
        $upload(800, 800)->assertOk()->assertJsonPath('data.revisions', ['profile' => 1]);

        $this->assertSame(Media::query()->sole()->path, $this->page->fresh()?->image_path);
        $this->assertStringContainsString('curl', $address['command']);
    }

    public function test_library_file_and_web_address_go_to_a_place_and_the_place_can_be_emptied(): void
    {
        $file = $this->libraryFile();
        Http::fake(['https://8.8.8.8/share.png' => Http::response(UploadedFile::fake()->image('share.png', 300, 200)->getContent(), 200, ['Content-Type' => 'image/png'])]);
        $place = fn (array $revisions, array $input): array => $this->toolResult($this->token, 'set_page_image', [
            'page' => $this->page->slug, 'revisions' => $revisions, ...$input,
        ]);

        $revisions = $place(['profile' => 0, 'design' => 0, 'links' => 0], ['slot' => 'background', 'media_id' => $file->id])['revisions'];
        $this->assertSame(['profile' => 0, 'design' => 1, 'links' => 0], $revisions);
        $this->assertSame($file->path, $this->page->fresh()?->background_path);

        $revisions = $place($revisions, ['slot' => 'og-image', 'url' => 'https://8.8.8.8/share.png'])['revisions'];
        $this->assertNotNull($this->page->fresh()?->og_image_path);

        $place($revisions, ['slot' => 'og-image', 'remove' => true]);
        $this->assertNull($this->page->fresh()?->og_image_path);
    }

    public function test_image_needs_exactly_one_source_and_a_known_version(): void
    {
        $base = ['page' => $this->page->slug, 'revisions' => ['profile' => 0], 'slot' => 'og-image'];
        $file = $this->libraryFile();

        $this->assertStringContainsString('exactly one', $this->toolRefusal($this->token, 'set_page_image', $base));
        $this->assertStringContainsString('exactly one', $this->toolRefusal($this->token, 'set_page_image', [...$base, 'media_id' => $file->id, 'remove' => true]));
        $this->page->increment('profile_revision');
        $this->assertStringContainsString('changed since you read it', $this->toolRefusal($this->token, 'set_page_image', [...$base, 'media_id' => $file->id]));
        $this->assertNull($this->page->fresh()?->og_image_path);
    }

    public function test_library_shows_where_files_are_used(): void
    {
        $used = $this->libraryFile('used');
        $this->libraryFile('spare');
        $this->page->update(['og_image_path' => $used->path]);
        app(MediaCatalogService::class)->syncPage($this->page);

        $files = array_column($this->toolResult($this->token, 'list_media')['files'], null, 'display_name');
        $this->assertSame([['page' => $this->page->slug, 'page_id' => $this->page->id, 'link_id' => null, 'kind' => 'og-image']], $files['used']['used_on']);
        $this->assertTrue($files['spare']['unused']);
        $this->assertSame(['spare'], array_column($this->toolResult($this->token, 'list_media', ['category' => 'unused'])['files'], 'display_name'));
        $this->assertSame(['used'], array_column($this->toolResult($this->token, 'list_media', ['page' => $this->page->slug, 'search' => 'use'])['files'], 'display_name'));
    }

    public function test_file_in_use_is_deleted_only_with_exactly_its_pages(): void
    {
        $file = $this->libraryFile();
        $other = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $this->page->update(['og_image_path' => $file->path]);
        app(MediaCatalogService::class)->syncPage($this->page);
        $delete = ['media_ids' => [$file->id]];

        foreach ([[], ['affected_page_ids' => [$this->page->id, $other->id]]] as $named) {
            $refusal = $this->toolRefusal($this->token, 'delete_media', [...$delete, ...$named]);
            $this->assertStringContainsString("{$this->page->title} ({$this->page->slug}, ID {$this->page->id})", $refusal);
            $this->assertModelExists($file);
        }

        $this->toolResult($this->token, 'delete_media', [...$delete, 'affected_page_ids' => [$this->page->id]]);
        $this->assertModelMissing($file);
        $this->assertNull($this->page->fresh()?->og_image_path);
    }

    public function test_tools_without_their_right_are_missing(): void
    {
        $token = $this->plainToken($this->tokenFor($this->owner)->adjustedGlobally()->onPage($this->page, ['profile' => 'write']));

        $this->assertSame([], array_intersect(['set_page_image', 'create_image_upload', 'list_media', 'delete_media'], $this->toolNames($token)));
    }

    private function libraryFile(string $name = 'file'): Media
    {
        $file = UploadedFile::fake()->image($name.'.png', 300, 200);
        $path = Str::ulid().'.png';
        Storage::disk('local')->put($path, $file->getContent());

        return Media::query()->create([
            'account_owner_id' => $this->owner->id, 'uploader_id' => $this->owner->id, 'path' => $path, 'disk' => 'local',
            'display_name' => $name, 'mime_type' => 'image/png', 'bytes' => $file->getSize(), 'width' => 300, 'height' => 200,
        ]);
    }
}
