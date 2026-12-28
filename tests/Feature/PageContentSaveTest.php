<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LegalType;
use App\Http\Requests\PageContentSaveRequest;
use App\Models\Legal;
use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Services\PageContentSaveService;
use App\Theming\DesignConfigDefaults;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\ThemeRegistry;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;
use Throwable;

class PageContentSaveTest extends TestCase
{
    use RefreshDatabase;
    use ThemePackages;

    public static function removedDraftThemes(): iterable
    {
        foreach ([
            'de' => ['de-DE,de;q=0.9,en;q=0.8', 'de'],
            'en' => ['en-US,en;q=0.9,de;q=0.8', 'en'],
            'unsupported language' => ['fr-FR,fr;q=0.9', 'en'],
        ] as $case => [$acceptLanguage, $locale]) {
            yield $case.' before validation' => [$locale, false, $acceptLanguage];
            yield $case.' after validation' => [$locale, true, $acceptLanguage];
        }
    }

    #[DataProvider('removedDraftThemes')]
    public function test_removed_draft_theme_returns_localized_field_error_without_partial_save_and_allows_retry(
        string $locale,
        bool $removeAfterValidation,
        string $acceptLanguage,
    ): void {
        $root = storage_path('framework/testing/content-save-themes-'.bin2hex(random_bytes(8)));
        try {
            $this->putPackage($root, 'example');
            File::copyDirectory(base_path('tests/Fixtures/official-themes/humilis'), $root.'/humilis');
            config(['theming.path' => $root]);
            $registry = new ThemeRegistry($root, watch: false);
            $this->app->instance(ThemeRegistry::class, $registry);
            $this->assertTrue($registry->isValid('example'));
            $this->assertSame('en', app()->getLocale());
            $expectedMessage = __('messages.theme_unavailable', [], $locale);
            $user = User::factory()->superadmin()->create(['locale' => 'en']);
            $page = Page::factory()->create([
                'owner_user_id' => $user->id,
                'title' => 'Saved title',
                'theme' => 'humilis',
                'theme_config' => ['qr_code' => 'hide'],
                'custom_css' => '.saved { color: red; }',
            ]);
            $link = Link::factory()->for($page)->create(['title' => 'Saved link']);
            $originalPage = $page->fresh()->getAttributes();
            $originalLink = $link->fresh()->getAttributes();
            $key = (string) Str::ulid();
            $payload = [
                'revisions' => ['profile' => 0, 'design' => 0, 'links' => 0],
                'profile' => ['title' => 'Draft title'],
                'design' => ['theme' => 'example', 'custom_css' => '.draft { color: blue; }'],
                'links' => ['items' => [['id' => $link->id, 'title' => 'Draft link', 'url' => 'https://example.com']]],
            ];
            $remove = function () use ($root): void {
                app(ThemeStorage::class)->locked(function () use ($root): void {
                    File::deleteDirectory($root.'/example');
                    app(ThemeStorage::class)->signal();
                });
            };
            if ($removeAfterValidation) {
                $removed = false;
                $this->app->afterResolving(PageContentSaveRequest::class, function (PageContentSaveRequest $request) use (
                    $remove,
                    &$removed,
                ): void {
                    if (! $removed) {
                        $this->assertSame('example', $request->validated('design.theme'));
                        $remove();
                        $removed = true;
                    }
                });
            } else {
                $remove();
            }

            $this
                ->actingAs($user)
                ->withHeader('Idempotency-Key', $key)
                ->withHeader('Accept-Language', $acceptLanguage)
                ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
                ->assertUnprocessable()
                ->assertJsonPath('data', null)
                ->assertJsonPath('message', $expectedMessage)
                ->assertJsonPath('errors', ['design.theme' => [$expectedMessage]]);

            $this->assertSame($originalPage, $page->fresh()->getAttributes());
            $this->assertSame($originalLink, $link->fresh()->getAttributes());
            $this->assertSame('en', app()->getLocale());
            $this->assertDatabaseMissing('page_content_save_operations', ['id' => $key]);

            $payload['design']['theme'] = 'humilis';
            $this
                ->withHeader('Idempotency-Key', $key)
                ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
                ->assertOk()
                ->assertJsonPath('data.title', 'Draft title')
                ->assertJsonPath('data.theme', 'humilis')
                ->assertJsonPath('data.revisions.profile', 1)
                ->assertJsonPath('data.revisions.design', 1)
                ->assertJsonPath('data.revisions.links', 1);
            $this->assertSame('Draft link', $link->fresh()?->title);
            $this->assertSame('.draft {color: blue;}', $page->fresh()?->custom_css);
            $this->assertSame(['qr_code' => 'hide'], $page->fresh()?->theme_config);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_final_theme_check_rolls_back_other_domains_after_request_validation(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['title' => 'Saved title']);
        $payload = [
            'revisions' => ['profile' => 0, 'design' => 0],
            'profile' => ['title' => 'Unsaved title'],
            'design' => ['theme' => 'removed-after-validation'],
        ];
        $key = (string) Str::ulid();
        try {
            app(PageContentSaveService::class)->save($page, $user, $key, $payload, Request::create('/'));
            $this->fail('Saving a theme removed after request validation must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('design.theme', $exception->errors());
        }
        $this->assertSame('Saved title', $page->fresh()?->title);
        $this->assertSame('aviditas', $page->fresh()?->theme);
        $this->assertSame(0, $page->fresh()?->profile_revision);
        $this->assertDatabaseMissing('page_content_save_operations', ['id' => $key]);
    }

    public static function serviceFailures(): iterable
    {
        yield 'database error' => [
            new QueryException('sqlite', 'update "pages" set "title" = ?', ['Secret'], new Exception('database is locked')),
            500,
        ];
        yield 'aborted save' => [new HttpException(409, 'Media is no longer available.'), 409];
    }

    #[DataProvider('serviceFailures')]
    public function test_non_validation_failures_of_the_save_are_not_reported_as_field_errors(
        Throwable $failure,
        int $status,
    ): void {
        config(['app.debug' => false]);
        $page = Page::factory()->create();
        $this->mock(PageContentSaveService::class)->shouldReceive('save')->andThrow($failure);

        $response = $this
            ->actingAs(User::factory()->superadmin()->create())
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 0],
                'profile' => ['title' => 'Draft title'],
            ]);

        $response->assertStatus($status)->assertJsonMissingPath('errors.temporary_assets');
        $this->assertStringNotContainsString('pages', (string) $response->json('message'));
    }

    public function test_it_saves_multiple_domains_atomically_and_rebases_revisions(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['title' => 'Old', 'support_links' => []]);
        $existing = Link::factory()->for($page)->create(['title' => 'Old link', 'sort_order' => 0]);

        $response = $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['profile' => 0, 'links' => 0, 'support' => 0],
                    'profile' => ['title' => 'Draft title'],
                    'support' => ['support_links' => [['platform' => 'paypal', 'url' => 'https://example.com/pay']]],
                    'links' => [
                        'forward_utms' => true,
                        'items' => [
                            [
                                'id' => $existing->id,
                                'title' => 'Edited link',
                                'url' => 'https://example.com',
                                'is_visible' => true,
                            ],
                            [
                                'client_key' => 'draft-link-1',
                                'title' => 'New link',
                                'url' => 'https://example.org',
                                'is_visible' => true,
                            ],
                        ],
                    ],
                ],
            );

        $response
            ->assertOk()
            ->assertJsonPath('data.title', 'Draft title')
            ->assertJsonPath('data.revisions.profile', 1)
            ->assertJsonPath('data.revisions.support', 1)
            ->assertJsonPath('data.revisions.links', 1)
            ->assertJsonCount(2, 'data.links');

        $this->assertDatabaseHas('pages', ['id' => $page->id, 'title' => 'Draft title', 'forward_utms' => true]);
        $this->assertDatabaseHas('links', ['page_id' => $page->id, 'title' => 'Edited link', 'sort_order' => 0]);
        $this->assertDatabaseHas('links', ['page_id' => $page->id, 'title' => 'New link', 'sort_order' => 1]);
    }

    public function test_revision_conflict_writes_nothing_and_force_overwrites(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['title' => 'Concurrent', 'profile_revision' => 2]);

        $payload = ['revisions' => ['profile' => 1], 'profile' => ['title' => 'Mine']];
        $conflict = $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload);

        $conflict->assertConflict()->assertJsonPath('errors.conflicting_domains.0', 'profile');
        $this->assertSame('Concurrent', $page->fresh()?->title);

        $forced = $this->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [...$payload, 'force' => true]);

        $forced->assertOk()->assertJsonPath('data.revisions.profile', 3);
        $this->assertSame('Mine', $page->fresh()?->title);
    }

    public function test_idempotency_replay_does_not_increment_twice_and_changed_payload_is_rejected(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $key = (string) Str::ulid();
        $payload = ['revisions' => ['profile' => 0], 'profile' => ['title' => 'Once']];

        $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk();
        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk();

        $this->assertSame(1, $page->fresh()?->profile_revision);

        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 1], 'profile' => ['title' => 'Different']],
            )
            ->assertConflict();
    }

    public function test_unknown_nested_keys_and_foreign_link_ids_are_rejected(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $foreignLink = Link::factory()->for(Page::factory())->create();

        $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['links' => 0],
                    'links' => [
                        'items' => [[
                            'id' => $foreignLink->id,
                            'title' => 'Foreign',
                            'url' => 'https://example.com',
                            'html' => '<script>alert(1)</script>',
                        ]],
                    ],
                ],
            )
            ->assertUnprocessable();
    }

    public function test_avatar_breakpoints_use_the_same_aggregate_validation_contract(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $breakpoints = [['x' => 640, 'max-width' => 200, 'max-height' => 200]];

        $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['design' => 0],
                    'design' => ['theme_config' => ['avatar' => ['custom' => true, 'breakpoints' => $breakpoints]]],
                ],
            )
            ->assertOk();
        $this->assertSame($breakpoints, $page->fresh()?->theme_config['avatar']['breakpoints']);

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['design' => 1],
                    'design' => ['theme_config' => ['avatar' => ['breakpoints' => []]]],
                ],
            )
            ->assertOk();
        $this->assertSame([], $page->fresh()?->theme_config['avatar']['breakpoints']);

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['design' => 2],
                    'design' => [
                        'theme_config' => [
                            'avatar' => [
                                'breakpoints' => [
                                    ['x' => 640, 'max-width' => 200, 'max-height' => 200],
                                    ['x' => 640, 'max-width' => 100, 'max-height' => 100],
                                ],
                            ],
                        ],
                    ],
                ],
            )
            ->assertUnprocessable();
    }

    public function test_unsafe_page_and_inline_link_css_are_rejected(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();

        $this
            ->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['design' => 0],
                    'design' => ['custom_css' => '.x { background: url(https://tracker.example/pixel); }'],
                ],
            )
            ->assertUnprocessable();

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['links' => 0],
                    'links' => [
                        'items' => [[
                            'client_key' => 'draft',
                            'title' => 'Unsafe',
                            'url' => 'https://example.com',
                            'custom_css' => 'color:red;\" onmouseover=\"alert(1)',
                        ]],
                    ],
                ],
            )
            ->assertUnprocessable();
    }

    public function test_it_requires_page_assignment_and_each_submitted_domain_capability(): void
    {
        $page = Page::factory()->create();
        $unassigned = User::factory()->create();

        $this->patchJson("/api/v1/pages/{$page->slug}/content", [])->assertUnauthorized();
        $this
            ->actingAs($unassigned)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['title' => 'No access']],
            )
            ->assertForbidden();

        $restricted = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ])->create();
        PageAccess::create([
            'user_id' => $restricted->id,
            'page_id' => $page->id,
            'profile' => 'read',
            'design' => 'none',
            'links' => 'write',
            'support' => 'none',
            'analytics' => 'read',
        ]);

        $forbiddenPayloads = [
            ['revisions' => ['profile' => 0], 'profile' => ['title' => 'Profile']],
            ['revisions' => ['design' => 0], 'design' => ['theme_config' => ['qr_code' => 'hide']]],
            ['revisions' => ['support' => 0], 'support' => ['support_links' => []]],
            ['revisions' => ['legal' => 0], 'legal' => ['ids' => []]],
        ];
        foreach ($forbiddenPayloads as $payload) {
            $this
                ->actingAs($restricted)
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
                ->assertForbidden();
        }

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['links' => 0], 'links' => ['items' => []]],
            )
            ->assertOk();
    }

    public function test_it_rejects_unknown_fields_unsafe_urls_and_duplicate_legal_types(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $firstLegal = Legal::query()->create(['type' => LegalType::Imprint, 'name' => 'First']);
        $secondLegal = Legal::query()->create(['type' => LegalType::Imprint, 'name' => 'Second']);

        $invalidPayloads = [
            ['revisions' => [], 'html' => '<script>alert(1)</script>'],
            ['revisions' => ['design' => 0], 'design' => ['theme_config' => ['computed_accent_color' => '#ffffff']]],
            [
                'revisions' => ['profile' => 0],
                'profile' => ['social_links' => [['platform' => 'github', 'url' => 'javascript:alert(1)']]],
            ],
            [
                'revisions' => ['support' => 0],
                'support' => ['support_links' => [['platform' => 'paypal', 'url' => 'javascript:alert(1)']]],
            ],
            [
                'revisions' => ['links' => 0],
                'links' => [
                    'items' => [
                        ['client_key' => 'one', 'title' => 'One', 'url' => 'https://example.com'],
                        ['client_key' => 'two', 'title' => 'Two', 'url' => 'https://example.org', 'id' => null],
                        ['client_key' => 'one', 'title' => 'Duplicate', 'url' => 'https://example.net'],
                    ],
                ],
            ],
            ['revisions' => ['legal' => 0], 'legal' => ['ids' => [$firstLegal->id, $secondLegal->id]]],
        ];

        foreach ($invalidPayloads as $payload) {
            $this
                ->actingAs($user)
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
                ->assertUnprocessable();
        }
    }

    public function test_it_rejects_social_urls_without_a_valid_hostname(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();

        foreach ([
            'https://d',
            'https://-',
            'https://-,de0[COMPLETE_BULLSHIT]',
            'https://example.com/github-user',
        ] as $url) {
            $this
                ->actingAs($user)
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson(
                    "/api/v1/pages/{$page->slug}/content",
                    [
                        'revisions' => ['profile' => 0],
                        'profile' => ['social_links' => [['platform' => 'github', 'url' => $url]]],
                    ],
                )
                ->assertUnprocessable();
        }
    }

    public function test_theme_reset_applies_before_the_other_design_fields(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['theme' => 'aviditas', 'theme_config' => ['qr_code' => 'hide', 'gradient' => 'yoda']]);
        $theme = app(ThemeRegistry::class)->get('aviditas');
        $this->assertNotNull($theme);
        $expected = DesignConfigDefaults::merge(
            DesignConfigDefaults::merge($page->theme_config, DesignConfigDefaults::standard($theme)),
            $accent = ['accent_color' => '#123456', 'accent_color_active' => true],
        );

        $this->actingAs($user)->saveContent($page, 'design', ['reset_to_theme_defaults' => true, 'theme_config' => $accent])
            ->assertOk()
            ->assertJsonPath('data.revisions.design', 1);

        $this->assertEquals($expected, $page->fresh()->theme_config);
    }

    public function test_reset_checks_a_draft_against_the_reset_values(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'theme' => 'aviditas',
            'theme_config' => ['gradient' => 'custom', 'custom_gradient' => 'linear-gradient(90deg, #000000, #ffffff)'],
        ]);

        $this->actingAs($user);
        $this->saveContent($page, 'design', ['theme_config' => ['gradient' => 'custom']])->assertOk();
        $this
            ->saveContent($page, 'design', ['reset_to_theme_defaults' => true, 'theme_config' => ['gradient' => 'custom']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design.theme_config.custom_gradient');
    }

    public function test_icons_are_fetched_for_new_links_and_changed_addresses_only(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        [$kept, $changed] = Link::factory()->for($page)->count(2)->sequence(
            ['url' => 'https://kept.example', 'favicon_path' => 'uploads/favicons/old-kept.ico'],
            ['url' => 'https://before.example', 'favicon_path' => 'uploads/favicons/before.example.ico'],
        )->create();
        Http::fake(['www.google.com/*' => Http::response('icon')]);

        $this->actingAs($user)->saveContent($page, 'links', ['fetch_favicons' => true, 'items' => [
            ['id' => $kept->id, 'title' => 'Kept', 'url' => 'https://kept.example'],
            ['id' => $changed->id, 'title' => 'Changed', 'url' => 'https://after.example'],
            ['client_key' => 'a', 'title' => 'A', 'url' => 'https://a.example'],
            ['client_key' => 'b', 'title' => 'B', 'url' => 'https://b.example'],
            ['client_key' => 'c', 'title' => 'C', 'url' => 'https://c.example', 'favicon_key' => null],
        ]])->assertOk();

        Http::assertSentCount(3);
        $this->assertSame(
            ['uploads/favicons/old-kept.ico', 'uploads/favicons/after.example.ico', 'uploads/favicons/a.example.ico', 'uploads/favicons/b.example.ico', null],
            $page->links()->orderBy('sort_order')->pluck('favicon_path')->all(),
        );
        Storage::disk('public')->assertExists('uploads/favicons/a.example.ico');
    }

    public function test_failing_icon_service_does_not_fail_the_save(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        [$moved, $sameSite] = Link::factory()->for($page)->count(2)->sequence(
            ['url' => 'https://before.example', 'favicon_path' => 'uploads/favicons/before.example.ico'],
            ['url' => 'https://same.example/a', 'favicon_path' => 'uploads/favicons/same.example.ico'],
        )->create();
        Http::fake(['www.google.com/*' => Http::response('', 500)]);

        $this->actingAs($user)->saveContent($page, 'links', ['fetch_favicons' => true, 'items' => [
            ['id' => $moved->id, 'title' => 'Moved', 'url' => 'https://after.example'],
            ['id' => $sameSite->id, 'title' => 'Same site', 'url' => 'https://same.example/b'],
            ['client_key' => 'a', 'title' => 'A', 'url' => 'https://a.example'],
        ]])->assertOk();

        $this->assertSame(
            [null, 'uploads/favicons/same.example.ico', null],
            $page->links()->orderBy('sort_order')->pluck('favicon_path')->all(),
        );
    }

    /** @param array<string, mixed> $fields */
    private function saveContent(Page $page, string $area, array $fields): TestResponse
    {
        return $this->withHeader('Idempotency-Key', (string) Str::ulid())->patchJson("/api/v1/pages/{$page->slug}/content", [
            'revisions' => [$area => $page->fresh()->{$area.'_revision'}],
            $area => $fields,
        ]);
    }
}
