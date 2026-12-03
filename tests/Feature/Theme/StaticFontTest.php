<?php

declare(strict_types=1);

namespace Tests\Feature\Theme;

use App\Enums\GlobalSetting;
use App\Enums\LegalType;
use App\Http\Requests\PageContentSaveRequest;
use App\Http\Requests\PagePreviewRenderRequest;
use App\Http\Requests\PageUpdateRequest;
use App\Models\Legal;
use App\Models\Page;
use App\Services\FontService;
use App\Services\GlobalSettingsService;
use App\Services\LegalPageService;
use App\Services\PageViewDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaticFontTest extends TestCase
{
    /** @return list<array{string, string, string, int, string}> */
    public static function staticFonts(): array
    {
        return [
            ['quanticoRegular',    'Quantico Regular',     'Quantico/Quantico-Regular.woff2',    400, 'normal'],
            ['quanticoBold',       'Quantico Bold',        'Quantico/Quantico-Bold.woff2',       700, 'normal'],
            ['quanticoItalic',     'Quantico Italic',      'Quantico/Quantico-Italic.woff2',     400, 'italic'],
            ['quanticoBoldItalic', 'Quantico Bold Italic', 'Quantico/Quantico-BoldItalic.woff2', 700, 'italic'],
            ['abel',               'Abel',                 'Abel/Abel-Regular.woff2',            400, 'normal'],
            ['habibi',             'Habibi',               'Habibi.woff2',                       400, 'normal'],
        ];
    }

    #[DataProvider('staticFonts')]
    public function test_static_faces_resolve_without_changing_saved_weights(
        string $key,
        string $family,
        string $file,
        int $weight,
        string $style,
    ): void {
        $page = new Page([
            'theme' => 'aviditas',
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => $key, 'weight' => 200],
                    'body' => ['family' => 'inter', 'weight' => 800],
                ],
            ],
        ]);
        $stored = $page->theme_config;
        $fonts = app(FontService::class)->resolveForPage($page);

        $this->assertSame($key, $fonts['head']['key']);
        $this->assertSame($family, $fonts['head']['family']);
        $this->assertSame($file, $fonts['head']['file']);
        $this->assertSame($weight, $fonts['head']['weight']);
        $this->assertSame($weight, $fonts['head']['fixedWeight']);
        $this->assertSame($style, $fonts['head']['style']);
        $this->assertSame(800, $fonts['body']['weight']);
        $this->assertSame('normal', $fonts['body']['style']);
        $this->assertSame($stored, $page->theme_config);
        $this->assertFileExists(public_path("fonts/{$file}"));
        $this->assertSame('wOF2', file_get_contents(public_path("fonts/{$file}"), false, null, 0, 4));
        if ($key !== 'habibi') {
            $this->assertFileExists(public_path('fonts/'.dirname($file).'/OFL.txt'));
        }
    }

    public function test_independent_variants_have_accurate_font_face_declarations(): void
    {
        $page = new Page([
            'theme' => 'humilis',
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'quanticoBoldItalic', 'weight' => 100],
                    'body' => ['family' => 'quanticoRegular', 'weight' => 900],
                ],
            ],
        ]);
        $fonts = app(FontService::class)->resolveForPage($page);
        $html = view('pages.components.style.font-faces', ['fontConfig' => $fonts])->render();

        $this->assertStringContainsString("font-family: 'Quantico Bold Italic'", $html);
        $this->assertStringContainsString("font-family: 'Quantico Regular'", $html);
        $this->assertStringContainsString('font-weight: 700;', $html);
        $this->assertStringContainsString('font-weight: 400;', $html);
        $this->assertStringContainsString('font-style: italic;', $html);
        $this->assertStringContainsString('font-style: normal;', $html);
        $this->assertStringNotContainsString('100 900', $html);
    }

    /** @return list<array{string}> */
    public static function staticKeys(): array
    {
        return array_map(fn (array $font): array => [$font[0]], self::staticFonts());
    }

    #[DataProvider('staticKeys')]
    public function test_update_save_and_preview_accept_static_keys_and_preserve_weights(string $key): void
    {
        $config = [
            'font' => [
                'custom' => true,
                'head' => ['family' => $key, 'weight' => 200],
                'body' => ['family' => $key, 'weight' => 900],
            ],
        ];
        foreach ([
            [new PageUpdateRequest, ['theme_config' => $config], 'theme_config'],
            [
                new PageContentSaveRequest,
                ['revisions' => ['design' => 0], 'design' => ['theme_config' => $config]],
                'design.theme_config',
            ],
            [
                new PagePreviewRenderRequest,
                ['revision' => 0, 'page' => ['theme_config' => $config]],
                'page.theme_config',
            ],
        ] as [$request, $payload, $path]) {
            $validator = Validator::make($payload, $request->rules());
            $this->assertTrue($validator->passes(), $validator->errors()->toJson());
            $this->assertSame($config, data_get($validator->validated(), $path));
        }
    }

    public function test_unknown_keys_and_invalid_weights_remain_invalid(): void
    {
        foreach (['unknown-font', 'Quantico Italic'] as $family) {
            $validator = Validator::make([
                'theme_config' => ['font' => ['head' => ['family' => $family, 'weight' => 450]]],
            ], new PageUpdateRequest()->rules());
            $this->assertFalse($validator->passes());
            $this->assertTrue($validator->errors()->has('theme_config.font.head.family'));
            $this->assertTrue($validator->errors()->has('theme_config.font.head.weight'));
        }
    }

    public function test_theme_defaults_and_variable_weights_are_preserved(): void
    {
        foreach ([
            'aviditas' => ['Geist', 700, 600],
            'humilis' => ['Inter', 700, 600],
            'aura' => ['Habibi', 400, 400],
        ] as $theme => [$family, $headWeight, $bodyWeight]) {
            $page = new Page([
                'theme' => $theme,
                'theme_config' => [
                    'font' => [
                        'custom' => false,
                        'head' => ['family' => 'quanticoItalic', 'weight' => 100],
                        'body' => ['family' => 'abel', 'weight' => 900],
                    ],
                ],
            ]);
            $fonts = app(FontService::class)->resolveForPage($page);
            $this->assertSame($family, $fonts['head']['family']);
            $this->assertSame($family, $fonts['body']['family']);
            $this->assertSame($headWeight, $fonts['head']['weight']);
            $this->assertSame($bodyWeight, $fonts['body']['weight']);
            $this->assertSame('normal', $fonts['head']['style']);
        }

        $page = new Page([
            'theme' => 'aviditas',
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'geist', 'weight' => 200],
                    'body' => ['family' => 'inter', 'weight' => 900],
                ],
            ],
        ]);
        $fonts = app(FontService::class)->resolveForPage($page);
        $this->assertSame(200, $fonts['head']['weight']);
        $this->assertSame(900, $fonts['body']['weight']);
        $html = view('pages.components.style.font-faces', ['fontConfig' => $fonts])->render();
        $this->assertSame(2, substr_count($html, 'font-weight: 100 900;'));
    }

    public function test_public_legal_and_canonical_preview_render_role_styles(): void
    {
        $this->mock(GlobalSettingsService::class)
            ->shouldReceive('enabled')
            ->with(GlobalSetting::StrictEuComplianceMode)
            ->andReturn(false);

        DB::enableQueryLog();
        foreach (['aviditas', 'humilis', 'aura'] as $theme) {
            $page = new Page([
                'slug' => 'font-preview',
                'title' => 'Font preview',
                'theme' => $theme,
                'theme_config' => [
                    'font' => [
                        'custom' => true,
                        'head' => ['family' => 'quanticoBoldItalic', 'weight' => 100],
                        'body' => ['family' => 'quanticoRegular', 'weight' => 900],
                    ],
                ],
            ]);
            $page->setRelation('legals', collect());
            $stored = $page->theme_config;
            foreach ([false, true] as $preview) {
                $data = app(PageViewDataService::class)->viewData(
                    Request::create('/font-preview'),
                    $page,
                    collect(),
                    $preview,
                    false,
                );
                $html = view('pages.show', $data)->render();
                $this->assertRoleStyles($html);
                $this->assertStringContainsString('font-style: var(--font-head-style);', $html);
                $this->assertStringContainsString('font-synthesis: var(--font-body-synthesis);', $html);
            }
            $legal = new Legal(['type' => LegalType::PrivacyPolicy, 'content_html' => '<p>Privacy</p>']);
            $html = view('pages.legal.show', app(LegalPageService::class)->viewData(
                Request::create('/font-preview/data-privacy'),
                $page,
                $legal,
            ))->render();
            $this->assertRoleStyles($html);
            $this->assertSame($stored, $page->theme_config);

            $page->theme_config = [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'inter', 'weight' => 300],
                    'body' => ['family' => 'geist', 'weight' => 800],
                ],
            ];
            $data = app(PageViewDataService::class)->viewData(
                Request::create('/font-preview'),
                $page,
                collect(),
                true,
                false,
            );
            $html = view('pages.show', $data)->render();
            $this->assertStringNotContainsString('Quantico', $html);
            $this->assertSame(2, substr_count($html, 'font-weight: 100 900;'));
            $this->assertStringContainsString("--font-head: 'Inter'", $html);
            $this->assertStringContainsString("--font-body: 'Geist'", $html);
            $this->assertStringContainsString('--font-head-weight: 300;', $html);
            $this->assertStringContainsString('--font-body-weight: 800;', $html);
            $this->assertStringContainsString('--font-head-style: normal;', $html);
            $this->assertStringContainsString('--font-head-synthesis: auto;', $html);
            $this->assertStringContainsString('--font-body-synthesis: auto;', $html);
        }
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }

    private function assertRoleStyles(string $html): void
    {
        $this->assertMatchesRegularExpression(
            "/@font-face\\s*\\{[^}]*font-family: 'Quantico Bold Italic';[^}]*font-weight: 700;[^}]*font-style: italic;/s",
            $html,
        );
        $this->assertMatchesRegularExpression(
            "/@font-face\\s*\\{[^}]*font-family: 'Quantico Regular';[^}]*font-weight: 400;[^}]*font-style: normal;/s",
            $html,
        );
        $this->assertStringContainsString("url('/fonts/Quantico/Quantico-BoldItalic.woff2')", $html);
        $this->assertStringContainsString("url('/fonts/Quantico/Quantico-Regular.woff2')", $html);
        $this->assertStringContainsString("--font-head: 'Quantico Bold Italic'", $html);
        $this->assertStringContainsString("--font-body: 'Quantico Regular'", $html);
        $this->assertStringContainsString('--font-head-weight: 700;', $html);
        $this->assertStringContainsString('--font-body-weight: 400;', $html);
        $this->assertStringContainsString('--font-head-style: italic;', $html);
        $this->assertStringContainsString('--font-body-style: normal;', $html);
        $this->assertStringContainsString('--font-head-synthesis: none;', $html);
        $this->assertStringContainsString('--font-body-synthesis: none;', $html);
    }
}
