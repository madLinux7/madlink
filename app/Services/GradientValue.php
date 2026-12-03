<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Value object representing a resolved gradient descriptor.
 *
 * Preset gradients are backed by GradientPreset; custom gradients carry
 * the raw CSS string supplied by the user.
 */
readonly class GradientValue
{
    public function __construct(
        public string $value,
        public string $name,
        public string $css,
    ) {}

    public function css(): string
    {
        return $this->css;
    }
}
