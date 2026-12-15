<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\SvgSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\Rule;

final class UnlessSvg
{
    /**
     * The type rules of an upload field, skipped for a file the sanitizer's detection recognizes as SVG. The
     * `mimes`, `mimetypes` and `image` rules guess with finfo, which calls an SVG with a leading comment plain
     * text. The upload services sanitize, convert or refuse the SVG by its slot.
     *
     * @param  list<string>  $rules
     */
    public static function rules(mixed $file, array $rules): ConditionalRules
    {
        return Rule::when(
            ! ($file instanceof UploadedFile && app(SvgSanitizer::class)->isSvg($file->getPathname())),
            $rules,
        );
    }
}
