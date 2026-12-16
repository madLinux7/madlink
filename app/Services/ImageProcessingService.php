<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiValidationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class ImageProcessingService
{
    public function __construct(private readonly SvgSanitizer $svg) {}

    /**
     * Stores what the sanitizer makes of an uploaded SVG: its output as it is, or a raster image rendered from
     * it when a maximum dimension is given. Only the sanitizer reads the upload.
     */
    public function storeSvg(string $upload, string $path, ?int $rasterMaximum = null, bool $lossless = false): void
    {
        $this->svg->sanitize($upload, function (string $clean) use ($path, $rasterMaximum, $lossless): void {
            if ($rasterMaximum === null) {
                $this->put($clean, $path);

                return;
            }
            $this->store($this->renderSvg($clean), $path, $rasterMaximum, $lossless);
        });
    }

    public function store(string $source, string $path, int $maximum, bool $lossless = false): void
    {
        $temporary = tempnam(sys_get_temp_dir(), 'madlink-image-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot allocate image processing file.');
        }
        $output = $temporary.($lossless ? '.png' : '.webp');
        try {
            $this->resize($source, $output, $maximum, $lossless);
            $this->put($output, $path);
        } finally {
            @unlink($temporary);
            @unlink($output);
        }
    }

    /**
     * Copies a local file to a path on the local disk.
     */
    public function put(string $file, string $path): void
    {
        $stream = fopen($file, 'rb');
        try {
            if ($stream === false || ! Storage::disk('local')->put($path, $stream)) {
                throw new RuntimeException('The media file could not be stored.');
            }
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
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

    /**
     * Renders a sanitized SVG to a PNG beside it and returns the PNG's path. The SVG has to be alone in its
     * directory, because librsvg resolves a relative image reference against the directory of the file.
     */
    private function renderSvg(string $svg): string
    {
        $size = (string) config('madlink.svg.render_dimension');
        $output = \dirname($svg).'/render.png';
        try {
            // Without `--size down`, so a small icon is enlarged for the crop dialog.
            $this->run(
                ['vips', 'thumbnail', $svg, $output.'[strip]', $size, '--height', $size, '--output-profile', 'srgb'],
                (float) config('madlink.svg.timeout_seconds'),
            );
        } catch (Throwable) {
            throw ApiValidationException::forField('file', ApiErrorCode::InvalidMediaUpload);
        }

        return $output;
    }

    /** @return array{int, int, int} */
    public function averageColor(string $source): array
    {
        if (strtolower(pathinfo($source, PATHINFO_EXTENSION)) !== 'svg') {
            return $this->averageColorOf($source, 60);
        }

        // Only sanitizer output is stored with this extension. It lies among the media of all accounts, which a
        // relative image reference could pull into the render, so vips reads a copy in a directory of its own.
        return $this->svg->isolated(function (string $copy) use ($source): array {
            File::copy($source, $copy);

            return $this->averageColorOf($copy, (float) config('madlink.svg.timeout_seconds'));
        });
    }

    /** @return array{int, int, int} */
    private function averageColorOf(string $source, float $timeout): array
    {
        $path = tempnam(sys_get_temp_dir(), 'madlink-color-');
        if ($path === false) {
            throw new RuntimeException('Cannot allocate image processing file.');
        }
        $output = $path.'.png';
        try {
            $this->run(['vips', 'thumbnail', $source, $output.'[strip]', '1', '--height', '1', '--size', 'force', '--output-profile', 'srgb'], $timeout);
            $values = preg_split('/\s+/', trim($this->run(['vips', 'getpoint', $output, '0', '0'])));

            return [(int) round((float) $values[0]), (int) round((float) ($values[1] ?? $values[0])), (int) round((float) ($values[2] ?? $values[0]))];
        } finally {
            @unlink($path);
            @unlink($output);
        }
    }

    /** @param list<string> $arguments */
    private function run(array $arguments, float $timeout = 60): string
    {
        $process = new Process($arguments, env: ['VIPS_CONCURRENCY' => '2', 'VIPS_DISC_THRESHOLD' => '64m']);
        $process->setTimeout($timeout);
        $process->mustRun();

        return $process->getOutput();
    }
}
