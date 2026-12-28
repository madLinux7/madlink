<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Http\Middleware\LockOwnershipContext;
use App\Models\ApiToken;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ImageUploadAddressTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $user;

    private Page $page;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $this->user = User::factory()->employee($owner)->create();
        $this->page = Page::factory()->create(['owner_user_id' => $owner->id, 'title' => 'Before']);
        PageAccess::query()->create([
            'page_id' => $this->page->id, 'user_id' => $this->user->id, 'profile' => 'write', 'links' => 'write', 'media' => 'write',
        ]);
        $this->token = $this->plainToken($this->tokenFor($this->user));
    }

    public function test_file_sent_to_the_address_is_on_the_page_and_in_the_library(): void
    {
        $this->assertContains(
            LockOwnershipContext::class,
            Route::getRoutes()->getByName('api.image-uploads.store')->gatherMiddleware(),
            'Two uploads to one address could both pass the checks without the account lock.',
        );
        $address = $this->address()->json('data');
        $this->assertStringStartsWith(config('app.url').'/api/v1/image-uploads/', $address['url']);
        $this->assertStringContainsString("'{$address['url']}'", $address['command']);
        $this->assertSame(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'], $address['accepted_types']);
        $this->page->update(['slug' => 'renamed']);

        $this
            ->upload($address['url'])
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJsonPath('data', ['revisions' => ['profile' => 1], 'outdated_revisions' => []]);

        $media = Media::query()->sole();
        $this->assertSame($media->path, $this->page->fresh()?->image_path);
        $this->assertSame([$this->user->id, $this->page->owner_user_id], [$media->uploader_id, $media->account_owner_id]);
        $this->assertDatabaseEmpty('temporary_assets');
    }

    public function test_address_takes_one_file_but_a_rejected_one_does_not_count(): void
    {
        $url = $this->address()->json('data.url');

        $this->upload($url, 1200, 800)->assertUnprocessable()->assertJsonPath('errors.file.code', 'profile_image_dimensions');
        $this->upload($url)->assertOk();
        // The place looks like it did when the address was created.
        $this->page->fresh()?->update(['image_path' => null]);
        $this->upload($url)->assertConflict()->assertJsonPath('message', 'This upload address was already used. Request a new one.');
        $this->assertDatabaseCount('media', 1);
    }

    public function test_address_is_bound_to_its_time_page_place_and_signature(): void
    {
        $url = $this->address()->json('data.url');
        $other = Page::factory()->create(['owner_user_id' => $this->page->owner_user_id]);

        foreach ([
            str_replace('/profile-image?', '/og-image?', $url),
            str_replace($this->page->id, $other->id, $url),
            str_replace('expires=', 'expires=9', $url),
            $url.'0',
            Str::before($url, '?'),
        ] as $changed) {
            $this->assertNotSame($url, $changed);
            $this->upload($changed)->assertForbidden();
        }
        $this->travel(16)->minutes();
        $this->upload($url)->assertForbidden();
        $this->assertDatabaseEmpty('media');
    }

    /** @return array<string, array{Closure(self): mixed, int}> */
    public static function lostRights(): array
    {
        return [
            'token revoked' => [static fn (self $test) => ApiToken::query()->delete(), 401],
            'token expired' => [static fn (self $test) => ApiToken::query()->update(['expires_at' => now()->subSecond()]), 401],
            'right lost' => [static fn (self $test) => PageAccess::query()->update(['media' => 'read']), 403],
            'page taken off the token' => [static fn (self $test) => ApiToken::query()->update(['mirrors_page_access' => false]), 403],
            'user disabled' => [static fn (self $test) => $test->user->forceFill(['is_active' => false])->save(), 401],
        ];
    }

    #[DataProvider('lostRights')]
    public function test_token_is_checked_again_when_the_file_arrives(Closure $lose, int $status): void
    {
        $url = $this->address()->json('data.url');
        $lose($this);

        // The size would be refused as well, but the lost right comes first.
        $this->upload($url, 1200, 800)->assertStatus($status);
        $this->assertDatabaseEmpty('media');
    }

    public function test_two_addresses_for_one_page_do_not_block_each_other(): void
    {
        $profile = $this->address()->json('data.url');
        $share = $this->address('og-image')->json('data.url');

        $this->upload($profile)->assertOk();
        $this->upload($share)->assertOk()->assertJsonPath('data', ['revisions' => [], 'outdated_revisions' => ['profile']]);
        $this->assertNotNull($this->page->fresh()?->image_path);
        $this->assertNotNull($this->page->fresh()?->og_image_path);
    }

    public function test_image_changed_in_the_meantime_is_kept(): void
    {
        $url = $this->address()->json('data.url');
        Media::query()->create([
            'account_owner_id' => $this->page->owner_user_id, 'mime_type' => 'image/webp', 'display_name' => 'other',
            'path' => 'someone-elses.webp', 'disk' => 'local', 'bytes' => 1,
        ]);
        $this->page->update(['image_path' => 'someone-elses.webp']);

        $this
            ->upload($url)
            ->assertConflict()
            ->assertJsonPath('message', 'The image in this place changed after the upload address was created. Read the page again and request a new address.');
        $this->assertSame('someone-elses.webp', $this->page->fresh()?->image_path);
    }

    public function test_other_change_in_the_meantime_is_not_hidden_from_the_assistant(): void
    {
        $url = $this->address()->json('data.url');
        $this->page->increment('profile_revision');

        $this->upload($url)->assertOk()->assertJsonPath('data', ['revisions' => [], 'outdated_revisions' => ['profile']]);

        $this
            ->usingToken($this->token)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$this->page->slug}/content", ['revisions' => ['profile' => 0], 'profile' => ['title' => 'After']])
            ->assertConflict();
    }

    public function test_thumbnail_goes_to_its_link_and_nowhere_after_the_link_is_deleted(): void
    {
        [$first, $second] = Link::factory()->for($this->page)->count(2)->create()->all();
        $kept = $this->address('link-thumbnail', ['link_id' => $first->id])->json('data.url');
        $deleted = $this->address('link-thumbnail', ['link_id' => $second->id])->json('data.url');
        $second->delete();

        $this->upload($kept)->assertOk();
        $this->assertNotNull($first->fresh()?->thumbnail_path);
        $this->upload($deleted)->assertNotFound();
    }

    public function test_address_needs_a_token_the_right_and_the_current_version(): void
    {
        $this->address(revision: 1)->assertConflict()->assertJsonPath('errors.conflicting_domains', ['profile']);
        PageAccess::query()->update(['media' => 'read']);
        $this->address()->assertForbidden();
        PageAccess::query()->update(['media' => 'write']);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->requestAddress('profile-image')->assertUnauthorized();
        Sanctum::actingAs($this->user);
        $this->requestAddress('profile-image')->assertForbidden();
    }

    /** @param array<string, string> $input */
    private function address(string $slot = 'profile-image', array $input = [], int $revision = 0): TestResponse
    {
        $this->usingToken($this->token);

        return $this->requestAddress($slot, $input, $revision);
    }

    /** @param array<string, string> $input */
    private function requestAddress(string $slot, array $input = [], int $revision = 0): TestResponse
    {
        $area = $slot === 'link-thumbnail' ? 'links' : 'profile';

        return $this->postJson("/api/v1/pages/{$this->page->slug}/image-uploads/{$slot}", ['revisions' => [$area => $revision], ...$input]);
    }

    /** Sends the file the way `curl` does: as a form, without a token or cookie. */
    private function upload(string $url, int $width = 400, int $height = 400): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->post($url, ['file' => UploadedFile::fake()->image('my photo.png', $width, $height)]);
    }
}
