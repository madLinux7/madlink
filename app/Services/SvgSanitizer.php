<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiValidationException;
use Closure;
use ErrorException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use XMLReader;

class SvgSanitizer
{
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /**
     * Whether the root element is `svg` in the SVG namespace. The file's content decides, not finfo, which calls
     * an SVG with a leading comment plain text and an `svg` root in another namespace an SVG.
     */
    public function isSvg(string $path): bool
    {
        return $this->depth($path, rootOnly: true) > 0;
    }

    /**
     * Hands the sanitized copy of an uploaded SVG to the callback. The copy is the only file in a directory that
     * is removed afterwards, so a renderer resolves its relative references against nothing.
     *
     * @template TResult
     *
     * @param  Closure(string): TResult  $use
     * @return TResult
     *
     * @throws ApiValidationException when the file is refused
     * @throws RuntimeException when the sanitizer cannot be started
     */
    public function sanitize(string $upload, Closure $use): mixed
    {
        /** @var array{binary: string, max_input_bytes: int, max_depth: int, max_output_bytes: int, timeout_seconds: int} $limits */
        $limits = config('madlink.svg');
        // The sanitizer's output grows with the square of the nesting depth.
        $depth = File::size($upload) <= $limits['max_input_bytes'] ? $this->depth($upload) : 0;
        if ($depth < 1 || $depth > $limits['max_depth']) {
            $this->reject();
        }

        return $this->isolated(function (string $clean) use ($upload, $limits, $use): mixed {
            $process = new Process([$limits['binary'], $upload, $clean]);
            $process->setTimeout($limits['timeout_seconds']);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                $this->reject();
            }
            // The shell that executes the command reports a missing or non-executable program with these codes.
            if (\in_array($process->getExitCode(), [126, 127], true)) {
                throw new RuntimeException('The SVG sanitizer could not be started: '.trim($process->getErrorOutput()));
            }
            if (! $process->isSuccessful() || File::size($clean) > $limits['max_output_bytes']) {
                $this->reject();
            }

            return $use($clean);
        });
    }

    /**
     * Hands the callback a file path in a new directory that only this process can read and that is removed
     * afterwards. A renderer given an SVG there finds no other file to pull into the image.
     *
     * @template TResult
     *
     * @param  Closure(string): TResult  $use
     * @return TResult
     */
    public function isolated(Closure $use): mixed
    {
        $directory = sys_get_temp_dir().'/madlink-svg-'.(string) Str::ulid();
        File::makeDirectory($directory, 0o700);
        try {
            return $use($directory.'/image.svg');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * The number of nested element levels of a well-formed SVG, or 1 for its root alone. Zero when the root is
     * not `svg` in the SVG namespace or the part that was read is not well-formed.
     */
    private function depth(string $path, bool $rootOnly = false): int
    {
        $reader = new XMLReader;
        $previous = libxml_use_internal_errors(true);
        try {
            // An upload that failed in transit has no file behind its path. Without LIBXML_NOENT and
            // LIBXML_DTDLOAD the reader expands no entity and fetches no external DTD.
            if (! is_file($path) || ! $reader->open($path, null, LIBXML_NONET)) {
                return 0;
            }
            $depth = 0;
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                $root = $depth === 0;
                if ($root && ($reader->localName !== 'svg' || $reader->namespaceURI !== self::SVG_NAMESPACE)) {
                    return 0;
                }
                $depth = max($depth, $reader->depth + 1);
                if ($root && $rootOnly) {
                    return $depth;
                }
            }

            return $depth;
        } catch (ErrorException) {
            // The framework turns the reader's warning about malformed XML into this exception.
            return 0;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @throws ApiValidationException */
    private function reject(): never
    {
        throw ApiValidationException::forField('file', ApiErrorCode::InvalidMediaUpload);
    }
}
