<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Distribution\ThemeArchive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Concerns\ThemePackages;

final class ThemeArchiveTest extends TestCase
{
    use ThemePackages;

    public function test_regular_package_bytes_are_preserved(): void
    {
        $files = $this->packageFiles('example');
        $this->assertSame($files, new ThemeArchive()->files($this->archive('example', $files), 'example'));
    }

    public static function hostileEntries(): iterable
    {
        yield ['../escape', '0'];
        yield ['../../escape', '0'];
        yield ['/absolute', '0'];
        yield ['link', '1'];
        yield ['link', '2'];
        yield ['device', '3'];
        yield ['fifo', '6'];
        yield ['extension', 'x'];
        yield ['.git/config', '0'];
    }

    #[DataProvider('hostileEntries')]
    public function test_unsafe_entries_are_rejected_before_extraction(string $path, string $type): void
    {
        $this->expectException(RuntimeException::class);
        new ThemeArchive()->files($this->archive('example', [$path => 'payload'], $type), 'example');
    }

    public function test_expansion_limit_and_wrong_root_are_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new ThemeArchive()->files($this->archive('example', ['large' => str_repeat(
            'x',
            (5 * 1024 * 1024) + 1,
        )]), 'example');
    }

    public function test_truncated_archive_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        new ThemeArchive()->files(substr($this->archive('example', ['file' => 'bytes']), 0, -10), 'example');
    }
}
