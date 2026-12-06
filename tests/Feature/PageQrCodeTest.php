<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Services\PageQrCodeService;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageQrCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->superadmin()->create();
    }

    public function test_page_creation_generates_a_public_qr_code_svg(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/pages', ['slug' => 'qr-created']);

        $response->assertCreated();

        $page = Page::query()->where('slug', 'qr-created')->firstOrFail();
        $path = "uploads/qr-codes/{$page->id}.svg";

        Storage::disk('public')->assertExists($path);
        $this->assertFileDoesNotExist(storage_path("app/public/{$path}"));
        $svg = Storage::disk('public')->get($path);
        $this->assertStringStartsWith('<?xml', $svg);
        $this->assertStringContainsString('fill-opacity="0"', $svg);
    }

    public function test_slug_change_regenerates_the_qr_code_and_public_page_uses_prepared_asset(): void
    {
        $page = Page::factory()->create(['slug' => 'qr-before']);
        $path = "uploads/qr-codes/{$page->id}.svg";
        $beforeSvg = Storage::disk('public')->get($path);
        $beforeUrl = app(PageQrCodeService::class)->url($page);

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$page->slug}", ['slug' => 'qr-after']);

        $response->assertOk();

        Storage::disk('public')->assertExists($path);
        $svg = Storage::disk('public')->get($path);
        $this->assertNotSame($beforeSvg, $svg);
        $afterUrl = app(PageQrCodeService::class)->url($page->fresh());
        $this->assertNotSame($beforeUrl, $afterUrl);

        $this
            ->get('/qr-after')
            ->assertOk()
            ->assertSee($afterUrl, false)
            ->assertDontSee('data:image/svg+xml', false)
            ->assertDontSee('Endroid\\QrCode', false);
    }

    public function test_command_generates_qr_codes_for_existing_pages(): void
    {
        $page = Page::factory()->create();
        $path = "uploads/qr-codes/{$page->id}.svg";
        Storage::disk('public')->delete($path);

        $this->artisan('page:qrcodes:generate')
            ->assertSuccessful();

        Storage::disk('public')->assertExists($path);
    }

    public function test_a_failed_write_leaves_no_qr_code_behind(): void
    {
        $this->failPublicWrites();

        $page = Page::factory()->create();
        app(PageQrCodeService::class)->generate($page);

        $this->assertNull(app(PageQrCodeService::class)->url($page));
        Storage::disk('public')->assertMissing("uploads/qr-codes/{$page->id}.svg");
    }

    public function test_command_fails_when_a_qr_code_cannot_be_written(): void
    {
        Page::factory()->create();
        $this->failPublicWrites();

        $this->artisan('page:qrcodes:generate')
            ->expectsOutputToContain('1 QR code SVGs could not be written.')
            ->assertFailed();
    }

    /** Writes to the public disk fail the way a full volume does: an empty file is left behind. */
    private function failPublicWrites(): void
    {
        $disk = Storage::disk('public');
        $failing = Mockery::mock($disk);
        $failing->shouldReceive('put')->andReturnUsing(function (string $path) use ($disk): bool {
            $disk->put($path, '');

            return false;
        });
        Storage::set('public', $failing);
    }

    public function test_page_deletion_removes_its_qr_code_svg(): void
    {
        $page = Page::factory()->create();
        $path = "uploads/qr-codes/{$page->id}.svg";

        $page->delete();

        Storage::disk('public')->assertMissing($path);
    }
}
