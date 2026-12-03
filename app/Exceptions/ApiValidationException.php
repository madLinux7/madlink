<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ApiValidationException extends ValidationException
{
    /** @param array<string, array{code: string, params: array<string, int>}> $details */
    public function __construct(private readonly array $details)
    {
        parent::__construct(Validator::make([], []));
        $this->message = 'validation_failed';
    }

    /** @param array<string, int> $parameters */
    public static function forField(string $field, ApiErrorCode $code, array $parameters = []): self
    {
        return new self([$field => ['code' => $code->value, 'params' => $parameters]]);
    }

    /** @return array<string, array{code: string, params: array<string, int>}> */
    public function errors(): array
    {
        return $this->details;
    }
}
