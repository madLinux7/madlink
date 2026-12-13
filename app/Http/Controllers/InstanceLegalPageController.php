<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LegalType;
use App\Services\FontService;
use App\Services\GradientValue;
use App\Services\InstanceLegalService;
use App\Services\LegalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InstanceLegalPageController extends Controller
{
    public function __construct(
        private readonly InstanceLegalService $instanceLegals,
        private readonly LegalService $legalService,
        private readonly FontService $fontService,
    ) {}

    public function __invoke(Request $request, string $legalPath): View|RedirectResponse
    {
        $type = LegalType::fromPublicPath($legalPath);
        abort_unless($type !== null && \in_array($type, InstanceLegalService::TYPES, true), 404);

        if ($legalPath !== $type->canonicalPath()) {
            return redirect()->to($this->instanceLegals->publicUrl($type), 301);
        }

        $legal = $this->instanceLegals->deliverable($type);
        abort_if($legal === null, 404);

        if ($legal->is_external) {
            return redirect()->away($legal->external_url);
        }

        $locale = $request->getPreferredLanguage(['en', 'de']) ?? 'en';

        return view('pages.legal.instance', [
            'legal' => $legal,
            'legalContent' => $this->legalService->resolvedContent($legal, $locale, instance: true),
            'canonicalUrl' => $this->instanceLegals->publicUrl($type),
            'gradient' => new GradientValue('instance', 'Instance', 'linear-gradient(to bottom, #c70036, #333333)'),
            'fontConfig' => $this->fontService->resolveDefault(),
            'locale' => $locale,
        ]);
    }
}
