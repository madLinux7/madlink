<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Enums\UploadMediaType;
use App\Exceptions\ApiValidationException;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

class MediaValidationService
{
    public function __construct(private readonly MediaLimitsService $limits) {}

    public function validate(UploadedFile $file, string $kind, bool $checkSize = true): UploadMediaType
    {
        $mime = new \finfo(FILEINFO_MIME_TYPE)->file($file->getPathname());
        $type = UploadMediaType::tryFrom($mime);
        $background = $kind === 'background';
        $maxBytes = $this->limits->maxMediaSize();
        if (
            $type === null
            || ($checkSize && $file->getSize() > $maxBytes)
            || ! $background
            && ! in_array($type, [UploadMediaType::Jpeg, UploadMediaType::Png, UploadMediaType::Webp], true)
        ) {
            $this->reject();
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
            if (
                $kind === 'profile-image'
                && (
                    $dimensions[0] !== $dimensions[1]
                    || $dimensions[0] < (int) config('madlink.min_image_dimension')
                )
            ) {
                $this->reject();
            }
        }
        if (in_array($type, [UploadMediaType::Mp4, UploadMediaType::Webm, UploadMediaType::Gif], true)) {
            $this->validateAnimation($file->getPathname());
        }

        return $type;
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
        } catch (\Throwable) {
            $this->reject();
        }
        $videos = array_filter(
            $metadata['streams'] ?? [],
            fn (array $stream): bool => ($stream['codec_type'] ?? '') === 'video',
        );
        if (
            ! $process->isSuccessful()
            || count($videos) !== 1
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

    private function reject(): never
    {
        throw ApiValidationException::forField('file', ApiErrorCode::InvalidMediaUpload);
    }
}
