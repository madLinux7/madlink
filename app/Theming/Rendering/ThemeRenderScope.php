<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

use LogicException;

final class ThemeRenderScope
{
    /** @var array<string, true>|null */
    private ?array $claims = null;

    private bool $alpine = false;

    public function run(callable $render): mixed
    {
        $previousClaims = $this->claims;
        $previousAlpine = $this->alpine;
        $this->claims = [];
        $this->alpine = false;

        try {
            return $render();
        } finally {
            $this->claims = $previousClaims;
            $this->alpine = $previousAlpine;
        }
    }

    public function claim(string $component): bool
    {
        if (! in_array($component, ['page-background', 'qr-code', 'legal-sheet'], true)) {
            throw new LogicException('Unknown theme component claim: '.$component);
        }

        if ($this->claims === null) {
            return true;
        }

        if ($this->claimed($component)) {
            throw new LogicException('Theme contract: duplicate placement of '.$component.'.');
        }

        $this->claims[$component] = true;

        return true;
    }

    public function claimed(string $component): bool
    {
        return isset($this->claims[$component]);
    }

    public function requireAlpine(): void
    {
        if ($this->claims !== null) {
            $this->alpine = true;
        }
    }

    public function requiresAlpine(): bool
    {
        return $this->alpine;
    }
}
