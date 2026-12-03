<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class QuotaExceededException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly string $quota,
        public readonly int $usage,
        public readonly int $limit,
        public readonly int $increase,
    ) {
        parent::__construct('The shared account quota has been exceeded.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'data' => null,
            'message' => $this->getMessage(),
            'errors' => ['quota' => [
                'code' => 'quota_exceeded',
                'quota' => $this->quota,
                'usage' => $this->usage,
                'limit' => $this->limit,
                'requested_increase' => $this->increase,
            ]],
        ], 422);
    }
}
