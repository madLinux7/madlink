<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Theming\Assets\ThemeAssetDelivery;
use Illuminate\Http\Response;

final class ThemeAssetController extends Controller
{
    public function __invoke(ThemeAssetDelivery $assets, string $theme, string $revision, string $path): Response
    {
        return $assets->response($theme, $revision, $path);
    }
}
