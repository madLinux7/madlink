<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiValidationException;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class ImageProcessingService
{
    public function store(string $source, string $path, int $maximum, bool $lossless = false): void
    {
        $temporary = tempnam(sys_get_temp_dir(), 'madlink-image-');
        if ($temporary === false) {
            throw new \RuntimeException('Cannot allocate image processing file.');
        }
        $output = $temporary.($lossless ? '.png' : '.webp');
        try {
            $this->resize($source, $output, $maximum, $lossless);
            $stream = fopen($output, 'rb');
            try {
                if ($stream === false || ! Storage::disk('local')->put($path, $stream)) {
                    throw new \RuntimeException('The media file could not be stored.');
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } finally {
            @unlink($temporary);
            @unlink($output);
        }
    }

    public function resize(string $source, string $destination, int $maximum, bool $lossless = false): void
    {
        try {
            $this->run([
                'vips', 'thumbnail', $source,
                $destination.($lossless ? '[strip]' : '[Q=85,strip]'),
                (string) $maximum, '--height', (string) $maximum,
                '--size', 'down', '--output-profile', 'srgb', '--fail-on', 'warning',
            ]);
        } catch (Throwable) {
            if (is_file($destination)) {
                unlink($destination);
            }
            throw ApiValidationException::forField('file', ApiErrorCode::InvalidMediaUpload);
        }
    }

    /** @return array{int, int, int} */
    public function averageColor(string $source): array
    {
        $path = tempnam(sys_get_temp_dir(), 'madlink-color-');
        if ($path === false) {
            throw new \RuntimeException('Cannot allocate image processing file.');
        }
        $output = $path.'.png';
        try {
            $this->run(['vips', 'thumbnail', $source, $output.'[strip]', '1', '--height', '1', '--size', 'force', '--output-profile', 'srgb']);
            $values = preg_split('/\s+/', trim($this->run(['vips', 'getpoint', $output, '0', '0'])));

            return [(int) round((float) $values[0]), (int) round((float) ($values[1] ?? $values[0])), (int) round((float) ($values[2] ?? $values[0]))];
        } finally {
            @unlink($path);
            @unlink($output);
        }
    }

    /** @param list<string> $arguments */
    private function run(array $arguments): string
    {
        $process = new Process($arguments, env: ['VIPS_CONCURRENCY' => '2', 'VIPS_DISC_THRESHOLD' => '64m']);
        $process->setTimeout(60);
        $process->mustRun();

        return $process->getOutput();
    }
}
