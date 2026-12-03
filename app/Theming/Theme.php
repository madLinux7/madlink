<?php

declare(strict_types=1);

namespace App\Theming;

use App\Enums\LinkType;

/**
 * Immutable value object describing a discovered theme.
 *
 * A Theme instance is always returned for every directory the registry scans,
 * whether valid or faulty. The {@see $valid} flag and {@see $faults} list let
 * callers decide whether to expose the theme to the application or ignore it.
 */
final readonly class Theme
{
    /**
     * @param  array<string, mixed>|null  $defaultConfig  Raw default_config block from theme.toml
     * @param  list<string>  $faults  Validation error messages (empty when valid)
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $previewGradient,
        public bool $builtin,
        public LinkType $linkType,
        public bool $avatarCustomizable,
        public ?string $avatarBreakpointClass,
        public ?array $defaultConfig,
        public string $viewName,
        public string $cssViewName,
        public string $path,
        public bool $valid,
        public array $faults,
        /** When set, overrides auto-detection: "light" or "dark". null = auto-detect. */
        public ?string $staticAccent = null,
        public ?int $contractVersion = null,
        public ?int $themeVersion = null,
        public ?string $madlinkMinVersion = null,
        public bool $requiresAlpine = false,
        public ?string $author = null,
        public ?string $license = null,
        public ?string $repositoryUrl = null,
        /** @var array{styles:list<string>, scripts:list<string>} */
        public array $assets = ['styles' => [], 'scripts' => []],
        public string $revision = '',
        public bool $previewThumbnail = false,
        /** @var array{en?:string,de?:string} */
        public array $summary = [],
        /** @var list<string> */
        public array $tags = [],
        /** @var list<string> */
        public array $screenshots = [],
    ) {}

    public function prefix(): string
    {
        return $this->slug;
    }

    /**
     * Return a copy of this theme marked as faulty with an additional fault.
     * Used by the registry to apply policy-layer checks (e.g. reserved slug
     * collision) on top of the validator's filesystem/manifest checks.
     */
    public function withFault(string $fault): self
    {
        return new self(
            slug: $this->slug,
            name: $this->name,
            previewGradient: $this->previewGradient,
            builtin: $this->builtin,
            linkType: $this->linkType,
            avatarCustomizable: $this->avatarCustomizable,
            avatarBreakpointClass: $this->avatarBreakpointClass,
            defaultConfig: $this->defaultConfig,
            viewName: $this->viewName,
            cssViewName: $this->cssViewName,
            path: $this->path,
            valid: false,
            faults: array_merge($this->faults, [$fault]),
            staticAccent: $this->staticAccent,
            contractVersion: $this->contractVersion,
            themeVersion: $this->themeVersion,
            madlinkMinVersion: $this->madlinkMinVersion,
            requiresAlpine: $this->requiresAlpine,
            author: $this->author,
            license: $this->license,
            repositoryUrl: $this->repositoryUrl,
            assets: $this->assets,
            revision: $this->revision,
            previewThumbnail: $this->previewThumbnail,
            summary: $this->summary,
            tags: $this->tags,
            screenshots: $this->screenshots,
        );
    }
}
