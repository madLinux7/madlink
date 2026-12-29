<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

readonly class LegalService
{
    public function __construct(
        private GithubFlavoredMarkdownConverter $markdownConverter,
    ) {}

    /** Create a legal document. Renders markdown → sanitized HTML when applicable. */
    public function createLegal(array $data): Legal
    {
        return DB::transaction(function () use ($data): Legal {
            $this->lockInfrastructure();
            $legal = new Legal($data);
            $this->renderContent($legal, $data);
            $legal->save();

            return $legal;
        });
    }

    /** Update a legal document. Re-renders markdown if it changed. */
    public function updateLegal(Legal $legal, array $data): Legal
    {
        return DB::transaction(function () use ($legal, $data): Legal {
            $this->lockInfrastructure();
            $legal->refresh();
            $legal->fill($data);
            $this->renderContent($legal, $data);
            $legal->save();

            return $legal->fresh();
        });
    }

    /**
     * @param  list<string>  $legalIds
     */
    public function syncPageAssignments(Page $page, array $legalIds): void
    {
        $page->legals()->sync($legalIds);
    }

    /**
     * Prepare public-page legal data without exposing complete Legal models to
     * the browser. Imprint remains available only to its server-rendered view.
     *
     * @return array{footerLegals: Collection<int, array{type: LegalType, is_external: bool, external_url: ?string}>, sheetLegals: array<string, array{type: string, content_html: ?string}>, imprint: ?Legal, hasLegalSheet: bool}
     */
    public function publicPageData(Page $page, string $locale = 'en'): array
    {
        $table = new Legal()->getTable();
        $columns = [
            'id',
            'type',
            'external_url',
            'content_html',
            'content_html_en',
            'privacy_config',
            'generated_revision',
            'generated_signature',
            'updated_at',
            'company',
            'contact_persons',
            'address',
            'email',
            'phone',
            'vat_id',
            ...Legal::IMPRINT_DETAIL_FIELDS,
            'additional_info',
            'dispute_resolution_participating',
            'dispute_resolution_name',
            'dispute_resolution_address',
            'dispute_resolution_url',
        ];

        $legals = ($page->relationLoaded('legals')
            ? $page->legals
            : $page->legals()->get(array_map(fn (string $column): string => $table.'.'.$column, $columns)))
            ->keyBy(fn (Legal $legal): string => $legal->type->value);

        $internalLegals = $legals->reject(fn (Legal $legal): bool => $legal->is_external);
        $snapshot = $internalLegals->contains(fn (Legal $legal): bool => $legal->type === LegalType::PrivacyPolicy && $legal->privacy_config !== null)
            ? $this->requestInfrastructureSnapshot(request())
            : null;
        $imprint = $internalLegals->get(LegalType::Imprint->value);
        $sheetLegals = $internalLegals
            ->reject(fn (Legal $legal): bool => $legal->type === LegalType::Imprint)
            ->mapWithKeys(fn (Legal $legal): array => [
                $legal->type->value => [
                    'type' => $legal->type->value,
                    'content_html' => $this->resolvedContent($legal, $locale, $page, $snapshot),
                ],
            ])
            ->all();

        $footerLegals = $legals
            ->sortBy(fn (Legal $legal): int => match ($legal->type) {
                LegalType::Imprint => 0,
                LegalType::PrivacyPolicy => 1,
                LegalType::TermsOfService => 2,
                LegalType::CancellationPolicy => 3,
            })
            ->map(fn (Legal $legal): array => [
                'type' => $legal->type,
                'is_external' => $legal->is_external,
                'external_url' => $legal->external_url,
            ])
            ->values();

        return [
            'footerLegals' => $footerLegals,
            'sheetLegals' => $sheetLegals,
            'imprint' => $imprint,
            'hasLegalSheet' => $imprint !== null || $sheetLegals !== [],
        ];
    }

    /**
     * Parse markdown → HTML using a safe GFM converter. The converter runs with
     * `html_input` = escape, so raw HTML in user input is escaped (no XSS).
     * Image nodes are replaced by their alt text, so the output never contains an image.
     */
    public function parseMarkdown(string $markdown): string
    {
        return (string) $this->markdownConverter->convert($markdown);
    }

    /**
     * Render the privacy-policy Blade template using the provided config + lang.
     * Returns HTML suitable for preview display or for content_html caching.
     * The instance variant describes the account and dashboard instead of the page statistics; it is never stored.
     */
    public function renderPrivacyPreview(array $privacyConfig, string $lang, ?Legal $legal = null, ?Page $page = null, ?LegalInfrastructureSnapshot $snapshot = null, bool $instance = false): string
    {
        $template = $lang === 'de' ? 'legal.privacy-template-de' : 'legal.privacy-template-en';

        if (! $legal) {
            $legal = new Legal([
                'type' => LegalType::PrivacyPolicy,
                'company' => $privacyConfig['company'] ?? null,
                'address' => $privacyConfig['address'] ?? null,
                'email' => $privacyConfig['email'] ?? null,
                'privacy_config' => $privacyConfig,
            ]);
        }

        $snapshot ??= $this->requestInfrastructureSnapshot(request());

        return View::make($template, [
            'legal' => $legal,
            'config' => $privacyConfig,
            'retentionDays' => config('madlink.analytics_retention_days'),
            'infrastructure' => $snapshot->enabled ? $snapshot->categories : null,
            'centralManagementEnabled' => $snapshot->enabled,
            'infrastructureRevision' => $snapshot->revision,
            'page' => $page,
            'instance' => $instance,
            'forwardUtms' => $page?->forward_utms ?? false,
            'strictEuCompliance' => DB::table('global_settings')->where('key', 'strict_eu_compliance_mode')->value('value') === 'true',
        ])->render();
    }

    /**
     * Render stored content into content_html where the type supports it:
     *  - Markdown types (TOS, Cancellation) → markdown converter.
     *  - Privacy policy with internal config → Blade template (cached).
     *  - Imprint → no rendering (structured fields rendered client-side).
     * External URL mode clears any stale rendered HTML.
     */
    private function renderContent(Legal $legal, array $data): void
    {
        if ($legal->is_external) {
            $legal->content_html = null;
            $legal->content_html_en = null;
            $legal->generated_revision = null;
            $legal->generated_signature = null;
            $legal->content_markdown = null;
            $legal->privacy_config = null;

            return;
        }

        $type = $legal->type ?? LegalType::Imprint;

        if ($type->supportsMarkdown() && filled($legal->content_markdown)) {
            $legal->content_html = $this->parseMarkdown($legal->content_markdown);
        }

        if ($type->supportsTemplate() && $legal->privacy_config !== null) {
            // The policy shows the controller from the columns, but a request may name it only in the config.
            $legal->fill(array_diff_key(Arr::only($data['privacy_config'] ?? [], ['company', 'address', 'email']), $data));
            $this->generate($legal, $this->infrastructureSnapshot());
        }
    }

    public function infrastructureSnapshot(): LegalInfrastructureSnapshot
    {
        return app(LegalInfrastructureState::class)->snapshot();
    }

    public function requestInfrastructureSnapshot(Request $request): LegalInfrastructureSnapshot
    {
        return app(LegalInfrastructureState::class)->forRequest($request);
    }

    private function lockInfrastructure(): void
    {
        app(LegalInfrastructureState::class)->lock();
    }

    /** Publish both language caches inside the caller's infrastructure transaction. */
    public function refreshInfrastructure(LegalInfrastructureSnapshot $snapshot): void
    {
        foreach (Legal::query()->where('type', LegalType::PrivacyPolicy->value)->get() as $legal) {
            if ($legal->is_external || $legal->privacy_config === null) {
                continue;
            }
            $this->generate($legal, $snapshot);
            $legal->save();
        }
    }

    public function resolvedContent(Legal $legal, string $locale = 'en', ?Page $page = null, ?LegalInfrastructureSnapshot $snapshot = null, bool $instance = false): ?string
    {
        if ($legal->is_external || $legal->type !== LegalType::PrivacyPolicy || $legal->privacy_config === null) {
            return $legal->content_html;
        }
        $snapshot ??= $this->requestInfrastructureSnapshot(request());
        $signature = $this->renderSignature($snapshot);
        if ($legal->generated_revision !== $snapshot->revision || $legal->generated_signature !== $signature) {
            $previousRevision = $legal->generated_revision;
            $previousSignature = $legal->generated_signature;
            $this->generate($legal, $snapshot);
            if ($legal->exists) {
                DB::transaction(function () use ($legal, $snapshot, $previousRevision, $previousSignature): void {
                    $this->lockInfrastructure();
                    if ((int) DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->value('value') !== $snapshot->revision) {
                        return;
                    }
                    Legal::query()->whereKey($legal->id)
                        ->where('generated_revision', $previousRevision)
                        ->where('generated_signature', $previousSignature)
                        ->where('content_html', $legal->getRawOriginal('content_html'))
                        ->where('updated_at', $legal->getRawOriginal('updated_at'))
                        ->whereExists(fn ($query) => $query->selectRaw('1')->from('global_settings')
                            ->where('key', 'legal_infrastructure_revision')->where('value', (string) $snapshot->revision))
                        ->update($legal->only(['content_html', 'content_html_en', 'generated_revision', 'generated_signature']));
                }, 5);
            }
        }
        if ($page !== null || $instance) {
            return $this->renderPrivacyPreview($legal->privacy_config, $locale, $legal, $page, $snapshot, $instance);
        }

        return $locale === 'de' ? $legal->content_html : $legal->content_html_en;
    }

    private function generate(Legal $legal, LegalInfrastructureSnapshot $snapshot): void
    {
        $legal->content_html = $this->renderPrivacyPreview($legal->privacy_config, 'de', $legal, null, $snapshot);
        $legal->content_html_en = $this->renderPrivacyPreview($legal->privacy_config, 'en', $legal, null, $snapshot);
        $legal->generated_revision = $snapshot->revision;
        $legal->generated_signature = $this->renderSignature($snapshot);
    }

    /** @return array{required: bool, revision: int, reviewed_revision: ?int, changed_at: ?string} */
    public function infrastructureReview(Legal $legal, ?LegalInfrastructureSnapshot $snapshot = null): array
    {
        $snapshot ??= $this->requestInfrastructureSnapshot(request());

        return [
            'required' => $snapshot->enabled && ($legal->is_external || filled($legal->content_markdown))
                && $snapshot->revision > ($legal->reviewed_infrastructure_revision ?? 0),
            'revision' => $snapshot->revision,
            'reviewed_revision' => $legal->reviewed_infrastructure_revision,
            'changed_at' => $snapshot->updated_at?->toIso8601String(),
        ];
    }

    public function confirmInfrastructureReview(Legal $legal, int $revision): Legal
    {
        return DB::transaction(function () use ($legal, $revision): Legal {
            $this->lockInfrastructure();
            $snapshot = $this->infrastructureSnapshot();
            if (! $snapshot->enabled) {
                throw new AccessDeniedHttpException('Central legal text management is disabled.');
            }
            if ($snapshot->revision !== $revision) {
                throw new ConflictHttpException('The infrastructure revision changed. Review the current version.');
            }
            $legal->reviewed_infrastructure_revision = $revision;
            $legal->save();

            return $legal->fresh();
        }, 5);
    }

    private function renderSignature(LegalInfrastructureSnapshot $snapshot): string
    {
        return hash('sha256', json_encode([
            'central_management_enabled' => $snapshot->enabled,
            'strict_eu_compliance_mode' => DB::table('global_settings')->where('key', 'strict_eu_compliance_mode')->value('value') === 'true',
            'templates' => [
                hash_file('sha256', resource_path('views/legal/privacy-template-de.blade.php')),
                hash_file('sha256', resource_path('views/legal/privacy-template-en.blade.php')),
            ],
            'retention' => config('madlink.analytics_retention_days'),
            'session' => config('session.lifetime'),
        ], JSON_THROW_ON_ERROR));
    }
}
