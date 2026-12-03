<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use App\Theming\Distribution\RepositoryHttpClient;
use App\Theming\Distribution\ThemeRepository;
use Closure;
use finfo;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

final readonly class RepositoryMetadata
{
    public function __construct(
        private ThemeMediaCache $media,
        private RepositoryHttpClient $http,
    ) {}

    /** @return array{stars:?int,owner:?string,avatar_url:?string,checked_at:?string} */
    public function read(string $repositoryUrl): array
    {
        $record = ThemeRepository::parse($repositoryUrl) !== null
            ? $this->media->record('repository:'.$repositoryUrl)
            : null;
        $avatar = $record !== null ? $this->media->record('repository-avatar:'.$repositoryUrl) : null;

        return [
            'stars' => $record['stars'] ?? null,
            'owner' => $record['owner'] ?? null,
            'avatar_url' => ($avatar['owner'] ?? null) === ($record['owner'] ?? null) ? $avatar['url'] ?? null : null,
            'checked_at' => $record['checked_at'] ?? null,
        ];
    }

    /** @param list<string> $repositoryUrls */
    public function refresh(array $repositoryUrls): void
    {
        $repositories = [];
        foreach (array_unique($repositoryUrls) as $url) {
            $repository = ThemeRepository::parse($url);
            if ($repository === null) {
                continue;
            }
            $repositories[] = $url;
            try {
                $this->refreshOne($url, $repository);
            } catch (Throwable) {
                // Provider availability does not change package approval or cached successful values.
            }
        }
        try {
            $this->media->forgetExcept('repository:', array_map(
                static fn (string $url): string => 'repository:'.$url,
                $repositories,
            ));
            $this->media->forgetExcept('repository-avatar:', array_map(
                static fn (string $url): string => 'repository-avatar:'.$url,
                $repositories,
            ));
        } catch (Throwable) {
            // Media-cache availability does not change catalog refresh success.
        }
    }

    private function refreshOne(string $url, ThemeRepository $repository): void
    {
        $previous = $this->media->record('repository:'.$url);
        $response = $this->http->repository($repository, $this->conditionalHeaders($previous));
        if ($response->status() === 304) {
            if ($previous === null) {
                throw new RuntimeException('Repository returned no initial metadata.');
            }
            $record = $previous;
        } else {
            $data = $response->json();
            $stars = is_array($data)
                ? $data[$repository->host === 'github.com' ? 'stargazers_count' : 'stars_count'] ?? null
                : null;
            $owner = is_array($data['owner'] ?? null) ? $data['owner']['login'] ?? null : null;
            if (
                ! is_array($data)
                || ! is_int($stars)
                || $stars < 0
                || ! is_string($owner)
                || strcasecmp($data['full_name'] ?? '', $repository->path) !== 0
                || strcasecmp($owner, explode('/', $repository->path, 2)[0]) !== 0
            ) {
                throw new RuntimeException('Repository metadata has an invalid identity or star count.');
            }
            $record = [
                'stars' => $stars,
                'owner' => $owner,
                'avatar_source' => is_string($data['owner']['avatar_url'] ?? null)
                    ? $data['owner']['avatar_url']
                    : null,
                ...$this->validators($response),
            ];
        }
        $source = $record['avatar_source'] ?? null;
        if (is_string($source)) {
            $this->refreshAvatar($url, $repository, $record['owner'], $source);
        }
        $record['checked_at'] = now()->toIso8601String();
        $this->media->publish('repository:'.$url, static fn (): array => $record);
    }

    private function refreshAvatar(string $url, ThemeRepository $repository, string $owner, string $source): void
    {
        $previous = $this->media->record('repository-avatar:'.$url);
        try {
            $response = $this->http->avatar(
                $source,
                $repository->host,
                ($previous['source'] ?? null) === $source ? $this->conditionalHeaders($previous) : [],
            );
            if ($response->status() === 304) {
                if ($previous === null) {
                    throw new RuntimeException('Avatar returned no initial image.');
                }

                return;
            }
            $bytes = $response->body();
            $image = @getimagesizefromstring($bytes);
            $mime = new finfo(FILEINFO_MIME_TYPE)->buffer($bytes);
            $extension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => null,
            };
            if (
                $extension === null
                || $image === false
                || $image[0] > 1024
                || $image[1] > 1024
                || ($image['mime'] ?? null) !== $mime
                || strtolower(trim(explode(';', $response->header('Content-Type'))[0])) !== $mime
                || strlen($bytes) > RepositoryHttpClient::AVATAR_MAX_BYTES
            ) {
                throw new RuntimeException('Repository avatar is not a permitted raster image.');
            }
            $validators = $this->validators($response);
            $this->media->publish('repository-avatar:'.$url, static fn (Closure $publish): array => [
                'url' => $publish('avatar.'.$extension, $bytes, $mime),
                'owner' => $owner,
                'source' => $source,
                ...$validators,
            ]);
        } catch (Throwable) {
            // Retain the last usable owner image independently of repository metrics.
        }
    }

    /** @param array<string,mixed>|null $record
     * @return array<string,string>
     */
    private function conditionalHeaders(?array $record): array
    {
        $headers = [];
        foreach (['etag' => 'If-None-Match', 'last_modified' => 'If-Modified-Since'] as $key => $header) {
            if (! is_string($record[$key] ?? null)) {
                continue;
            }

            $headers[$header] = $record[$key];
        }

        return $headers;
    }

    /** @return array{etag:?string,last_modified:?string} */
    private function validators(Response $response): array
    {
        $validators = [];
        foreach (['etag' => 'ETag', 'last_modified' => 'Last-Modified'] as $key => $header) {
            $value = $response->header($header);
            $validators[$key] =
                $value !== '' && strlen($value) <= 1024 && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1
                    ? $value
                    : null;
        }

        return $validators;
    }
}
