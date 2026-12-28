<?php

declare(strict_types=1);

namespace App\Mcp;

final readonly class RestResponse
{
    /**
     * @param  array<string, mixed>|null  $errors
     */
    public function __construct(
        public int $status,
        public mixed $data,
        public string $message,
        public ?array $errors,
        public ?int $retryAfter,
    ) {}

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
