<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Enums\ApiErrorCode;
use RuntimeException;

/** A reason the assistant can act on. The MCP package would replace every other error with a general text. */
final class ToolRefusal extends RuntimeException
{
    public static function fromResponse(RestResponse $response, ToolRight $right): self
    {
        return new self(match (true) {
            $response->status === 401 => 'This API token is no longer valid. The user has to create a new one in the dashboard.',
            $response->status === 403 => 'Not allowed. '.(\in_array($response->message, ['Forbidden.', 'This action is unauthorized.'], true) ? "This needs {$right->value}." : $response->message),
            $response->status === 404 => self::sentences(str_starts_with($response->message, 'No query results for model') ? 'Not found.' : $response->message, 'Check the address or ID with the tool that lists it. Pages are in get_overview.'),
            $response->status === 429 => 'Too many requests. Try again in '.($response->retryAfter ?? 60).' seconds.',
            isset($response->errors['conflicting_domains']) => self::outdated($response->errors['conflicting_domains']),
            $response->status === 409, $response->status === 422 => self::sentences(
                $response->message === 'validation_failed' ? '' : $response->message,
                ...self::details($response->errors ?? []),
            ),
            default => 'madLink could not finish this because of an unexpected error. Read the data again to see whether anything was saved.',
        });
    }

    /** @param list<string> $areas */
    public static function outdated(array $areas): string
    {
        $names = implode(', ', $areas);

        return "Nothing was saved, because this part of the page changed since you read it: {$names}. Call get_page with areas [{$names}], check the changes, then repeat with the new versions.";
    }

    /**
     * @param  array<string, mixed>  $errors
     * @return list<string>
     */
    private static function details(array $errors): array
    {
        if (\is_string($errors['code'] ?? null)) {
            return [ApiErrorCode::from($errors['code'])->explanation($errors['params'])];
        }
        $details = [];
        foreach ($errors as $field => $error) {
            $details[] = match (true) {
                ! \is_array($error) => "{$field}: {$error}",
                ($error['code'] ?? null) === 'quota_exceeded' => "The account limit for {$error['quota']} is reached: {$error['usage']} of {$error['limit']} used, {$error['requested_increase']} more needed.",
                isset($error['code']) => "{$field}: ".ApiErrorCode::from($error['code'])->explanation($error['params'] ?? []),
                default => "{$field}: ".implode(' ', array_filter($error, \is_string(...))),
            };
        }

        return $details;
    }

    private static function sentences(string ...$parts): string
    {
        return implode("\n", array_unique(array_filter($parts)));
    }
}
