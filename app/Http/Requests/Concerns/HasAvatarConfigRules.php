<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

trait HasAvatarConfigRules
{
    /**
     * @return array<string, list<string>>
     */
    private function avatarConfigRules(string $prefix): array
    {
        return [
            $prefix => ['sometimes', 'array:custom,border-radius,breakpoints'],
            $prefix.'.custom' => ['sometimes', 'boolean'],
            $prefix.'.border-radius' => ['sometimes', 'string', 'regex:/^(?:[0-9]|[1-4][0-9]|50)%$/'],
            $prefix.'.breakpoints' => ['sometimes', 'array', 'max:10'],
            $prefix.'.breakpoints.*' => ['required', 'array:x,max-width,max-height'],
            $prefix.'.breakpoints.*.x' => ['required', 'integer', 'between:1,7680', 'distinct:strict'],
            $prefix.'.breakpoints.*.max-width' => ['required', 'integer', 'between:1,4096'],
            $prefix.'.breakpoints.*.max-height' => ['required', 'integer', 'between:1,4096'],
        ];
    }
}
