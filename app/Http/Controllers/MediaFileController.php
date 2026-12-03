<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Page;
use App\Services\MediaDeliveryService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MediaFileController extends Controller
{
    public function __construct(
        private readonly MediaDeliveryService $delivery,
    ) {}

    public function publicFile(Media $media): BinaryFileResponse
    {
        abort_unless($this->delivery->isPublic($media), 404);

        return $this->delivery->response($media);
    }

    public function privateFile(Request $request, Page $page, Media $media): BinaryFileResponse
    {
        abort_unless($this->delivery->canRead($request->user(), $page, $media), 404);

        return $this->delivery->response($media);
    }
}
