<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

/** Canonical public theme sources; all download endpoints stay on known hosts. */
final readonly class ThemeRepository
{
    private function __construct(
        public string $host,
        public string $path,
    ) {}

    public static function parse(mixed $url): ?self
    {
        if (
            ! is_string($url)
            || preg_match(
                '~\Ahttps://(github\.com|codeberg\.org)/([A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)+)\z~',
                $url,
                $matches,
            ) !== 1
        ) {
            return null;
        }
        $segments = explode('/', $matches[2]);
        if (
            count($segments) !== 2
            || array_any($segments, static fn (string $segment): bool => str_ends_with($segment, '.git'))
        ) {
            return null;
        }

        return new self($matches[1], $matches[2]);
    }

    public function inventoryUrl(string $commit, int $page): string
    {
        return match ($this->host) {
            'github.com' => 'https://api.github.com/repos/'.$this->path.'/git/trees/'.$commit.'?recursive=1',
            'codeberg.org' => 'https://codeberg.org/api/v1/repos/'
                .$this->path
                .'/git/trees/'
                .$commit
                .'?recursive=true&per_page=100&page='
                .$page,
        };
    }

    public function archiveUrl(string $commit): string
    {
        return match ($this->host) {
            'github.com' => 'https://codeload.github.com/'.$this->path.'/tar.gz/'.$commit,
            'codeberg.org' => 'https://codeberg.org/api/v1/repos/'.$this->path.'/archive/'.$commit.'.tar.gz',
        };
    }

    public function archiveRoot(string $commit): string
    {
        $name = basename($this->path);

        return match ($this->host) {
            'github.com' => $name.'-'.$commit,
            'codeberg.org' => strtolower($name),
        };
    }
}
