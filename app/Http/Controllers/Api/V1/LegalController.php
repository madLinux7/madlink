<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\LegalType;
use App\Http\Controllers\Controller;
use App\Http\Requests\LegalDestroyRequest;
use App\Http\Requests\LegalImprintPreviewRequest;
use App\Http\Requests\LegalInfrastructureReviewRequest;
use App\Http\Requests\LegalPreviewRequest;
use App\Http\Requests\LegalSaveRequest;
use App\Http\Requests\LegalSyncRequest;
use App\Http\Resources\LegalResource;
use App\Http\Traits\ApiResponse;
use App\Models\Legal;
use App\Models\Page;
use App\Services\LegalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class LegalController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LegalService $legalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Legal::class);
        $query = Legal::query()->with('pages')->latest();

        if ($type = $request->string('type')->toString()) {
            $legalType = LegalType::tryFrom($type);
            if ($legalType !== null) {
                $query->ofType($legalType);
            }
        }

        return $this->success(LegalResource::collection($query->get()));
    }

    public function show(Request $request, Legal $legal): JsonResponse
    {
        Gate::authorize('view', $legal);

        return $this->success(new LegalResource($legal->load('pages')));
    }

    public function store(LegalSaveRequest $request): JsonResponse
    {
        $legal = $this->legalService->createLegal($request->validated());

        return $this->created(new LegalResource($legal));
    }

    public function update(LegalSaveRequest $request, Legal $legal): JsonResponse
    {
        $legal = $this->legalService->updateLegal($legal, $request->validated());

        return $this->success(new LegalResource($legal->load('pages')));
    }

    public function destroy(LegalDestroyRequest $request, Legal $legal): JsonResponse
    {
        if ($legal->instance_wide) {
            return $this->error('The legal configuration is assigned instance-wide. Remove that assignment before deleting it.', 422);
        }

        $pageIds = $legal->pages()->orderBy('pages.id')->pluck('pages.id')->all();

        if ($pageIds !== []) {
            $confirmedIds = $request->validated('affected_page_ids', []);
            sort($pageIds);
            sort($confirmedIds);

            if (! $request->user()->administersInstance() || ! $request->boolean('force') || $pageIds !== $confirmedIds) {
                return $this->error(
                    'The legal configuration is assigned. Confirm every affected page before force deletion.',
                    422,
                    ['affected_page_ids' => $pageIds],
                );
            }
        }

        $legal->delete();

        return $this->success(null, 'Legal configuration deleted.');
    }

    public function assignToPage(Request $request, Page $page, Legal $legal): JsonResponse
    {
        Gate::authorize('assignLegal', $page);

        $existingOfType = $page->legals()->where('type', $legal->type->value)->pluck('legals.id');
        $page->legals()->detach($existingOfType->all());
        $page->legals()->syncWithoutDetaching([$legal->id]);
        $page->increment('legal_revision');

        return $this->success(new LegalResource($legal), 'Legal configuration assigned to page.');
    }

    public function unassignFromPage(Request $request, Page $page, Legal $legal): JsonResponse
    {
        Gate::authorize('assignLegal', $page);
        $page->legals()->detach($legal->id);
        $page->increment('legal_revision');

        return $this->success(null, 'Legal configuration removed from page.');
    }

    public function syncLegals(LegalSyncRequest $request, Page $page): JsonResponse
    {
        $this->legalService->syncPageAssignments($page, $request->validated('legal_ids'));
        $page->increment('legal_revision');

        return $this->success(null, 'Legal assignments updated.');
    }

    public function pageAssignment(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('view', $page);
        Gate::authorize('viewAny', Legal::class);
        $legals = $page
            ->legals()
            ->get()
            ->keyBy(fn (Legal $legal) => $legal->type->value);

        return $this->success(LegalResource::collection($legals));
    }

    public function pageOptions(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('assignLegal', $page);

        return $this->success(LegalResource::collection(Legal::query()->latest()->get()));
    }

    public function confirmInfrastructureReview(LegalInfrastructureReviewRequest $request, Legal $legal): JsonResponse
    {
        return $this->success(new LegalResource($this->legalService->confirmInfrastructureReview($legal, $request->integer('revision'))));
    }

    public function previewImprint(LegalImprintPreviewRequest $request): JsonResponse
    {
        $html = view('components.legal.imprint', [
            'legal' => new Legal($request->safe()->except('lang')),
            'locale' => $request->validated('lang', 'de'),
        ])->render();

        return $this->success(['html' => $html]);
    }

    public function preview(LegalPreviewRequest $request): JsonResponse
    {
        $html = $this->legalService->renderPrivacyPreview(
            $request->validated('privacy_config'),
            $request->validated('lang', 'de'),
            null,
            $request->filled('page_slug') ? Page::query()->where('slug', $request->validated('page_slug'))->firstOrFail() : null,
        );

        return $this->success(['html' => $html]);
    }
}
