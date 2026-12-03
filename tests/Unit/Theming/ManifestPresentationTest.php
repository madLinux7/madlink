<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Manifest\ManifestSchema;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ManifestPresentationTest extends TestCase
{
    private function manifest(array $extra = []): array
    {
        return [
            ...[
                'slug' => 'example',
                'name' => 'Example',
                'theme_version' => 1,
                'contract_version' => 1,
                'madlink_min_version' => '0.1.0',
                'preview_gradient' => 'brand-default',
                'link_type' => 'link_button',
                'avatar_customizable' => false,
                'default_config' => (object) [],
            ],
            ...$extra,
        ];
    }

    private function faults(array $extra): array
    {
        return new ManifestSchema()->faults(
            TomlManifest::decode(TomlManifest::encode($this->manifest($extra))),
            'example',
            false,
            '0.1.0',
        );
    }

    public function test_six_unicode_tags_and_screenshots_and_localized_summary_are_supported(): void
    {
        $this->assertSame(
            [],
            $this->faults([
                'tags' => ['Modern', "O\u{0308}kologisch", 'Retro-futuristisch', 'UI', '3D', 'Classic'],
                'screenshots' => ['1.png', '2.jpg', '3.webp', '4.gif', '5.jpeg', 'thumbnail.png'],
                'summary' => (object) ['en' => 'English summary', 'de' => 'Deutscher Kurztext'],
            ]),
        );
        $this->assertContains('tags', ManifestSchema::FIELDS);
        $this->assertContains('screenshots', ManifestSchema::FIELDS);
        $this->assertContains('summary', ManifestSchema::FIELDS);
    }

    #[DataProvider('invalidPresentation')]
    public function test_invalid_presentation_metadata_is_rejected(string $field, mixed $value): void
    {
        $this->assertStringContainsString($field, implode(' ', $this->faults([$field => $value])));
    }

    public static function invalidPresentation(): iterable
    {
        foreach ([
            'modern',
            'retro-futuristisch',
            '24',
            '_Modern',
            'AB--CD',
            'ABCDEFG',
            '-Modern',
            'Modern-',
            'AB_CD',
            'AbC',
            str_repeat('A', 25),
        ] as $tag) {
            yield 'tag '.$tag => ['tags', [$tag]];
        }
        yield 'seven tags' => ['tags', ['Modern', 'Classic', 'Buttons', 'Tiles', 'Dark', 'Light', 'UI']];
        yield 'case duplicate' => ['tags', ['Modern', 'MODERN']];
        yield 'nfc duplicate' => ['tags', ['Öko', "O\u{0308}ko"]];
        yield 'tag wrong type' => ['tags', ['Modern', 3]];
        yield 'tag object' => ['tags', (object) ['one' => 'Modern']];
        yield 'summary no english' => ['summary', (object) ['de' => 'Hallo']];
        yield 'summary unknown locale' => ['summary', (object) ['en' => 'Hello', 'fr' => 'Bonjour']];
        yield 'summary too long' => ['summary', (object) ['en' => str_repeat('a', 161)]];
        yield 'summary wrong type' => ['summary', 'Hello'];
        foreach (['../1.png', 'assets/1.png', 'https://example.com/a.png', '1.svg', '1.png?x=1', 'a\\b.png'] as $path) {
            yield 'path '.$path => ['screenshots', [$path]];
        }
        yield 'seven screenshots' => ['screenshots', array_map(fn ($n) => $n.'.png', range(1, 7))];
        yield 'duplicate screenshot' => ['screenshots', ['1.png', '1.png']];
        yield 'screenshot object' => ['screenshots', [(object) ['src' => '1.png']]];
    }

    public function test_declared_images_require_safe_matching_bounded_inventory_bytes(): void
    {
        $png = $this->png();
        $manifest = TomlManifest::encode($this->manifest(['screenshots' => ['1.png']]));
        $policy = new ThemeAssetPolicy;
        $this->assertSame([], $policy->validate(['theme.toml' => $manifest, '1.png' => $png]));
        foreach ([[], ['1.png' => '<svg></svg>'], ['1.png' => $png.str_repeat(' ', 2 * 1024 * 1024)]] as $files) {
            $this->assertStringContainsString('1.png', implode(' ', $policy->validate([
                'theme.toml' => $manifest,
                ...$files,
            ])));
        }
        $wide = imagecreatetruecolor(4097, 1);
        ob_start();
        imagepng($wide);
        $bytes = ob_get_clean();
        $this->assertNotEmpty($policy->validate(['theme.toml' => $manifest, '1.png' => $bytes]));
    }

    public function test_theme_metadata_survives_fault_copy_and_unusable_readme_does_not_break_loading(): void
    {
        $root = storage_path('framework/testing/presentation-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($root.'/example');
        try {
            file_put_contents(
                $root.'/example/theme.toml',
                TomlManifest::encode($this->manifest([
                    'summary' => (object) ['en' => 'Example'],
                    'tags' => ["O\u{0308}ko"],
                    'screenshots' => ['1.png'],
                ])),
            );
            file_put_contents($root.'/example/theme.blade.php', '<main>Example</main>');
            file_put_contents($root.'/example/css.blade.php', '.example {color:red}');
            file_put_contents($root.'/example/1.png', $this->png());
            file_put_contents($root.'/example/README.md', str_repeat('a', (128 * 1024) + 1));
            $theme = new ThemeValidator()->validate($root.'/example');
            $this->assertTrue($theme->valid, implode(' ', $theme->faults));
            $this->assertSame(['en' => 'Example'], $theme->summary);
            $this->assertSame(['Öko'], $theme->tags);
            $this->assertSame(['1.png'], $theme->screenshots);
            $copy = $theme->withFault('example fault');
            $this->assertSame($theme->summary, $copy->summary);
            $this->assertSame($theme->tags, $copy->tags);
            $this->assertSame($theme->screenshots, $copy->screenshots);
            unlink($root.'/example/1.png');
            symlink($root.'/example/css.blade.php', $root.'/example/1.png');
            $this->assertFalse(new ThemeValidator()->validate($root.'/example')->valid);
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function png(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
    }
}
