<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Enums\LinkType;
use App\Theming\Assets\ThemePackage;
use App\Theming\Theme;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThemePackageTest extends TestCase
{
    private string $root;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/theme-package-'.bin2hex(random_bytes(8)));
        File::makeDirectory($this->root, 0o755, true);
        $this->writePackageFile('theme.toml', 'theme_version = 1');
        $this->writePackageFile('theme.blade.php', '<main>Theme</main>');
        $this->writePackageFile('css.blade.php', '.theme { color: red; }');
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_revision_tracks_bytes_and_additions_and_removals_without_mtime_or_version_changes(): void
    {
        $package = new ThemePackage;
        $initial = $package->revision($this->root);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $initial);
        $this->assertSame($initial, $package->revision($this->root));
        $mtime = filemtime($this->root.'/theme.blade.php');
        $this->writePackageFile('theme.blade.php', '<main>Other</main>');
        touch($this->root.'/theme.blade.php', $mtime);
        $changed = $package->revision($this->root);
        $this->assertNotSame($initial, $changed);
        $this->writePackageFile('partials/heading.blade.php', '<h1>Heading</h1>');
        $partial = $package->revision($this->root);
        $this->assertNotSame($changed, $partial);
        $this->writePackageFile('assets/site.css', '.theme { color: blue; }');
        $asset = $package->revision($this->root);
        $this->assertNotSame($partial, $asset);
        unlink($this->root.'/assets/site.css');
        $this->assertNotSame($asset, $package->revision($this->root));
        $this->assertSame('theme_version = 1', file_get_contents($this->root.'/theme.toml'));
    }

    public function test_css_imports_and_nested_resources_are_validated_beyond_manifest_entries(): void
    {
        $this->writePackageFile(
            'assets/css/main.css',
            '@import "nested/colors.css"; .theme { background: url(../mark.svg); }',
        );
        $this->writePackageFile('assets/css/nested/colors.css', '.theme { color: blue; }');
        $this->writePackageFile(
            'assets/mark.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"><path d="M0 0h24v24z" /></svg>',
        );
        $package = new ThemePackage;
        $this->assertSame([], $package->validate($this->root));

        $this->writePackageFile(
            'assets/css/nested/colors.css',
            '.theme { background: url(https://example.com/track.png); }',
        );
        $this->assertNotEmpty($package->validate($this->root));
        $this->writePackageFile('assets/css/nested/colors.css', '.theme { background: url(../../../theme.toml); }');
        $this->assertNotEmpty($package->validate($this->root));
    }

    #[DataProvider('unsafeCss')]
    public function test_css_resource_bypasses_fail_closed(string $css): void
    {
        $this->writePackageFile('assets/main.css', $css);
        $this->assertNotEmpty(new ThemePackage()->validate($this->root));
    }

    /** @return array<string, array{string}> */
    public static function unsafeCss(): array
    {
        return [
            'external import' => ['@import "https://example.com/a.css";'],
            'external url import' => ['@import url(//example.com/a.css);'],
            'escaped import' => ['@\\69mport "https://example.com/a.css";'],
            'escaped url' => ['a { background: u\\72l(https://example.com/pixel); }'],
            'escaped scheme' => ['a { background: url(\\68 ttps://example.com/pixel); }'],
            'comments' => ['a { background: url(/* comment */https://example.com/pixel); }'],
            'data url' => ['a { background: url(data:image/png;base64,AAAA); }'],
            'absolute route' => ['a { background: url(/storage/private.png); }'],
            'encoded traversal' => ['a { background: url(%2e%2e/theme.toml); }'],
            'double encoded traversal' => ['a { background: url(%252e%252e/theme.toml); }'],
            'query authorization' => ['a { background: url(mark.svg?path=../../theme.toml); }'],
            'missing resource' => ['a { background: url(missing.png); }'],
            'non-asset resource' => ['@import "../css.blade.php";'],
            'image set string' => ['a { background: image-set("https://example.com/pixel" 1x); }'],
            'escaped image set' => ['a { background: \\69mage-set("https://example.com/pixel" 1x); }'],
            'dynamic src function' => ['a { background: src(var(--remote)); }'],
            'expression' => ['a { width: expression(alert(1)); }'],
        ];
    }

    public function test_css_rejects_encoded_traversal_even_when_a_decoded_target_exists(): void
    {
        $this->writePackageFile('assets/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->writePackageFile('assets/css/site.css', '.theme { background: url(\\2e\\2e/mark.svg); }');
        $this->assertNotEmpty(new ThemePackage()->validate($this->root));
    }

    #[DataProvider('unsafeSvg')]
    public function test_svg_cannot_execute_code_or_resolve_external_resources(string $svg): void
    {
        $this->writePackageFile('assets/mark.svg', $svg);
        $this->assertNotEmpty(new ThemePackage()->validate($this->root));
    }

    /** @return array<string, array{string}> */
    public static function unsafeSvg(): array
    {
        $wrap = static fn (string $body): string => '<svg xmlns="http://www.w3.org/2000/svg">'.$body.'</svg>';

        return [
            'script' => [$wrap('<script>alert(1)</script>')],
            'foreign object' => [$wrap(
                '<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">HTML</div></foreignObject>',
            )],
            'event' => [$wrap('<path onload="alert(1)"/>')],
            'remote image' => [$wrap('<image href="https://example.com/pixel"/>')],
            'local external image' => [$wrap('<image href="../private.png"/>')],
            'xlink reference' => [$wrap(
                '<use xmlns:xlink="http://www.w3.org/1999/xlink" xlink:href="//example.com/pixel"/>',
            )],
            'css url' => [$wrap('<style>path { fill: url(https://example.com/pixel); }</style>')],
            'css import' => [$wrap('<style>@import "https://example.com/a.css";</style>')],
            'css escaped url' => [$wrap('<path style="fill: u\\72l(https://example.com/pixel)"/>')],
            'presentation external url' => [$wrap('<path fill="url(https://example.com/pixel)"/>')],
            'xml base' => [$wrap('<g xml:base="https://example.com"><use href="#x"/></g>')],
            'anchor ping' => [$wrap('<a href="#x" ping="https://example.com/track"><text>Link</text></a>')],
            'color profile' => [$wrap('<path color-profile="https://example.com/profile"/>')],
            'animated href' => [$wrap(
                '<image id="x"><set attributeName="href" to="https://example.com/pixel"/></image>',
            )],
            'xml stylesheet' => ['<?xml-stylesheet href="https://example.com/a.css"?>'.$wrap('')],
            'external entity' => [
                '<!DOCTYPE svg [<!ENTITY external SYSTEM "file:///etc/passwd">]>'.$wrap('<text>&external;</text>'),
            ],
            'html masquerading' => ['<!DOCTYPE html><html><script>alert(1)</script></html>'],
        ];
    }

    public function test_safe_svg_fragments_css_fonts_and_script_resources_are_accepted_and_mapped(): void
    {
        $this->writePackageFile(
            'assets/mark.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"><defs><linearGradient id="paint"><stop offset="0" stop-color="red"/></linearGradient></defs><path style="fill: url(#paint)" d="M0 0h24v24z"/></svg>',
        );
        $this->writePackageFile('assets/font.woff2', File::get(public_path('fonts/GeistMonoVF.woff2')));
        $this->writePackageFile(
            'assets/site.css',
            '@font-face { font-family: Example; src: url(font.woff2) format("woff2"); } .theme { background: url(mark.svg); }',
        );
        $this->writePackageFile('assets/interaction.js', 'export function init({ root }) { return () => {}; }');
        $package = new ThemePackage;
        $theme = $this->theme();
        $this->assertSame([], $package->validate($this->root));
        $map = $package->assetMap($theme);
        $this->assertSame(
            ['assets/font.woff2', 'assets/interaction.js', 'assets/mark.svg', 'assets/site.css'],
            array_keys($map),
        );
        foreach ($map as $path => $url) {
            $this->assertSame('/theme-assets/fixture/'.$theme->revision.'/'.$path, $url);
            $this->assertStringNotContainsString($this->root, $url);
        }
    }

    public function test_declared_assets_must_exist_and_match_their_entry_point_type(): void
    {
        $this->writePackageFile('theme.toml', 'assets = { styles = ["assets/missing.css"], scripts = [] }');
        $package = new ThemePackage;
        $this->assertNotEmpty($package->validate($this->root));
        $this->writePackageFile('assets/missing.css', '.theme {}');
        $this->assertSame([], $package->validate($this->root));
        $this->writePackageFile('theme.toml', 'assets = { styles = [], scripts = ["assets/missing.css"] }');
        $this->assertNotEmpty($package->validate($this->root));
    }

    public function test_links_in_any_part_of_the_tree_are_rejected_without_following_them(): void
    {
        $this->writePackageFile('private.txt', 'private sentinel');
        $this->writePackageFile('assets/site.css', '.theme {}');
        symlink($this->root.'/private.txt', $this->root.'/assets/leak.css');
        $package = new ThemePackage;
        $this->assertNotEmpty($package->validate($this->root));
        $this->assertNull($package->read($this->theme(), $package->revision($this->root), 'assets/leak.css'));
        unlink($this->root.'/assets/leak.css');
        link($this->root.'/private.txt', $this->root.'/assets/leak.css');
        $this->assertNotEmpty($package->validate($this->root));
        unlink($this->root.'/assets/leak.css');
        symlink($this->root.'/assets', $this->root.'/partials');
        $this->assertNotEmpty($package->validate($this->root));
        unlink($this->root.'/partials');
        $this->assertSame([], $package->validate($this->root));
    }

    public function test_delivery_reads_exact_snapshot_bytes_and_never_new_bytes_for_an_old_revision(): void
    {
        $this->writePackageFile('assets/site.css', '.theme { color: red; }');
        $package = new ThemePackage;
        $theme = $this->theme();
        $asset = $package->read($theme, $theme->revision, 'assets/site.css');
        $this->assertNotNull($asset);
        $this->writePackageFile('assets/site.css', '.theme { color: tan; }');
        $this->assertSame('.theme { color: red; }', $asset->bytes);
        $this->assertNull($package->read($theme, $theme->revision, 'assets/site.css'));
        $this->assertSame([], $package->assetMap($theme));
        $updated = $this->theme();
        $this->assertSame(
            '.theme { color: tan; }',
            $package->read($updated, $updated->revision, 'assets/site.css')?->bytes,
        );
    }

    public function test_revision_does_not_contain_or_depend_on_the_installation_directory(): void
    {
        $copy = $this->root.'-copy';
        File::copyDirectory($this->root, $copy);
        try {
            $package = new ThemePackage;
            $this->assertSame($package->revision($this->root), $package->revision($copy));
        } finally {
            File::deleteDirectory($copy);
        }
    }

    #[DataProvider('wrongAssetTypes')]
    public function test_asset_extensions_do_not_authorize_html_or_executable_server_content(string $path): void
    {
        $this->writePackageFile($path, '<!doctype html><html><script>alert(1)</script></html>');
        $package = new ThemePackage;
        $this->assertNotEmpty($package->validate($this->root));
        $this->assertSame([], $package->assetMap($this->theme()));
    }

    /** @return array<string, array{string}> */
    public static function wrongAssetTypes(): array
    {
        $types = [
            'css',
            'js',
            'png',
            'jpg',
            'jpeg',
            'webp',
            'gif',
            'svg',
            'woff2',
            'mp4',
            'webm',
            'html',
            'php',
            'json',
            'txt',
        ];
        $cases = [];
        foreach ($types as $type) {
            $cases[$type] = ['assets/mislabeled.'.$type];
        }

        return $cases;
    }

    public function test_root_and_asset_directory_symlinks_are_not_followed(): void
    {
        $this->writePackageFile('assets/site.css', '.theme {}');
        $alias = $this->root.'-alias';
        symlink($this->root, $alias);
        try {
            $package = new ThemePackage;
            $this->assertNotEmpty($package->validate($alias));
            rename($this->root.'/assets', $this->root.'/original-assets');
            symlink($this->root.'/original-assets', $this->root.'/assets');
            $this->assertNotEmpty($package->validate($this->root));
            unlink($this->root.'/assets');
        } finally {
            unlink($alias);
        }
    }

    public function test_validation_never_executes_theme_templates_and_missing_packages_have_private_diagnostics(): void
    {
        $this->writePackageFile('theme.blade.php', '<?php throw new RuntimeException("must never execute"); ?>');
        $package = new ThemePackage;
        $this->assertSame([], $package->validate($this->root));
        $faults = $package->validate($this->root.'/missing');
        $this->assertNotEmpty($faults);
        $this->assertStringNotContainsString($this->root, implode(' ', $faults));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $package->revision($this->root.'/missing'));
    }

    private function theme(): Theme
    {
        return new Theme(
            slug: 'fixture',
            name: 'Fixture',
            previewGradient: 'brand-default',
            builtin: false,
            linkType: LinkType::LinkButton,
            avatarCustomizable: false,
            avatarBreakpointClass: null,
            defaultConfig: [],
            viewName: 'themes::fixture.theme',
            cssViewName: 'themes::fixture.css',
            path: $this->root,
            valid: true,
            faults: [],
            revision: new ThemePackage()->revision($this->root),
        );
    }

    private function writePackageFile(string $path, string $bytes): void
    {
        File::ensureDirectoryExists(dirname($this->root.'/'.$path));
        file_put_contents($this->root.'/'.$path, $bytes);
    }
}
