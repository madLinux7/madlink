<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Models\Page;
use App\Services\ColorService;
use App\Services\FontService;
use App\Services\GradientValue;
use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Assets\ThemeCssPolicy;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\DesignConfigDefaults;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeArchive;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\PageDisplay;
use App\Theming\Rendering\ThemeRenderer;
use App\Theming\Review\IsolatedBrowserReview;
use App\Theming\Review\ThemeContractCheck;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class ThemesCheckPackageCommand extends Command
{
    protected $signature = 'themes:check-package {archive} {slug} {--theme-version=} {--repository=} {--sha256=} {--commit=} {--output=/tmp/theme-review}';

    protected $description = 'Review a pinned package inside the isolated theme-checker image';

    public function handle(
        ThemeArchive $archives,
        ThemeValidator $validator,
        ThemeContractCheck $checks,
        ThemeRenderer $renderer,
        IsolatedBrowserReview $browser,
    ): int {
        $stage = null;
        try {
            if (! config('theming.checker')) {
                throw new RuntimeException(
                    'Run this command with docker/theme-checker/run.sh in the isolated checker image.',
                );
            }
            $slug = (string) $this->argument('slug');
            if (preg_match(ThemeValidator::SLUG_PATTERN, $slug) !== 1 || \strlen($slug) > 64) {
                throw new RuntimeException('Invalid review slug.');
            }
            $archive = (string) $this->argument('archive');
            if (! is_file($archive) || is_link($archive) || filesize($archive) > (30 * 1024 * 1024)) {
                throw new RuntimeException('Missing or oversized review archive.');
            }
            $bytes = file_get_contents($archive);
            if (
                ! \is_string($this->option('sha256'))
                || ! hash_equals($this->option('sha256'), hash('sha256', $bytes))
            ) {
                throw new RuntimeException('Candidate archive checksum mismatch.');
            }
            $stage = '/tmp/review-'.bin2hex(random_bytes(12));
            File::makeDirectory($stage, 0o700);
            $commit = $this->option('commit');
            $root = $slug;
            if ($commit !== null) {
                if (! \is_string($commit) || preg_match('/\A[a-f0-9]{40}\z/', $commit) !== 1) {
                    throw new RuntimeException('Full source commit required.');
                }
                $root = CommitClient::archiveRoot(
                    (string) $this->option('repository'),
                    $commit,
                );
            }
            $archives->extract($bytes, $root, $stage.'/'.$slug);
            $theme = $validator->validate($stage.'/'.$slug);
            if (
                $this->option('theme-version') !== (string) $theme->themeVersion
                || $theme->repositoryUrl !== $this->option('repository')
            ) {
                throw new RuntimeException('Candidate version/repository mismatch.');
            }
            $report = $checks->inspect($theme);
            file_put_contents($stage.'/static.json', json_encode($report, JSON_THROW_ON_ERROR));
            $javascript = new Process([
                'node',
                base_path('docker/theme-checker/javascript.cjs'),
                $stage.'/static.json',
            ]);
            $javascript->setTimeout(15)->mustRun();
            $registry = new ThemeRegistry($stage);
            $registry->scan();
            app()->instance(ThemeRegistry::class, $registry);
            URL::forceRootUrl('https://theme-review.invalid');
            $output = (string) $this->option('output');
            File::ensureDirectoryExists($output);
            $resources = [];
            $assetUrls = [];
            foreach (ThemePackageSnapshot::capture($theme->path)->files as $path => $contents) {
                if (! ThemeAssetPolicy::isAssetPath($path)) {
                    continue;
                }

                $url = '/theme-assets/review/'.$path;
                $assetUrls[$path] = $url;
                $resources[$url] = [
                    'body' => $contents,
                    'type' => ThemeAssetPolicy::contentType($path),
                ];
            }
            foreach (File::allFiles(public_path('build')) as $file) {
                $resources['/build/'.$file->getRelativePathname()] = [
                    'body' => $file->getContents(),
                    'type' => str_ends_with($file->getFilename(), '.js') ? 'text/javascript' : 'text/css',
                ];
            }
            foreach (File::allFiles(public_path('fonts')) as $file) {
                if ($file->getExtension() !== 'woff2') {
                    continue;
                }

                $resources['/fonts/'.$file->getRelativePathname()] = [
                    'body' => $file->getContents(),
                    'type' => 'font/woff2',
                ];
            }
            $resources['/favicon.svg'] = [
                'body' => file_get_contents(public_path('favicon.svg')),
                'type' => 'image/svg+xml',
            ];
            $resources['/favicon.ico'] = $resources['/favicon.svg'];
            // Review the theme as a page that applied its standard values.
            $model = new Page(['theme' => $slug, 'theme_config' => DesignConfigDefaults::standard($theme)]);
            $design = app(DisplayDataFactory::class)->design($model, $theme);
            $design['background'] = 'gradient';
            $design['qr_code'] = 'none';
            $fonts = app(DisplayDataFactory::class)->fonts(app(
                FontService::class,
            )->resolveForPage($model));
            $accent = app(ColorService::class)->resolveAccentColor(
                new Page(['theme' => $slug, 'theme_config' => $design]),
                false,
            );
            $buttons = app(DisplayDataFactory::class)->buttons(
                $design,
                $accent,
                ColorService::resolveAccentColorFromGradient($design),
            );
            foreach (['en', 'de'] as $locale) {
                foreach ([false, true] as $preview) {
                    $page = new PageDisplay(
                        '01K00000000000000000000001',
                        'theme-review',
                        'Theme review <safe>',
                        "Biography\nSecond line",
                        $slug,
                        $design,
                        [],
                        [],
                        true,
                        'https://example.invalid/theme-review',
                        false,
                    );
                    $context = [
                        'page' => $page,
                        'links' => [new LinkDisplay(
                            '01K00000000000000000000002',
                            'link',
                            'Example link',
                            'https://example.invalid',
                        )],
                        'profileImageUrl' => null,
                        'backgroundUrl' => null,
                        'backgroundMimeType' => null,
                        'qrCodeUrl' => null,
                        'gradient' => new GradientValue('custom', 'Review', 'linear-gradient(45deg, #112233, #334455)'),
                        'accentColor' => $accent,
                        'fontConfig' => $fonts,
                        'linkButtonConfig' => $buttons,
                        'avatarBorderRadius' => $design['avatar']['border-radius'] ?? '50%',
                        'avatarBreakpointClass' => $theme->avatarBreakpointClass,
                        'avatarBreakpoints' => $design['avatar']['breakpoints'] ?? [],
                        'legals' => [],
                        'locale' => $locale,
                        'isPreview' => $preview,
                        'previewTemplateLink' => $preview ? new LinkDisplay(null, '__preview_link__', '', '#') : null,
                        'themeAssets' => $assetUrls,
                    ];
                    $result = $renderer->render($theme, $context);
                    $checks->checkRenderedMarkup($result['themeHtml']);
                    if (
                        str_contains($result['themeCss'], '<')
                        || ! new ThemeCssPolicy()->isSafe($result['themeCss'], 'css.blade.php', ThemePackageSnapshot::capture($theme->path)->files)
                    ) {
                        throw new RuntimeException('Rendered theme CSS has unsupported resources.');
                    }
                    $html = view('pages.show', [
                        ...$context,
                        ...$result,
                        'previewSchedules' => ['now' => now()->getTimestampMs(), 'links' => []],
                        'theme' => $theme,
                        'seoTitle' => $page->title,
                        'seoDescription' => null,
                        'safePageCss' => '',
                        'ogImageUrl' => null,
                        'hasLegalSheet' => false,
                        'strictEuCompliance' => $context['page']->marketing_preferences,
                        'forwardUtms' => false,
                    ])->render();
                    $html = str_replace(
                        '<meta charset="utf-8">',
                        '<meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'self\'; style-src \'self\' \'unsafe-inline\'; script-src \'self\' \'unsafe-eval\'; connect-src \'none\'; form-action \'none\'; base-uri \'none\'">',
                        $html,
                    );
                    $name = $output.'/'.$locale.($preview ? '-preview' : '-public');
                    file_put_contents($name.'.html', $html);
                    $browser->capture($html, $resources, $name);
                }
            }
            $report['git_files'] = CommitClient::hashes(ThemePackageSnapshot::capture($theme->path)->files);
            $report['archive_sha256'] = hash('sha256', $bytes);
            $report['slug'] = $slug;
            $report['theme_version'] = $theme->themeVersion;
            $report['repository_url'] = $theme->repositoryUrl;
            unset($report['javascript']);
            file_put_contents($output.'/report.json', json_encode(
                $report,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ));
            $this->info(
                'Package structure, PHP/Blade/JavaScript AST and isolated renderer checks passed. Browser review is still required.',
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($stage !== null) {
                File::deleteDirectory($stage);
            }
        }
    }
}
