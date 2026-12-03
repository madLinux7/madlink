<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AboutAndLicenseService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class LicenseTextController extends Controller
{
    public function __invoke(string $id, AboutAndLicenseService $service): BinaryFileResponse
    {
        return response()->file($service->textPath($id), [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
