<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonInterface;

final readonly class LegalInfrastructureSnapshot
{
    /** @param array<string, array<string, mixed>> $categories */
    public function __construct(public bool $enabled, public int $revision, public array $categories, public ?CarbonInterface $updated_at) {}
}
