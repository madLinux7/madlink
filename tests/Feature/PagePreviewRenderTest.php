<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Dom\HTMLDocument;
use Dom\XPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PagePreviewRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_preserves_same_origin_referrers_for_authenticated_media(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id, 'is_published' => true]);
        $this->actingAs($user);

        $initial = $this->get("/preview/{$page->slug}")->assertOk()->getContent();
        $canonical = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
        ])->assertOk()->json('data.html');

        foreach ([$initial, $canonical] as $html) {
            $this->assertStringContainsString('<meta name="referrer" content="same-origin">', $html);
            $this->assertStringNotContainsString('<meta name="referrer" content="no-referrer">', $html);
        }

        $this->get('/'.$page->slug)->assertOk()
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_schedule_metadata_is_preview_owned_and_replaced_without_writes(): void
    {
        $this->travelTo(Carbon::parse('2026-10-31T10:00:00Z')->setTimezone(config('app.timezone')));
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $link = Link::factory()->for($page)->create([
            'schedule_start' => now()->addHour(),
            'schedule_end' => now()->addHours(2),
        ]);
        $hidden = Link::factory()->for($page)->create(['is_visible' => false, 'schedule_start' => now()->addHour()]);
        $original = $link->fresh()->getAttributes();
        $this->actingAs($user);
        $initial = $this->get("/preview/{$page->slug}")->assertOk()->getContent();
        $canonical = $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'schedule_start' => null, 'schedule_end' => null]],
                    'creates' => [[
                        'client_key' => 'new-scheduled',
                        'title' => 'Draft',
                        'url' => 'https://example.com',
                        'schedule_end' => now()->subHour()->toIso8601String(),
                    ]],
                ],
            ])
            ->assertOk()
            ->json('data.html');
        foreach ([$initial, $canonical] as $html) {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $bodies = $document->getElementsByTagName('body');
            $metadata = json_decode(
                $bodies[0]->getAttribute('data-preview-schedules'),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame(now()->getTimestampMs(), $metadata['now']);
            $this->assertArrayNotHasKey($hidden->id, $metadata['links']);
            if ($html === $initial) {
                $this->assertSame(now()->addHour()->getTimestampMs(), $metadata['links'][$link->id]['start']);
            } else {
                $this->assertNull($metadata['links'][$link->id]['start']);
                $this->assertNull($metadata['links'][$link->id]['end']);
                $this->assertSame(now()->subHour()->getTimestampMs(), $metadata['links']['new-scheduled']['end']);
            }
        }
        $this
            ->get('/'.$page->slug)
            ->assertOk()
            ->assertDontSee('data-preview-schedules', false)
            ->assertDontSee('data-preview-time-excluded', false);
        $this->assertSame($original, $link->fresh()->getAttributes());
        $this->assertSame(2, $page->links()->count());
    }

    public function test_internal_legal_footer_links_open_sheets_in_initial_and_canonical_preview(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['theme' => 'humilis']);

        foreach (LegalType::cases() as $type) {
            $legal = Legal::create([
                'type' => $type,
                'company' => 'Preview Company',
                'address' => 'Berlin',
                'email' => 'preview@example.com',
                'content_html' => '<p>Preview legal content</p>',
            ]);
            $page->legals()->attach($legal);
        }

        $this->actingAs($user);
        $initialHtml = $this->get("/preview/{$page->slug}")->assertOk()->getContent();
        $canonicalHtml = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
        ])->assertOk()->json('data.html');

        foreach ([$initialHtml, $canonicalHtml] as $html) {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $xpath = new XPath($document);
            $xpath->registerNamespace('html', 'http://www.w3.org/1999/xhtml');
            $links = $xpath->query('//html:nav[@aria-label="Legal information"]/html:a');
            $this->assertCount(4, $links);

            foreach ($links as $link) {
                $this->assertStringContainsString("\$dispatch('open-legal',", $link->getAttribute('@click.prevent'));
                $this->assertFalse($link->hasAttribute('onclick'));
            }

            foreach (LegalType::cases() as $type) {
                $this->assertStringContainsString('data-legal-type="'.$type->value.'"', $html);
            }
        }
    }

    public function test_it_renders_a_draft_without_mutating_persisted_models(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['title' => 'Persisted title']);
        $link = Link::factory()->for($page)->create(['title' => 'Persisted link']);
        $pageUpdatedAt = $page->updated_at;
        $linkUpdatedAt = $link->updated_at;

        $response = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 42,
            'page' => ['title' => 'Draft title'],
            'link_delta' => [
                'base_revision' => 0,
                'patches' => [[
                    'id' => $link->id,
                    'title' => 'Draft link title',
                    'url' => 'https://example.com',
                ]],
                'creates' => [[
                    'client_key' => 'draft-link-1',
                    'title' => 'Unsaved link',
                    'url' => 'https://example.org',
                    'is_visible' => true,
                ]],
            ],
        ]);

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.revision', 42);

        $html = $response->json('data.html');
        $this->assertStringContainsString('Draft title', $html);
        $this->assertStringContainsString('Draft link title', $html);
        $this->assertStringContainsString('Unsaved link', $html);
        $this->assertStringNotContainsString('navigator.sendBeacon', $html);
        $this->assertSame($pageUpdatedAt->toISOString(), $page->fresh()?->updated_at->toISOString());
        $this->assertSame($linkUpdatedAt->toISOString(), $link->fresh()?->updated_at->toISOString());
        $this->assertSame(0, $page->fresh()?->profile_revision);
    }

    public function test_avatar_breakpoints_are_validated_and_rendered_in_canonical_preview(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['theme' => 'aura']);

        $response = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'page' => [
                    'theme_config' => [
                        'avatar' => [
                            'custom' => true,
                            'breakpoints' => [['x' => 640, 'max-width' => 200, 'max-height' => 210]],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        $html = $response->json('data.html');
        $this->assertStringContainsString('@media (max-width: 640px)', $html);
        $this->assertStringContainsString('max-height: 210px', $html);

        $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 2,
            'page' => [
                'theme_config' => [
                    'avatar' => [
                        'breakpoints' => [[
                            'x' => 640,
                            'max-width' => 200,
                            'max-height' => 210,
                            'extra' => 1,
                        ]],
                    ],
                ],
            ],
        ])->assertUnprocessable();
    }

    public function test_canonical_preview_omits_avatar_breakpoint_css_for_empty_and_unsupported_themes(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'theme' => 'aura',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'breakpoints' => [['x' => 640, 'max-width' => 200, 'max-height' => 200]],
                ],
            ],
        ]);

        $emptyResponse = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'page' => [
                    'theme_config' => [
                        'avatar' => [
                            'custom' => true,
                            'breakpoints' => [],
                        ],
                    ],
                ],
            ])
            ->assertOk();
        $this->assertStringNotContainsString('data-avatar-breakpoints', $emptyResponse->json('data.html'));

        $unsupportedResponse = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 2,
            'page' => ['theme' => 'aviditas'],
        ])->assertOk();
        $this->assertStringNotContainsString('data-avatar-breakpoints', $unsupportedResponse->json('data.html'));
    }

    public function test_it_renders_a_sparse_link_patch_against_the_persisted_baseline(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['links_revision' => 4]);
        $first = Link::factory()->for($page)->create([
            'title' => 'First persisted link',
            'url' => 'https://first.example.com',
            'sort_order' => 0,
        ]);
        $second = Link::factory()->for($page)->create([
            'title' => 'Second persisted link',
            'url' => 'https://second.example.com',
            'sort_order' => 1,
        ]);
        $firstUpdatedAt = $first->updated_at;

        $response = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 42,
            'link_delta' => [
                'base_revision' => 4,
                'patches' => [[
                    'id' => $first->id,
                    'title' => 'Sparse draft title',
                ]],
            ],
        ]);

        $response->assertOk()->assertJsonPath('data.revision', 42);

        $html = $response->json('data.html');
        $this->assertStringContainsString('Sparse draft title', $html);
        $this->assertStringContainsString('Second persisted link', $html);
        $this->assertLessThan(
            strpos($html, 'Second persisted link'),
            strpos($html, 'Sparse draft title'),
        );
        $this->assertSame('First persisted link', $first->fresh()?->title);
        $this->assertSame($firstUpdatedAt->toISOString(), $first->fresh()?->updated_at->toISOString());
        $this->assertSame(4, $page->fresh()?->links_revision);
        $this->assertSame('Second persisted link', $second->fresh()?->title);
    }

    public function test_it_omits_a_link_disabled_in_a_sparse_preview_patch(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['links_revision' => 4]);
        $visible = Link::factory()->for($page)->create(['title' => 'Visible link']);
        $hidden = Link::factory()->for($page)->create(['title' => 'Disabled link']);

        $response = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 42,
            'link_delta' => [
                'base_revision' => 4,
                'patches' => [[
                    'id' => $hidden->id,
                    'is_visible' => false,
                ]],
            ],
        ]);

        $response->assertOk();

        $html = $response->json('data.html');
        $this->assertStringContainsString('Visible link', $html);
        $this->assertStringNotContainsString('Disabled link', $html);
    }

    public function test_it_rejects_a_sparse_link_delta_with_a_stale_baseline(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['links_revision' => 5]);
        $link = Link::factory()->for($page)->create();

        $response = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 9,
            'link_delta' => [
                'base_revision' => 4,
                'patches' => [['id' => $link->id, 'title' => 'Stale title']],
            ],
        ]);

        $response
            ->assertConflict()
            ->assertJsonPath('data.revision', 9)
            ->assertJsonPath('errors.conflicting_domains.0', 'links')
            ->assertJsonPath('errors.revisions.links', 5);
    }

    public function test_it_applies_sparse_link_creates_deletes_and_ordering(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['links_revision' => 2]);
        $first = Link::factory()->for($page)->create(['title' => 'First', 'sort_order' => 0]);
        $deleted = Link::factory()->for($page)->create(['title' => 'Delete me', 'sort_order' => 1]);
        $third = Link::factory()->for($page)->create(['title' => 'Third', 'sort_order' => 2]);
        $clientKey = 'draft-link-01KZBMVYDNHBRSXYXYPC2HGAPM';

        $response = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 12,
            'link_delta' => [
                'base_revision' => 2,
                'patches' => [['id' => $first->id, 'title' => 'First patched']],
                'creates' => [[
                    'client_key' => $clientKey,
                    'title' => 'Created draft link',
                    'url' => 'https://created.example.com',
                    'is_visible' => true,
                ]],
                'deletes' => [$deleted->id],
                'order' => [$clientKey, $first->id, $third->id],
            ],
        ]);

        $response->assertOk();

        $html = $response->json('data.html');
        $this->assertStringContainsString('Created draft link', $html);
        $this->assertStringContainsString('First patched', $html);
        $this->assertStringContainsString('Third', $html);
        $this->assertStringNotContainsString('Delete me', $html);
        $this->assertLessThan(strpos($html, 'First patched'), strpos($html, 'Created draft link'));
        $this->assertLessThan(strpos($html, 'Third'), strpos($html, 'First patched'));
        $this->assertModelExists($deleted);
    }

    public function test_it_rejects_invalid_sparse_link_operations(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create();
        $foreign = Link::factory()->for(Page::factory())->create();

        foreach ([
            ['patches' => [['id' => $foreign->id, 'title' => 'Foreign']]],
            ['deletes' => [$foreign->id]],
            ['patches' => [['id' => $link->id, 'unknown' => true]]],
            ['patches' => [['id' => $link->id, 'title' => 'Patched']], 'deletes' => [$link->id]],
            ['order' => []],
        ] as $delta) {
            $this
                ->actingAs($user)
                ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                    'revision' => 1,
                    'link_delta' => ['base_revision' => 0, ...$delta],
                ])
                ->assertUnprocessable();
        }

        $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
            'link_delta' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('link_delta.base_revision');
    }

    public function test_sparse_link_validation_uses_effective_persisted_values(): void
    {
        Storage::fake('public');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create([
            'url' => 'https://effective.example.com/profile',
            'schedule_start' => '2026-08-11 10:00:00',
            'schedule_end' => '2026-08-11 12:00:00',
        ]);
        $faviconKey = hash('sha256', 'effective.example.com');
        Storage::disk('public')->put('uploads/favicons/effective.example.com.ico', 'icon');

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 2,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'favicon_key' => $faviconKey]],
                ],
            ])
            ->assertOk();

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 3,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'schedule_start' => '2026-08-11 13:00:00']],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('link_delta.patches.0.schedule_end');
    }

    public function test_a_favicon_for_a_non_public_host_is_rejected(): void
    {
        Storage::fake('public');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create(['url' => 'http://localhost/']);
        Storage::disk('public')->put('uploads/favicons/localhost.ico', 'icon');

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 2,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'favicon_key' => hash('sha256', 'localhost')]],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('link_delta.patches.0.favicon_key');
    }

    public function test_it_requires_authentication_and_rejects_foreign_link_ids(): void
    {
        $page = Page::factory()->create();
        $foreign = Link::factory()->for(Page::factory())->create();

        $this->postJson("/api/v1/pages/{$page->slug}/preview/render", ['revision' => 1])->assertUnauthorized();

        $user = User::factory()->superadmin()->create();
        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [[
                        'id' => $foreign->id,
                        'title' => 'Foreign',
                    ]],
                ],
            ])
            ->assertUnprocessable();
    }

    public function test_it_requires_link_write_access_for_sparse_deltas(): void
    {
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create();
        $readOnlyUser = User::factory()->create();
        PageAccess::create([
            'user_id' => $readOnlyUser->id,
            'page_id' => $page->id,
            'profile' => 'read',
            'design' => 'read',
            'links' => 'read',
            'support' => 'read',
            'analytics' => 'read',
        ]);

        $this
            ->actingAs($readOnlyUser)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'link_delta' => [
                    'base_revision' => 0,
                    'patches' => [['id' => $link->id, 'title' => 'Forbidden']],
                ],
            ])
            ->assertForbidden();
    }

    public function test_it_authorizes_every_submitted_domain_and_rejects_unknown_keys(): void
    {
        $page = Page::factory()->create();
        $unassigned = User::factory()->create();
        $this->actingAs($unassigned)->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
        ])->assertForbidden();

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

        foreach ([
            ['page' => ['title' => 'No profile']],
            ['page' => ['background_asset_key' => null]],
            ['page' => ['support_links' => []]],
            ['legal_ids' => []],
        ] as $draft) {
            $this
                ->actingAs($restricted)
                ->postJson(
                    "/api/v1/pages/{$page->slug}/preview/render",
                    ['revision' => 1, ...$draft],
                )
                ->assertForbidden();
        }

        $this
            ->actingAs(User::factory()->superadmin()->create())
            ->postJson(
                "/api/v1/pages/{$page->slug}/preview/render",
                ['revision' => 1, 'page' => ['theme_config' => ['background_path' => '/secret']]],
            )
            ->assertUnprocessable();

        $this->postJson(
            "/api/v1/pages/{$page->slug}/preview/render",
            ['revision' => 1, 'page' => ['theme_config' => ['link_button' => ['unknown' => true]]]],
        )->assertUnprocessable();
    }

    public function test_partial_theme_preview_preserves_siblings_and_has_no_file_or_http_side_effects(): void
    {
        Storage::fake('public');
        Http::fake();
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'theme' => 'humilis',
            'theme_config' => [
                'gradient' => 'brand-default',
                'link_button' => [
                    'gap_x_custom' => true,
                    'gap_y_custom' => true,
                    'gap_x' => 12,
                    'gap_y' => 14,
                    'form' => 'rounded',
                ],
            ],
        ]);
        $filesBefore = Storage::disk('public')->allFiles();
        $updatedAt = $page->updated_at;

        $response = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 7,
                'page' => ['theme_config' => ['link_button' => ['gap_y' => 20]]],
            ])
            ->assertOk();

        $html = $response->json('data.html');
        $this->assertStringContainsString('var(--preview-link-gap, 20px)', $html);
        $this->assertStringContainsString('var(--preview-link-margin, 12px)', $html);
        $this->assertSame(14, $page->fresh()?->theme_config['link_button']['gap_y']);
        $this->assertSame($updatedAt->toISOString(), $page->fresh()?->updated_at->toISOString());
        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
        Http::assertNothingSent();
    }

    public function test_canonical_preview_uses_link_button_defaults_for_sparse_config(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'theme' => 'humilis',
            'theme_config' => [
                'background' => 'gradient',
                'link_button' => ['shadow_custom' => true, 'shadow_type' => 'inset'],
            ],
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 8,
                'page' => ['theme_config' => ['background' => 'profile_pic']],
            ])
            ->assertOk();

        $html = $response->json('data.html');
        $this->assertStringContainsString('var(--preview-link-gap, 14px)', $html);
        $this->assertStringContainsString('var(--preview-link-margin, 0px)', $html);
        $this->assertStringContainsString('var(--preview-link-radius, 30px)', $html);
        $this->assertStringContainsString('var(--btn-shadow-color, rgb(50, 50, 93))', $html);
        $this->assertStringNotContainsString('--btn-shadow-color:', $html);

        $changed = $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 9,
                'page' => [
                    'theme_config' => ['link_button' => [
                        'gap_x_custom' => true,
                        'gap_y_custom' => true,
                        'gap_y' => 22,
                        'gap_x' => 16,
                        'form' => 'rect',
                    ]],
                ],
            ])
            ->assertOk()
            ->json('data.html');
        $this->assertStringContainsString('var(--preview-link-gap, 22px)', $changed);
        $this->assertStringContainsString('var(--preview-link-margin, 16px)', $changed);
        $this->assertStringContainsString('var(--preview-link-radius, 0)', $changed);

        $reset = $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 10,
                'page' => ['theme_config' => ['background' => 'gradient']],
            ])
            ->assertOk()
            ->json('data.html');
        $this->assertStringContainsString('var(--preview-link-gap, 14px)', $reset);
        $this->assertStringContainsString('var(--preview-link-margin, 0px)', $reset);
        $this->assertStringContainsString('var(--preview-link-radius, 30px)', $reset);
        $this->assertSame(
            ['shadow_custom' => true, 'shadow_type' => 'inset'],
            $page->fresh()?->theme_config['link_button'],
        );
    }

    public function test_canonical_preview_uses_resolved_radius_instead_of_disabled_custom_value(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['theme' => 'humilis']);

        $storedConfig = $page->theme_config;
        foreach ([true, false, true] as $revision => $useThemeDefaults) {
            $html = $this
                ->actingAs($user)
                ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                    'revision' => $revision + 1,
                    'page' => [
                        'theme_config' => ['avatar' => [
                            'custom' => ! $useThemeDefaults,
                            'border-radius' => '10%',
                        ]],
                    ],
                ])
                ->assertOk()
                ->json('data.html');

            $this->assertStringContainsString('--avatar-border-radius: '.($useThemeDefaults ? '50%' : '10%'), $html);
            $this->assertStringNotContainsString('--avatar-border-radius: '.($useThemeDefaults ? '10%' : '50%'), $html);
        }
        $this->assertSame($storedConfig, $page->fresh()?->theme_config);
    }

    public function test_xss_payloads_are_rejected_or_encoded_in_canonical_preview_html(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['theme' => 'humilis']);

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'page' => ['social_links' => [['platform' => 'github', 'url' => 'javascript:alert(1)']]],
            ])
            ->assertUnprocessable();

        $response = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 2,
            'page' => ['support_links' => [['platform' => 'monero', 'url' => "');alert(1);//"]]],
        ])->assertOk();

        $html = $response->json('data.html');
        $this->assertStringNotContainsString("copyToClipboard(\$event, ');alert(1);//)", $html);
        $this->assertStringContainsString('copyToClipboard($event,', $html);
    }
}
