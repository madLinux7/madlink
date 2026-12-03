<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Http\Client\Response;

final readonly class RestrictedHttpResult
{
    public function __construct(
        public Response $response,
        public string $effectiveUrl,
    ) {}
}
