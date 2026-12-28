<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Enums\UploadMediaType;
use App\Exceptions\ApiValidationException;
use finfo;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;
use Throwable;

class MediaValidationService
{
    public function __construct(
        private readonly MediaLimitsService $limits,
        private readonly SvgSanitizer $svg,
    ) {}

    /**
     * @param  bool  $allowSvg  False for a remote fetch, because only an uploaded SVG is accepted.
     */
    public function validate(UploadedFile $file, string $kind, bool $checkSize = true, bool $allowSvg = true): UploadMediaType
    {
        $mime = new finfo(FILEINFO_MIME_TYPE)->file($file->getPathname());
        $svg = $this->svg->isSvg($file->getPathname());
        $type = $svg ? UploadMediaType::Svg : UploadMediaType::tryFrom($mime);
        $background = $kind === 'background';
        $maxBytes = $this->limits->maxMediaSize();
        if ($checkSize && $file->getSize() > $maxBytes) {
            $this->reject(ApiErrorCode::MediaTooLarge, ['max_bytes' => $maxBytes]);
        }
        if (
            $type === null
            // An SVG by finfo alone has no `svg` root in the SVG namespace and would be stored unsanitized.
            // The profile image takes only a square crop, which an SVG reaches as a rendered crop source.
            || $type === UploadMediaType::Svg && (! $svg || ! $allowSvg || $kind === 'profile-image')
            || $type !== UploadMediaType::Svg
            && ! $background
            && ! \in_array($type, [UploadMediaType::Jpeg, UploadMediaType::Png, UploadMediaType::Webp], true)
        ) {
            $this->reject();
        }
        if ($svg) {
            // An SVG may have no pixel size at all; the sanitizer checks it when the file is stored.
            return $type;
        }
        if (str_starts_with($mime, 'image/')) {
            $dimensions = @getimagesize($file->getPathname());
            if (
                $dimensions === false
                || $dimensions[0] < 1
                || $dimensions[1] < 1
            ) {
                $this->reject();
            }
            if (($dimensions[0] * $dimensions[1]) > MediaLimitsService::MAX_SOURCE_PIXELS) {
                $this->reject(ApiErrorCode::ImageTooLarge, [
                    'max_megapixels' => intdiv(MediaLimitsService::MAX_SOURCE_PIXELS, 1_000_000),
                ]);
            }
            $fault = $kind === 'profile-image' ? self::profileImageFault($dimensions[0], $dimensions[1]) : null;
            if ($fault !== null) {
                $this->reject(ApiErrorCode::ProfileImageDimensions, $fault);
            }
        }
        if (\in_array($type, [UploadMediaType::Mp4, UploadMediaType::Webm, UploadMediaType::Gif], true)) {
            $this->validateAnimation($file->getPathname());
        }

        return $type;
    }

    /** @return array{width: int, height: int, min: int}|null the reason why the size does not fit a profile image */
    public static function profileImageFault(int $width, int $height): ?array
    {
        $min = (int) config('madlink.min_image_dimension');

        return $width === $height && $width >= $min ? null : ['width' => $width, 'height' => $height, 'min' => $min];
    }

    private function validateAnimation(string $path): void
    {
        $process = new Process([
            'ffprobe',
            '-v',
            'error',
            '-show_entries',
            'stream=codec_type,width,height:format=format_name',
            '-of',
            'json',
            '-protocol_whitelist',
            'file',
            $path,
        ]);
        $process->setTimeout(5);
        try {
            $process->run();
            $metadata = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->reject();
        }
        $videos = array_filter(
            $metadata['streams'] ?? [],
            fn (array $stream): bool => ($stream['codec_type'] ?? '') === 'video',
        );
        if (
            ! $process->isSuccessful()
            || \count($videos) !== 1
        ) {
            $this->reject();
        }
        $video = reset($videos);
        if (
            ($video['width'] ?? 0) < 1
            || ($video['height'] ?? 0) < 1
        ) {
            $this->reject();
        }
    }

    /** @param array<string, int> $parameters */
    private function reject(ApiErrorCode $code = ApiErrorCode::InvalidMediaUpload, array $parameters = []): never
    {
        throw ApiValidationException::forField('file', $code, $parameters);
    }
}
