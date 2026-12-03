<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Theming\Theme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ThemeDiagnosticResource extends JsonResource
{
    /** @return array{slug:string, name:string, valid:bool, revision:string, faults:list<string>} */
    #[\Override]
    public function toArray(Request $request): array
    {
        /** @var Theme $theme */
        $theme = $this->resource;

        return [
            'slug' => $theme->slug,
            'name' => $theme->name,
            'valid' => $theme->valid,
            'revision' => $theme->revision,
            'faults' => array_map(
                static fn (string $fault): string => str_replace([$theme->path, base_path()], '[theme]', $fault),
                $theme->faults,
            ),
        ];
    }
}
