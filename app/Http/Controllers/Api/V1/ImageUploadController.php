<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\PageImageSlot;
use App\Enums\UploadMediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageImageRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\PageContentSaveService;
use App\Services\PageImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** One-time addresses that let an assistant send a file from the user's computer straight to its place on a page. */
final class ImageUploadController extends Controller
{
    use ApiResponse;

    private const int VALID_MINUTES = 15;

    public function __construct(
        private readonly PageImageService $images,
    ) {}

    public function create(PageImageRequest $request, Page $page, PageImageSlot $slot): JsonResponse
    {
        $token = $request->user()->apiToken();
        abort_if($token === null, 403, 'Only an API token can request an upload address.');

        $revisions = $request->revisions();
        if ($revisions[$slot->area()] !== $page->revisions()[$slot->area()]) {
            return $this->result(PageContentSaveService::conflictResult($page, [$slot->area()]));
        }

        $linkId = $request->validated('link_id');
        $expiresAt = now()->addMinutes(self::VALID_MINUTES);
        $url = rtrim(config('dashboard.origin') ?? config('app.url'), '/').URL::temporarySignedRoute(
            'api.image-uploads.store',
            $expiresAt,
            [
                'page' => $page->id,
                'slot' => $slot->value,
                'token' => $token->id,
                'key' => Str::random(40),
                'link' => $linkId,
                'image' => $this->images->fingerprint($page, $slot, $linkId),
                'revisions' => $revisions,
            ],
            absolute: false,
        );

        return $this->created([
            'url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
            'accepted_types' => UploadMediaType::uploadTypes($slot->value),
            // The inner quotes keep curl from reading a comma or semicolon in the path as an option.
            'command' => "curl -sS -F 'file=@\"/path/to/file\"' '{$url}'",
        ], 'Upload address created.');
    }

    /** Runs under the account lock, so two uploads to one address cannot both pass the checks. */
    public function store(Request $request, Page $page, PageImageSlot $slot): JsonResponse
    {
        Gate::authorize('placeImages', $page);
        $used = 'image-upload:'.$request->query('key');
        abort_if(Cache::has($used), 409, 'This upload address was already used. Request a new one.');
        $linkId = $request->query('link');
        abort_unless(
            $this->images->fingerprint($page, $slot, $linkId) === $request->query('image'),
            409,
            'The image in this place changed after the upload address was created. Read the page again and request a new address.',
        );

        $file = $request->validate(['file' => ['required', 'file']])['file'];
        $revisions = array_map(\intval(...), $request->query('revisions'));
        $result = $this->images->place($request, $page, $slot, $file, $revisions, $linkId, checkRevision: false);
        if ($result['status'] === 200) {
            Cache::put($used, true, now()->addMinutes(self::VALID_MINUTES));
        }

        return $this->result($result);
    }
}
