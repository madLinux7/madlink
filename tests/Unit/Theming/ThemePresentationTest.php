<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Presentation\ThemePresentation;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class ThemePresentationTest extends TestCase
{
    private function extract(
        array $files,
        array $manifest = [],
        ?string $repository = 'https://github.com/author/example',
        ?string $commit = null,
    ): array {
        Http::preventStrayRequests();

        return new ThemePresentation()->extract(
            $files,
            (object) $manifest,
            ['slug' => 'example', 'theme_version' => 1, 'revision' => 'snapshot'],
            $repository,
            $commit ?? str_repeat('a', 40),
            fn (string $path, string $bytes, string $mime) => '/presentation/'.hash('sha256', $bytes).'/'.$path,
        );
    }

    public function test_english_fallback_and_german_precedence_stay_with_exact_identity(): void
    {
        $presentation = $this->extract(['README.md' => '# English'], [
            'summary' => (object) ['en' => 'Summary'],
            'tags' => ['Modern'],
        ]);
        $localized = new ThemePresentation()->localize($presentation, 'de', 'Example');
        $this->assertSame('en', $localized['readme_language']);
        $this->assertStringContainsString('English', $localized['readme_html']);
        $this->assertSame('Summary', $localized['summary']);
        $this->assertSame(
            ['slug' => 'example', 'theme_version' => 1, 'revision' => 'snapshot'],
            $localized['identity'],
        );
        $this->assertSame([['id' => 'modern', 'label' => 'Modern']], $localized['tags']);
        $de = new ThemePresentation()->localize(
            $this->extract(['README.md' => '# English', 'README.de.md' => '# Deutsch']),
            'de',
            'Example',
        );
        $this->assertSame('de', $de['readme_language']);
        $this->assertStringContainsString('Deutsch', $de['readme_html']);
        Http::assertNothingSent();
    }

    public function test_thumbnail_precedes_ordered_screenshots_once_and_alt_is_localized(): void
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
        $p = $this->extract(['thumbnail.png' => $png, '2.png' => $png, '1.png' => $png], [
            'preview_thumbnail' => true,
            'screenshots' => ['2.png', 'thumbnail.png', '1.png'],
        ]);
        $this->assertSame(['thumbnail.png', '2.png', '1.png'], array_column($p['gallery'], 'path'));
        $localized = new ThemePresentation()->localize($p, 'de', 'Example');
        $this->assertSame('Vorschau von Example', $localized['gallery'][0]['alt']);
        $this->assertSame('Screenshot 1 von Example', $localized['gallery'][1]['alt']);
        $this->assertSame([], $this->extract([], ['preview_gradient' => 'brand-default'])['gallery']);
    }

    public function test_readme_removes_raw_html_external_images_and_obfuscated_protocols(): void
    {
        $readme = <<<'MD'
            # Safe
            <script>alert(1)</script>
            <svg onload="alert(1)"></svg>
            <iframe src="https://evil.test"></iframe>

            [bad](javascript:alert(1)) [encoded](%6a%61vascript:alert(1)) [entity](jav&#x61;script:alert(1))
            ![remote](https://evil.test/pixel.png) ![svg](assets/a.svg) ![data](data:image/png;base64,a)
            [secure](https://example.com) [mail](mailto:hello@example.com) [local](#section)
            MD;
        $p = new ThemePresentation()->localize($this->extract(['README.md' => $readme]), 'en', 'Example');
        $html = $p['readme_html'];
        $this->assertStringContainsString('<h1>Safe</h1>', $html);
        foreach ([
            '<script',
            '<svg',
            '<iframe',
            '<img',
            'href="javascript',
            'href="%6a',
            'src="https://evil',
        ] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $html);
        }
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('href="mailto:hello@example.com"', $html);
        $this->assertStringContainsString('href="#section"', $html);
        Http::assertNothingSent();
    }

    public function test_only_inventory_images_are_local_and_relative_links_are_commit_pinned(): void
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
        $readme = '[source](partials/header.blade.php) [escape](../other) ![local](assets/mark.png) ![missing](missing.png) ![escape](../mark.png)';
        $p = $this->extract(['README.md' => $readme, 'assets/mark.png' => $png]);
        $html = $p['readmes']['en'];
        $this->assertStringContainsString(
            'https://github.com/author/example/blob/'.str_repeat('a', 40).'/partials/header.blade.php',
            $html,
        );
        $this->assertStringContainsString('src="/presentation/', $html);
        $this->assertStringNotContainsString('src="missing', $html);
        $this->assertStringNotContainsString('../other', $html);
        $codeberg = $this->extract([
            'README.md' => '[source](LICENSE)',
        ], repository: 'https://codeberg.org/author/example');
        $this->assertStringContainsString(
            'https://codeberg.org/author/example/src/commit/'.str_repeat('a', 40).'/LICENSE',
            $codeberg['readmes']['en'],
        );
    }

    public function test_bad_or_missing_readmes_produce_empty_or_same_package_english_fallback(): void
    {
        foreach (['', "\xff", str_repeat('a', (128 * 1024) + 1), '<script>only active content</script>'] as $bad) {
            $p = new ThemePresentation()->localize(
                $this->extract(['README.md' => '# English', 'README.de.md' => $bad]),
                'de',
                'Example',
            );
            $this->assertSame('en', $p['readme_language']);
        }
        $p = new ThemePresentation()->localize($this->extract([]), 'de', 'Example');
        $this->assertNull($p['readme_html']);
        $this->assertNull($p['readme_language']);
    }

    public function test_network_paths_unknown_protocols_and_invalid_image_bytes_never_become_resources(): void
    {
        $p = $this->extract([
            'README.md' =>
                '# Safe'
                    ."\n\n"
                    .'[network](//evil.test/a) [file](file:///etc/passwd) [tel](tel:123) ![fake](fake.png) ![encoded](%2e%2e/fake.png)',
            'fake.png' => '<svg></svg>',
        ]);
        $html = $p['readmes']['en'];
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringNotContainsString('<img', $html);
        Http::assertNothingSent();
    }

    public function test_relative_links_without_known_commit_do_not_invent_a_default_branch(): void
    {
        $p = new ThemePresentation()->extract(
            ['README.md' => '# Safe'."\n\n".'[source](LICENSE)'],
            (object) [],
            ['slug' => 'example'],
            'https://github.com/author/example',
            null,
            fn (): ?string => null,
        );
        $this->assertStringNotContainsString('href=', $p['readmes']['en']);
    }

    public function test_media_publication_failure_aborts_extraction_even_when_image_is_only_in_readme(): void
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cache budget exhausted');
        new ThemePresentation()->extract(
            ['README.md' => '![image](./1.png)', '1.png' => $png],
            (object) [],
            ['slug' => 'example'],
            null,
            null,
            static function (): never {
                throw new RuntimeException('cache budget exhausted');
            },
        );
    }
}
