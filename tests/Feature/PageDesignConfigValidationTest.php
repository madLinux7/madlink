<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\PageContentSaveRequest;
use App\Http\Requests\PagePreviewRenderRequest;
use App\Models\Page;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageDesignConfigValidationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('consumers')]
    public function test_partial_updates_cannot_clear_a_dependency_that_is_still_active(string $consumer): void
    {
        $page = Page::factory()->create(['theme_config' => [
            'gradient' => 'custom',
            'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
            'accent_color_active' => true,
            'accent_color' => '#112233',
        ]]);
        $page->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $this
            ->submitDesign($consumer, $page, ['custom_gradient' => null, 'accent_color' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                $this->configPath($consumer).'.custom_gradient',
                $this->configPath($consumer).'.accent_color',
            ]);

        $this->assertSame($original, $page->fresh()->getAttributes());
    }

    #[DataProvider('consumers')]
    public function test_the_preview_template_client_key_is_reserved(string $consumer): void
    {
        $page = Page::factory()->create();
        $this->actingAs(User::factory()->superadmin()->create());
        $item = ['client_key' => '__preview_link__', 'title' => 'Not a template', 'url' => 'https://example.com'];

        $response = $consumer === 'save'
            ? $this->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("/api/v1/pages/{$page->slug}/content", [
                    'revisions' => ['links' => 0],
                    'links' => ['items' => [$item]],
                ])
            : $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 7,
                'link_delta' => ['base_revision' => 0, 'creates' => [$item]],
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                $consumer === 'save' ? 'links.items.0.client_key' : 'link_delta.creates.0.client_key',
            );
        $this->assertSame(0, $page->links()->count());
    }

    #[DataProvider('consumers')]
    public function test_saved_dependency_values_support_activation_from_a_sparse_draft(string $consumer): void
    {
        $page = Page::factory()
            ->create(['theme_config' => [
                'gradient' => 'brand-default',
                'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                'accent_color_active' => false,
                'accent_color' => '#123456',
                'computed_accent_color' => '#ffffff',
            ]])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $response = $this->submitDesign($consumer, $page, [
            'gradient' => 'custom',
            'accent_color_active' => true,
        ])->assertOk();

        if ($consumer === 'save') {
            $this->assertSame(
                [
                    'gradient' => 'custom',
                    'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                    'accent_color_active' => true,
                    'accent_color' => '#123456',
                    'computed_accent_color' => '#ffffff',
                ],
                $page->fresh()->theme_config,
            );
        } else {
            $this->assertStringContainsString('linear-gradient(90deg, #112233, #445566)', $response->json('data.html'));
            $this->assertStringContainsString('#123456', $response->json('data.html'));
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_a_draft_can_disable_and_clear_dependencies_together(string $consumer): void
    {
        $page = Page::factory()
            ->create(['theme_config' => [
                'gradient' => 'custom',
                'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                'accent_color_active' => true,
                'accent_color' => '#123456',
            ]])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());
        $config = [
            'gradient' => 'brand-default',
            'custom_gradient' => null,
            'accent_color_active' => false,
            'accent_color' => null,
        ];

        $this->submitDesign($consumer, $page, $config)->assertOk();

        if ($consumer === 'save') {
            $this->assertSame($config, $page->fresh()->theme_config);
        } else {
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_valid_design_overrides_and_inactive_values_are_preserved(string $consumer): void
    {
        $page = Page::factory()->create(['theme' => 'aura', 'theme_config' => null])->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());
        $config = [
            'background' => 'gradient',
            'gradient' => 'brand-default',
            'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
            'font' => [
                'custom' => true,
                'head' => ['family' => 'inter', 'weight' => 900],
                'body' => ['family' => 'geist', 'weight' => 100],
            ],
            'avatar' => [
                'custom' => true,
                'border-radius' => '0%',
                'breakpoints' => [['x' => 7680, 'max-width' => 4096, 'max-height' => 1]],
            ],
            'link_button' => [
                'gap_x' => 228,
                'gap_y' => 72,
                'form' => 'rect',
                'shadow_type' => 'glossy',
                'type' => 'outlined',
                'color_custom' => true,
                'default_color' => 'rgba(10, 20, 30, 0.5)',
                'text_color_custom' => true,
                'default_text_color' => 'currentColor',
                'shadow_color_custom' => false,
                'shadow_color' => 'rebeccapurple',
            ],
            'qr_code' => 'hide',
            'accent_color_active' => false,
            'accent_color' => '#123456',
        ];

        $this->submitDesign($consumer, $page, $config)->assertOk();

        if ($consumer === 'save') {
            $this->assertSame($config, $page->fresh()->theme_config);
            $this->assertArrayNotHasKey('computed_accent_color', $page->fresh()->theme_config);
        } else {
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_sparse_nested_updates_preserve_siblings_and_replace_breakpoint_lists(string $consumer): void
    {
        $page = Page::factory()
            ->create([
                'theme' => 'aura',
                'theme_config' => [
                    'font' => [
                        'custom' => true,
                        'head' => ['family' => 'inter', 'weight' => 700],
                        'body' => ['family' => 'geist', 'weight' => 500],
                    ],
                    'avatar' => [
                        'custom' => true,
                        'border-radius' => '25%',
                        'breakpoints' => [
                            ['x' => 640, 'max-width' => 100, 'max-height' => 100],
                            ['x' => 320, 'max-width' => 50, 'max-height' => 50],
                        ],
                    ],
                ],
            ])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $response = $this->submitDesign($consumer, $page, [
            'font' => ['head' => ['weight' => 900]],
            'avatar' => ['breakpoints' => []],
        ])->assertOk();

        if ($consumer === 'save') {
            $this->assertSame(
                [
                    'font' => [
                        'custom' => true,
                        'head' => ['family' => 'inter', 'weight' => 900],
                        'body' => ['family' => 'geist', 'weight' => 500],
                    ],
                    'avatar' => ['custom' => true, 'border-radius' => '25%', 'breakpoints' => []],
                ],
                $page->fresh()->theme_config,
            );
        } else {
            $this->assertStringNotContainsString('data-avatar-breakpoints', $response->json('data.html'));
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_a_null_config_remains_a_no_op_instead_of_resetting_saved_design(string $consumer): void
    {
        $page = Page::factory()
            ->create(['theme_config' => [
                'gradient' => 'custom',
                'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                'accent_color_active' => true,
                'accent_color' => '#123456',
            ]])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $this->submitDesign($consumer, $page, null)->assertOk();

        $this->assertSame($page->theme_config, $page->fresh()->theme_config);
        if ($consumer === 'preview') {
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_dependency_validation_does_not_expand_or_replace_the_validated_draft(string $consumer): void
    {
        $page = Page::factory()
            ->create([
                'theme_config' => [
                    'gradient' => 'custom',
                    'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                    'accent_color_active' => false,
                    'accent_color' => '#123456',
                    'computed_accent_color' => '#ffffff',
                    'legacy_private_key' => 'not an author input',
                    'font' => ['head' => ['family' => 'inter', 'weight' => 700]],
                ],
            ])
            ->refresh();
        $original = $page->getAttributes();
        $user = User::factory()->superadmin()->create();
        $draft = [
            'custom_gradient' => 'linear-gradient(45deg, #abcdef, #fedcba)',
            'accent_color_active' => true,
            'font' => ['head' => ['weight' => 900]],
        ];
        $payload = $consumer === 'save'
            ? ['revisions' => ['design' => 0], 'design' => ['theme_config' => $draft]]
            : ['revision' => 7, 'page' => ['theme_config' => $draft]];
        $requestClass = $consumer === 'save' ? PageContentSaveRequest::class : PagePreviewRenderRequest::class;
        $request = $requestClass::create('/pages/'.$page->slug, 'POST', $payload);
        $route = new Route('POST', 'pages/{page}', static fn (): null => null);
        $route->bind($request);
        $route->setParameter('page', $page);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));
        $request->setRouteResolver(static fn (): Route => $route);
        $request->setUserResolver(static fn (): User => $user);

        $request->validateResolved();

        $this->assertSame($payload, $request->validated());
        $this->assertSame($payload, $request->all());
        $this->assertSame($original, $page->fresh()->getAttributes());
    }

    #[DataProvider('consumers')]
    public function test_new_draft_dependency_values_win_over_the_saved_values(string $consumer): void
    {
        $page = Page::factory()
            ->create(['theme_config' => [
                'gradient' => 'custom',
                'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                'accent_color_active' => true,
                'accent_color' => '#123456',
            ]])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $response = $this->submitDesign($consumer, $page, [
            'custom_gradient' => 'linear-gradient(45deg, #abcdef, #fedcba)',
            'accent_color' => '#654321',
        ])->assertOk();

        if ($consumer === 'save') {
            $this->assertSame(
                [
                    'gradient' => 'custom',
                    'custom_gradient' => 'linear-gradient(45deg, #abcdef, #fedcba)',
                    'accent_color_active' => true,
                    'accent_color' => '#654321',
                ],
                $page->fresh()->theme_config,
            );
        } else {
            $this->assertStringContainsString('linear-gradient(45deg, #abcdef, #fedcba)', $response->json('data.html'));
            $this->assertStringContainsString('#654321', $response->json('data.html'));
            $this->assertSame($original, $page->fresh()->getAttributes());
        }
    }

    #[DataProvider('consumers')]
    public function test_valid_design_does_not_bypass_existing_media_social_and_support_validation(string $consumer): void
    {
        $page = Page::factory()->create()->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());
        $design = ['theme_config' => ['qr_code' => 'hide'], 'background_asset_key' => (string) Str::ulid()];
        $profile = ['social_links' => [['platform' => 'github', 'url' => 'https://example.com/not-github']]];
        $support = ['support_links' => [['platform' => 'paypal', 'url' => 'javascript:alert(1)']]];

        if ($consumer === 'save') {
            $response = $this->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("/api/v1/pages/{$page->slug}/content", [
                    'revisions' => ['profile' => 0, 'design' => 0, 'support' => 0],
                    'profile' => $profile,
                    'design' => $design,
                    'support' => $support,
                ]);
            $fields = ['design.background_asset_key', 'profile.social_links.0.url', 'support.support_links.0.url'];
        } else {
            $response = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 7,
                'page' => [...$profile, ...$design, ...$support],
            ]);
            $fields = ['page.background_asset_key', 'page.social_links.0.url', 'page.support_links.0.url'];
        }

        $response->assertUnprocessable()->assertJsonValidationErrors($fields);
        $this->assertSame($original, $page->fresh()->getAttributes());
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidDesignConfigs')]
    public function test_shared_design_rules_reject_invalid_input(string $consumer, array $config, string $field): void
    {
        $page = Page::factory()->create(['theme_config' => null])->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $this
            ->submitDesign($consumer, $page, $config)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($this->configPath($consumer).($field === '' ? '' : '.'.$field));

        $this->assertSame($original, $page->fresh()->getAttributes());
    }

    public function test_put_design_updates_validate_saved_dependencies_and_preserve_unmodified_values(): void
    {
        $page = Page::factory()
            ->create([
                'theme_config' => [
                    'gradient' => 'brand-default',
                    'custom_gradient' => 'linear-gradient(90deg, #112233, #445566)',
                    'accent_color_active' => true,
                    'accent_color' => '#123456',
                    'computed_accent_color' => '#ffffff',
                    'link_button' => ['gap_y' => '32', 'form' => 'rect'],
                ],
            ])
            ->refresh();
        $original = $page->getAttributes();
        $this->actingAs(User::factory()->superadmin()->create());

        $this->submitDesign('update', $page, [
            'accent_color' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('theme_config.accent_color');
        $this->assertSame($original, $page->fresh()->getAttributes());

        $this->submitDesign('update', $page, [
            'gradient' => 'custom',
            'link_button' => ['gap_y' => 32],
        ])->assertOk();

        $expected = $page->theme_config;
        $expected['gradient'] = 'custom';
        $expected['link_button']['gap_y'] = 32;
        $this->assertSame($expected, $page->fresh()->theme_config);
        $this->assertSame($page->design_revision + 1, $page->fresh()->design_revision);

        $this->submitDesign('update', $page->fresh(), [
            'accent_color_active' => false,
            'accent_color' => null,
        ])->assertOk();
        $this->assertFalse($page->fresh()->theme_config['accent_color_active']);
        $this->assertNull($page->fresh()->theme_config['accent_color']);
    }

    public function test_put_design_updates_replace_a_shorter_breakpoint_list(): void
    {
        $page = $this->pageWithTwoBreakpoints();
        $this->actingAs(User::factory()->superadmin()->create());
        $breakpoints = [['x' => 960, 'max-width' => 300, 'max-height' => 300]];

        $this->submitDesign('update', $page, ['avatar' => ['breakpoints' => $breakpoints]])->assertOk();

        $this->assertSame(
            ['custom' => true, 'border-radius' => '25%', 'breakpoints' => $breakpoints],
            $page->fresh()->theme_config['avatar'],
        );
    }

    public function test_content_saves_that_change_media_replace_a_shorter_breakpoint_list(): void
    {
        $page = $this->pageWithTwoBreakpoints();
        $this->actingAs(User::factory()->superadmin()->create());
        $breakpoints = [['x' => 960, 'max-width' => 300, 'max-height' => 300]];

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['design' => $page->design_revision],
                'design' => [
                    'background_asset_key' => null,
                    'theme_config' => ['avatar' => ['breakpoints' => $breakpoints]],
                ],
            ])
            ->assertOk();

        $this->assertSame(
            ['custom' => true, 'border-radius' => '25%', 'breakpoints' => $breakpoints],
            $page->fresh()->theme_config['avatar'],
        );
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function invalidDesignConfigs(): iterable
    {
        $cases = [
            'missing custom gradient' => [['gradient' => 'custom'], 'custom_gradient'],
            'missing active accent' => [['accent_color_active' => true], 'accent_color'],
            'numeric boolean' => [['accent_color_active' => 1], 'accent_color_active'],
            'font boolean string' => [['font' => ['custom' => '1']], 'font.custom'],
            'avatar boolean string' => [['avatar' => ['custom' => '0']], 'avatar.custom'],
            'button boolean number' => [['link_button' => ['color_custom' => 1]], 'link_button.color_custom'],
            'weight string' => [['font' => ['head' => ['weight' => '700']]], 'font.head.weight'],
            'fractional weight' => [['font' => ['body' => ['weight' => 700.5]]], 'font.body.weight'],
            'unsupported weight' => [['font' => ['body' => ['weight' => 750]]], 'font.body.weight'],
            'unknown font' => [['font' => ['head' => ['family' => 'remote-font']]], 'font.head.family'],
            'gap string' => [['link_button' => ['gap_x' => '10']], 'link_button.gap_x'],
            'gap out of range' => [['link_button' => ['gap_y' => 73]], 'link_button.gap_y'],
            'css declaration color' => [
                ['link_button' => ['default_color' => 'red; position: fixed']],
                'link_button.default_color',
            ],
            'css variable color' => [
                ['link_button' => ['default_text_color' => 'var(--attacker)']],
                'link_button.default_text_color',
            ],
            'external color' => [
                ['link_button' => ['shadow_color' => 'url(https://example.com)']],
                'link_button.shadow_color',
            ],
            'invalid inactive gradient' => [
                ['gradient' => 'brand-default', 'custom_gradient' => 'url(https://example.com)'],
                'custom_gradient',
            ],
            'unknown gradient' => [['gradient' => 'unknown'], 'gradient'],
            'blank background' => [['background' => ''], 'background'],
            'unknown qr option' => [['qr_code' => 'sometimes'], 'qr_code'],
            'invalid accent hex' => [['accent_color' => '#fff'], 'accent_color'],
            'computed client key' => [['computed_accent_color' => '#ffffff'], ''],
            'media client key' => [['background_path' => 'private/image.png'], ''],
            'unknown nested key' => [['font' => ['head' => ['url' => 'https://example.com/font']]], 'font.head'],
            'non map font' => [['font' => 'inter'], 'font'],
            'non map avatar' => [['avatar' => true], 'avatar'],
            'invalid radius' => [['avatar' => ['border-radius' => '51%']], 'avatar.border-radius'],
            'non list breakpoints' => [
                ['avatar' => ['breakpoints' => ['desktop' => ['x' => 640, 'max-width' => 100, 'max-height' => 100]]]],
                'avatar.breakpoints',
            ],
            'too many breakpoints' => [['avatar' => ['breakpoints' => array_fill(0, 11, [
                'x' => 640,
                'max-width' => 100,
                'max-height' => 100,
            ])]], 'avatar.breakpoints'],
            'non array breakpoints' => [['avatar' => ['breakpoints' => false]], 'avatar.breakpoints'],
            'breakpoint integer string' => [
                ['avatar' => ['breakpoints' => [['x' => '640', 'max-width' => 100, 'max-height' => 100]]]],
                'avatar.breakpoints.0.x',
            ],
            'missing breakpoint dimension' => [
                ['avatar' => ['breakpoints' => [['x' => 640, 'max-width' => 100]]]],
                'avatar.breakpoints.0.max-height',
            ],
            'oversized breakpoint' => [
                ['avatar' => ['breakpoints' => [['x' => 640, 'max-width' => 4097, 'max-height' => 100]]]],
                'avatar.breakpoints.0.max-width',
            ],
            'duplicate breakpoint' => [
                [
                    'avatar' => [
                        'breakpoints' => [
                            ['x' => 640, 'max-width' => 100, 'max-height' => 100],
                            ['x' => 640, 'max-width' => 200, 'max-height' => 200],
                        ],
                    ],
                ],
                'avatar.breakpoints.0.x',
            ],
        ];

        foreach (['save', 'preview', 'update'] as $consumer) {
            foreach ($cases as $name => [$config, $field]) {
                yield $consumer.' '.$name => [$consumer, $config, $field];
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function consumers(): array
    {
        return ['save' => ['save'], 'preview' => ['preview']];
    }

    /** @param array<string, mixed>|null $config */
    private function submitDesign(string $consumer, Page $page, ?array $config): TestResponse
    {
        if ($consumer === 'update') {
            return $this->putJson("/api/v1/pages/{$page->slug}", ['theme_config' => $config]);
        }

        if ($consumer === 'save') {
            return $this->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("/api/v1/pages/{$page->slug}/content", [
                    'revisions' => ['design' => $page->design_revision],
                    'design' => ['theme_config' => $config],
                ]);
        }

        return $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 7,
            'page' => ['theme_config' => $config],
        ]);
    }

    private function pageWithTwoBreakpoints(): Page
    {
        return Page::factory()
            ->create(['theme_config' => ['avatar' => [
                'custom' => true,
                'border-radius' => '25%',
                'breakpoints' => [
                    ['x' => 640, 'max-width' => 100, 'max-height' => 100],
                    ['x' => 320, 'max-width' => 50, 'max-height' => 50],
                ],
            ]]])
            ->refresh();
    }

    private function configPath(string $consumer): string
    {
        return match ($consumer) {
            'save' => 'design.theme_config',
            'update' => 'theme_config',
            default => 'page.theme_config',
        };
    }
}
