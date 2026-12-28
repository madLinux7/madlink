<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\ImageService;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class FlatMediaStorageTest extends TestCase
{
    use RefreshDatabase;

    public static function uploadNames(): array
    {
        return [
            ['urlaub.png',            'urlaub'],
            ['urlaub.bearbeitet.png', 'urlaub.bearbeitet'],
            ['Grüße.東京.png',        'Grüße.東京'],
            ['urlaub',                'urlaub'],
            ['portrait.JPEG',         'portrait'],
        ];
    }

    #[DataProvider('uploadNames')]
    public function test_uploads_use_original_stem_and_flat_actual_format(string $filename, string $name): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $source = UploadedFile::fake()->image('source.png', 600, 600);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", [
                'revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => new UploadedFile($source->getPathname(), $filename, null, null, true),
            ])
            ->assertOk();
        $media = Media::query()->sole();
        $this->assertSame($name, $media->display_name);
        $this->assertSame($media->id.'.webp', $media->path);
        $this->assertSame('image/webp', $media->mime_type);
        $this->assertSame(
            'image/webp',
            new finfo(FILEINFO_MIME_TYPE)->file(Storage::disk('local')->path($media->path)),
        );
        $this->assertSame($media->path, $page->fresh()?->image_path);
        $this
            ->getJson('/api/v1/account/media?search='.rawurlencode($name))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this
            ->getJson("/api/v1/pages/{$page->slug}/media?search=".rawurlencode($name))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/account/media?search=.webp')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_all_durable_upload_slots_are_flat_and_duplicate_names_are_independent(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $link = Link::factory()->for($page)->create();
        $this->actingAs($owner);
        foreach ([['profile-image', 600, 600], ['background', 700, 400]] as [$slot, $width, $height]) {
            $this->postJson("/api/v1/pages/{$page->slug}/images/{$slot}", [
                'revisions' => $page->fresh()?->revisions(),
                'file' => UploadedFile::fake()->image('same.png', $width, $height),
            ])->assertOk();
        }
        app(ImageService::class)->storeThumbnail(UploadedFile::fake()->image('same.png', 300, 200), $link->id);
        $this->assertDatabaseCount('media', 3);
        foreach (Media::all() as $media) {
            $this->assertSame($media->id.'.webp', $media->path);
            $this->assertSame('same', $media->display_name);
            Storage::disk('local')->assertExists($media->path);
        }
    }

    public function test_passthrough_gif_uses_detected_extension(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $source = UploadedFile::fake()->createWithContent('animation.gif', $bytes);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/background", [
                'revisions' => ['design' => $page->fresh()?->design_revision], 'file' => new UploadedFile($source->getPathname(), 'animation.png', null, null, true),
            ])
            ->assertOk();
        $media = Media::query()->sole();
        $this->assertSame($media->id.'.gif', $media->path);
        $this->assertSame('animation', $media->display_name);
        $this->assertSame($bytes, Storage::disk('local')->get($media->path));
    }

    public function test_staging_and_crop_preserve_the_extensionless_source_name(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $response = $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('crop.webp', 600, 600),
                'original_name' => 'Grüße.東京.bearbeitet',
            ])
            ->assertOk();
        $asset = TemporaryAsset::query()->where('key', $response->json('data.key'))->sole();
        $this->assertStringStartsWith('tmp/', $asset->path);
        $this->assertSame('Grüße.東京.bearbeitet', $asset->original_name);
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 0],
                'profile' => ['image_asset_key' => $asset->key],
            ])
            ->assertOk();
        $media = Media::query()->sole();
        $this->assertSame('Grüße.東京.bearbeitet', $media->display_name);
        $this->assertSame($media->id.'.webp', $media->path);
        $media->update(['display_name' => 'bereits.benannt']);
        $reservation = $this->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
            'media_id' => $media->id,
            'kind' => 'profile-image',
        ])->assertCreated();
        $this->assertSame(
            'bereits.benannt',
            TemporaryAsset::query()->where('key', $reservation->json('data.key'))->sole()->original_name,
        );
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 1],
                'profile' => ['image_asset_key' => $reservation->json('data.key')],
            ])
            ->assertOk();
        $this->assertSame('bereits.benannt', $media->fresh()?->display_name);
        $this->assertDatabaseCount('media', 1);
    }

    public function test_staging_derives_name_and_validates_optional_name(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $url = "/api/v1/pages/{$page->slug}/temporary-assets/background";
        $this
            ->actingAs($owner)
            ->postJson($url, ['file' => UploadedFile::fake()->image('urlaub.bearbeitet.png')])
            ->assertOk();
        $this->assertSame('urlaub.bearbeitet', TemporaryAsset::query()->sole()->original_name);
        foreach ([str_repeat('a', 256), ['not a string']] as $name) {
            $this
                ->postJson($url, ['file' => UploadedFile::fake()->image('crop.png'), 'original_name' => $name])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('original_name');
        }
        $this->postJson($url, [
            'file' => UploadedFile::fake()->image('crop.png'),
            'original_name' => '../../foo',
        ])->assertOk();
        $asset = TemporaryAsset::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('../../foo', $asset->original_name);
        $this->assertStringStartsWith('tmp/background/', $asset->path);
    }

    public function test_original_name_is_nullable_in_the_initial_schema(): void
    {
        $column = collect(Schema::getColumns('temporary_assets'))->firstWhere('name', 'original_name');

        $this->assertNotNull($column);
        $this->assertTrue($column['nullable']);
    }
}
