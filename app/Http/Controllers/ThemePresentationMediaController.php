<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Theming\Presentation\ThemeMediaCache;
use Illuminate\Http\Response;

final class ThemePresentationMediaController extends Controller
{
    public function __invoke(ThemeMediaCache $media, string $filename): Response
    {
        return $media->response($filename);
    }
}
