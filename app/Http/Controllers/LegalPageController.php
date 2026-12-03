<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LegalType;
use App\Services\LegalPageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LegalPageController extends Controller
{
    public function __construct(
        private readonly LegalPageService $legalPageService,
    ) {}

    public function show(Request $request, string $slug, string $legalPath): View|RedirectResponse
    {
        $type = LegalType::fromPublicPath($legalPath);
        abort_if($type === null, 404);

        $page = $this->legalPageService->findPublishedPage($slug);
        abort_if($page === null, 404);

        if ($legalPath !== $type->canonicalPath()) {
            return redirect()->to($page->publicUrl().'/'.$type->canonicalPath(), 301);
        }

        $legal = $this->legalPageService->findActiveLegal($page, $type);
        if ($legal === null) {
            return view('pages.legal.missing', ['locale' => $request->getPreferredLanguage(['en', 'de']) ?? 'en', 'type' => $type]);
        }

        if ($legal->is_external && $legal->external_url) {
            return redirect()->away($legal->external_url);
        }

        return view('pages.legal.show', $this->legalPageService->viewData($request, $page, $legal));
    }
}
