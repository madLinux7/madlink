<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

/** Effective render values, never a persisted page configuration or reset template. */
final readonly class ResolvedDesignConfig
{
    /** @param array<string, mixed> $values */
    public function __construct(
        public array $values,
    ) {}
}
