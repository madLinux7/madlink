<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SvgSanitizer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SvgSanitizerTest extends TestCase
{
    private const string OPEN = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">';

    public function test_detection_reads_the_root_element_and_not_the_guessed_file_type(): void
    {
        $sanitizer = app(SvgSanitizer::class);
        foreach (glob(base_path('tests/Fixtures/svg/*.svg')) ?: [] as $fixture) {
            $this->assertTrue($sanitizer->isSvg($fixture), $fixture);
        }
        $this->assertTrue($sanitizer->isSvg(base_path('tests/Fixtures/svg/illustrator.svg')));
        // finfo calls this one plain text.
        $this->assertTrue($sanitizer->isSvg($this->file(
            '<s:svg xmlns:s="http://www.w3.org/2000/svg" width="5" height="5"><s:rect width="5" height="5"/></s:svg>',
        )));
        foreach ([
            'html root' => '<html xmlns="http://www.w3.org/1999/xhtml"><body><svg xmlns="http://www.w3.org/2000/svg"/></body></html>',
            'no namespace' => '<svg width="5" height="5"><rect width="5" height="5"/></svg>',
            'foreign namespace' => '<svg xmlns="http://example.com/other" width="5" height="5"/>',
            'raster image' => file_get_contents(base_path('tests/Fixtures/svg/neighbour.png')),
            'empty file' => '',
        ] as $case => $content) {
            $this->assertFalse($sanitizer->isSvg($this->file($content)), $case);
        }
        // An upload that failed in transit has an empty path.
        foreach (['', Storage::disk('local')->path('missing.svg')] as $path) {
            $this->assertFalse($sanitizer->isSvg($path));
        }
    }

    public function test_the_sanitized_copy_is_the_only_file_of_a_directory_that_is_removed_afterwards(): void
    {
        $upload = base_path('tests/Fixtures/svg/script-onload.svg');
        $seen = app(SvgSanitizer::class)->sanitize($upload, function (string $clean) use ($upload): string {
            $this->assertNotSame(\dirname($upload), \dirname($clean));
            $this->assertSame(['image.svg'], array_values(array_diff(scandir(\dirname($clean)), ['.', '..'])));
            $content = file_get_contents($clean);
            $this->assertStringContainsString('<rect', $content);
            foreach (['<script', 'onload', 'alert', 'example.com'] as $removed) {
                $this->assertStringNotContainsString($removed, $content);
            }

            return $clean;
        });
        $this->assertDirectoryDoesNotExist(\dirname($seen));

        try {
            app(SvgSanitizer::class)->sanitize($upload, function (string $clean) use (&$seen): void {
                $seen = $clean;
                throw new RuntimeException('The caller failed.');
            });
            $this->fail('The caller\'s failure must pass through.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The caller failed.', $exception->getMessage());
            $this->assertDirectoryDoesNotExist(\dirname($seen));
        }
    }

    public function test_the_nesting_and_size_limits_admit_their_exact_value(): void
    {
        $nested = fn (int $levels): string => self::OPEN.str_repeat('<g>', $levels - 1).str_repeat('</g>', $levels - 1).'</svg>';
        $sized = fn (int $bytes): string => self::OPEN.'<!--'.str_repeat('x', $bytes - \strlen(self::OPEN) - 13).'--></svg>';
        $this->assertSame(1_048_576, \strlen($sized(1_048_576)));

        $this->assertTrue($this->sanitizes($nested(64)));
        $this->assertFalse($this->sanitizes($nested(65)));
        $this->assertTrue($this->sanitizes($sized(1_048_576)));
        $this->assertFalse($this->sanitizes($sized(1_048_577)));
    }

    /** @return array<string, array{string}> */
    public static function refusedInput(): array
    {
        return [
            'malformed XML' => [self::OPEN.'<g></svg>'],
            'no SVG root' => ['<html><body/></html>'],
            'SVG root outside the SVG namespace' => ['<svg width="5" height="5"><rect width="5" height="5"/></svg>'],
            'not XML' => ['plain text'],
        ];
    }

    #[DataProvider('refusedInput')]
    public function test_input_that_is_not_well_formed_svg_is_refused(string $content): void
    {
        $this->assertFalse($this->sanitizes($content));
    }

    public function test_output_over_the_limit_is_refused(): void
    {
        config(['madlink.svg.max_output_bytes' => 100]);

        $this->assertFalse($this->sanitizes(file_get_contents(base_path('tests/Fixtures/svg/figma.svg'))));
    }

    public function test_a_sanitizer_that_fails_or_runs_too_long_refuses_the_file(): void
    {
        config(['madlink.svg.binary' => $this->program("echo partial > \"$2\"\nexit 1")]);
        $this->assertFalse($this->sanitizes(self::OPEN.'</svg>'));

        config(['madlink.svg.binary' => $this->program('exec sleep 30'), 'madlink.svg.timeout_seconds' => 1]);
        $started = microtime(true);
        $this->assertFalse($this->sanitizes(self::OPEN.'</svg>'));
        $this->assertLessThan(3.0, microtime(true) - $started);
    }

    public function test_a_sanitizer_that_cannot_be_started_is_a_server_error_and_not_a_refusal(): void
    {
        $notExecutable = $this->file('#!/bin/sh');
        foreach (['/nonexistent/svg-hush', $notExecutable] as $binary) {
            config(['madlink.svg.binary' => $binary]);
            try {
                $this->sanitizes(self::OPEN.'</svg>');
                $this->fail('A sanitizer that cannot start must not answer for the file.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString($binary, $exception->getMessage());
            }
        }
    }

    private function sanitizes(string $content): bool
    {
        try {
            return app(SvgSanitizer::class)->sanitize($this->file($content), fn (string $clean): bool => is_file($clean));
        } catch (ValidationException $exception) {
            $this->assertSame(['file' => ['code' => 'invalid_media_upload', 'params' => []]], $exception->errors());

            return false;
        }
    }

    private function file(string $content): string
    {
        $path = 'svg-sanitizer/'.bin2hex(random_bytes(8));
        Storage::disk('local')->put($path, $content);

        return Storage::disk('local')->path($path);
    }

    private function program(string $script): string
    {
        $path = $this->file("#!/bin/sh\n".$script."\n");
        chmod($path, 0o755);

        return $path;
    }
}
