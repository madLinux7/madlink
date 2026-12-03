<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AboutAndLicenseResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'application' => $this->resource['application'],
            'license' => $this->resource['license'],
            'source' => $this->resource['source'],
            'notices' => $this->resource['notices'],
            'third_party' => $this->resource['third_party'],
            'license_texts' => $this->resource['license_texts'],
        ];
    }
}
