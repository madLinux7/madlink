<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Resources\ThemeResource;
use App\Theming\Assets\ThemePackage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThemeAssetDeliveryTest extends TestCase
{
    private string $root;

    private ThemeRegistry $registry;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['madlink.version' => '0.1.0']);
        $this->root = storage_path('framework/testing/theme-assets-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($this->root.'/fixture/assets/css/nested');
        file_put_contents($this->root.'/fixture/theme.toml', TomlManifest::encode([
            'slug' => 'fixture',
            'name' => 'Fixture',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
            'assets' => ['styles' => ['assets/css/site.css'], 'scripts' => ['assets/interaction.js']],
        ]));
        file_put_contents($this->root.'/fixture/theme.blade.php', '<main>Private template source</main>');
        file_put_contents($this->root.'/fixture/css.blade.php', '.theme { color: red; }');
        file_put_contents($this->root.'/fixture/LICENSE', 'Private package metadata');
        file_put_contents(
            $this->root.'/fixture/assets/css/site.css',
            '@import "nested/colors.css"; .theme { background: url(../mark.svg); }',
        );
        file_put_contents($this->root.'/fixture/assets/css/nested/colors.css', '.theme { color: red; }');
        file_put_contents(
            $this->root.'/fixture/assets/mark.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"><path d="M0 0h24v24z"/></svg>',
        );
        file_put_contents($this->root.'/fixture/assets/interaction.js', 'export function init() { return () => {}; }');
        $this->registry = new ThemeRegistry($this->root, watch: false);
        $this->registry->scan();
        $this->instance(ThemeRegistry::class, $this->registry);
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_public_assets_use_explicit_types_immutable_revisions_and_no_cookies(): void
    {
        $theme = $this->registry->get('fixture');
        $this->assertNotNull($theme, json_encode($this->registry->withFaulty()['fixture']?->faults));
        $map = new ThemePackage()->assetMap($theme);
        $this->assertCount(4, $map);
        $response = $this->get($map['assets/css/site.css']);
        $response
            ->assertOk()
            ->assertContent('@import "nested/colors.css"; .theme { background: url(../mark.svg); }')
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=31536000', $response->headers->get('Cache-Control'));
        $this->assertSame(
            '/theme-assets/fixture/'.$theme->revision.'/assets/css/site.css',
            $map['assets/css/site.css'],
        );
        $this->get($map['assets/css/nested/colors.css'])->assertOk()->assertContent('.theme { color: red; }');
        $this->get($map['assets/mark.svg'])->assertOk()->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        $this->get($map['assets/interaction.js'])->assertOk()->assertHeader(
            'Content-Type',
            'text/javascript; charset=UTF-8',
        );
    }

    public function test_old_revisions_never_serve_changed_bytes_even_with_a_stale_registry_and_a_cache_validator(): void
    {
        $url = $this->assetUrl('assets/css/nested/colors.css');
        $etag = $this->get($url)->assertOk()->headers->get('ETag');
        $path = $this->root.'/fixture/assets/css/nested/colors.css';
        $mtime = filemtime($path);
        file_put_contents($path, '.theme { color: tan; }');
        touch($path, $mtime);

        $this->get($url, ['If-None-Match' => $etag])->assertNotFound();
        $this->registry->scan();
        $newUrl = $this->assetUrl('assets/css/nested/colors.css');
        $this->assertNotSame($url, $newUrl);
        $this->get($newUrl)->assertOk()->assertContent('.theme { color: tan; }');
        $this->get($url)->assertNotFound();
    }

    public function test_template_and_manifest_changes_also_revoke_previous_asset_revisions(): void
    {
        $oldUrl = $this->assetUrl('assets/mark.svg');
        file_put_contents($this->root.'/fixture/theme.blade.php', '<main>Updated template</main>');
        $this->get($oldUrl)->assertNotFound();
        $this->registry->scan();
        $newUrl = $this->assetUrl('assets/mark.svg');
        $this->assertNotSame($oldUrl, $newUrl);
        $this->get($newUrl)->assertOk();
        file_put_contents($this->root.'/fixture/theme.toml', '{"broken":');
        $this->get($newUrl)->assertNotFound();
        $this->registry->scan();
        $this->get($newUrl)->assertNotFound();
    }

    #[DataProvider('privatePaths')]
    public function test_only_canonical_asset_paths_are_delivered(string $path): void
    {
        $revision = $this->registry->get('fixture')?->revision;
        $this->get('/theme-assets/fixture/'.$revision.'/'.$path)->assertNotFound();
    }

    /** @return array<string, array{string}> */
    public static function privatePaths(): array
    {
        return [
            'manifest' => ['theme.toml'],
            'template' => ['theme.blade.php'],
            'license' => ['LICENSE'],
            'parent' => ['assets/../theme.toml'],
            'percent parent' => ['assets/%2e%2e/theme.toml'],
            'double encoded parent' => ['assets/%252e%252e/theme.toml'],
            'encoded slash' => ['assets/%2e%2e%2ftheme.toml'],
            'backslash' => ['assets/%5c..%5ctheme.toml'],
            'missing asset' => ['assets/missing.css'],
            'another package' => ['assets/../../other/assets/site.css'],
            'uploaded media' => ['assets/../../../storage/private.png'],
        ];
    }

    public function test_query_parameters_do_not_change_the_authorized_file(): void
    {
        $this
            ->get($this->assetUrl('assets/css/nested/colors.css').'?path=theme.toml&revision=other')
            ->assertOk()
            ->assertContent('.theme { color: red; }');
        $this->get('/theme-assets/missing/'.str_repeat('a', 64).'/assets/site.css?theme=fixture')->assertNotFound();
    }

    public function test_invalid_and_missing_packages_cannot_publish_assets(): void
    {
        $url = $this->assetUrl('assets/mark.svg');
        unlink($this->root.'/fixture/theme.blade.php');
        $this->registry->scan();
        $this->get($url)->assertNotFound();
        $this->get('/theme-assets/unknown/'.str_repeat('a', 64).'/assets/mark.svg')->assertNotFound();
        $this->get('/theme-assets/fixture/'.str_repeat('0', 64).'/assets/mark.svg')->assertNotFound();
    }

    public function test_symlinks_and_hardlinks_cannot_publish_non_package_bytes(): void
    {
        file_put_contents($this->root.'/private.css', '.secret { color: red; }');
        $asset = $this->root.'/fixture/assets/private.css';
        symlink($this->root.'/private.css', $asset);
        $revision = new ThemePackage()->revision($this->root.'/fixture');
        $this->registry->scan();
        $this->get('/theme-assets/fixture/'.$revision.'/assets/private.css')->assertNotFound();
        unlink($asset);
        link($this->root.'/private.css', $asset);
        $revision = new ThemePackage()->revision($this->root.'/fixture');
        $this->registry->scan();
        $this->get('/theme-assets/fixture/'.$revision.'/assets/private.css')->assertNotFound();
        unlink($asset);
    }

    public function test_mislabeled_images_and_unsafe_svg_never_reach_the_response(): void
    {
        file_put_contents($this->root.'/fixture/assets/invalid.png', '<html><script>alert(1)</script></html>');
        $this->registry->scan();
        $revision = new ThemePackage()->revision($this->root.'/fixture');
        $this->get('/theme-assets/fixture/'.$revision.'/assets/invalid.png')->assertNotFound();
        unlink($this->root.'/fixture/assets/invalid.png');
        file_put_contents(
            $this->root.'/fixture/assets/mark.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        );
        $this->registry->scan();
        $revision = new ThemePackage()->revision($this->root.'/fixture');
        $this->get('/theme-assets/fixture/'.$revision.'/assets/mark.svg')->assertNotFound();
    }

    public function test_safe_unlisted_raster_images_are_public_static_assets(): void
    {
        $image = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
            true,
        );
        file_put_contents($this->root.'/fixture/assets/dot.png', $image);
        $this->registry->scan();
        $this
            ->get($this->assetUrl('assets/dot.png'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent($image);
    }

    #[DataProvider('thumbnailFormats')]
    public function test_preview_thumbnails_are_delivered_with_validated_types_and_revisions(
        string $extension,
        string $mime,
    ): void {
        $path = 'thumbnail.'.$extension;
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        match ($extension) {
            'jpg' => imagejpeg($image),
            'png' => imagepng($image),
            'webp' => imagewebp($image),
            'gif' => imagegif($image),
        };
        $bytes = ob_get_clean();
        file_put_contents($this->root.'/fixture/'.$path, $bytes);
        $manifest = TomlManifest::decode(file_get_contents($this->root.'/fixture/theme.toml'));
        unset($manifest->preview_gradient);
        $manifest->preview_thumbnail = true;
        file_put_contents($this->root.'/fixture/theme.toml', TomlManifest::encode($manifest));
        $this->registry->scan();
        $theme = $this->registry->get('fixture');
        $this->assertNotNull($theme, json_encode($this->registry->withFaulty()['fixture']?->faults));
        $resource = new ThemeResource($theme)->resolve();
        $url = $resource['preview_image_url'];
        $this->assertSame($this->assetUrl($path), $url);
        $this
            ->get($url)
            ->assertOk()
            ->assertContent($bytes)
            ->assertHeader('Content-Type', $mime)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertCookieMissing('laravel_session');
        file_put_contents($this->root.'/fixture/'.$path, '<html>Changed bytes</html>');
        $this->get($url)->assertNotFound();
        $this->registry->scan();
        $this->assertNull($this->registry->get('fixture'));
    }

    public static function thumbnailFormats(): array
    {
        return [
            ['jpg',  'image/jpeg'],
            ['png',  'image/png'],
            ['webp', 'image/webp'],
            ['gif',  'image/gif'],
        ];
    }

    private function assetUrl(string $path): string
    {
        $theme = $this->registry->get('fixture');
        $this->assertNotNull($theme, json_encode($this->registry->withFaulty()['fixture']?->faults));

        return new ThemePackage()->assetMap($theme)[$path];
    }
}
