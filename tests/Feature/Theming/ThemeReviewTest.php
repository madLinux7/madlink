<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Review\PhpPresentationPolicy;
use App\Theming\Review\ThemeContractCheck;
use App\Theming\ThemeValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

final class ThemeReviewTest extends TestCase
{
    public function test_real_official_packages_pass_structural_php_and_package_checks(): void
    {
        foreach (['aviditas', 'humilis', 'aura'] as $slug) {
            $theme = new ThemeValidator()->validate(base_path('tests/Fixtures/official-themes/'.$slug));
            $report = app(ThemeContractCheck::class)->inspect($theme);
            $this->assertArrayHasKey('theme.toml', $report['files']);
            if ($slug === 'aviditas') {
                $this->assertNotEmpty($report['javascript']);
            }
        }
    }

    public function test_checker_command_does_not_treat_package_version_as_global_cli_version(): void
    {
        $this
            ->artisan('themes:check-package', [
                'archive' => '/missing.tar.gz',
                'slug' => 'example',
                '--theme-version' => '0.1.0',
            ])
            ->expectsOutputToContain('isolated checker image')
            ->assertFailed();
    }

    public static function forbiddenMarkup(): iterable
    {
        yield ["<{{ 'scr'.'ipt' }}>alert(1)</{{ 'scr'.'ipt' }}>"];
        yield ["<div {{ 'on'.'click' }}=\"alert(1)\"></div>"];
        yield ['<a href="javascript:fetch(1)">link</a>'];
        yield ['<a href="java&#x09;script:alert(1)">link</a>'];
        yield ['<svg><a xlink:href="data:text/html,bad">link</a></svg>'];
        yield ['<img src="https://example.invalid/track">'];
        yield ['<div onclick="alert(1)"></div>'];
        yield ['<style>body{background:url(https://example.invalid)}</style>'];
    }

    #[DataProvider('forbiddenMarkup')]
    public function test_active_markup_is_rejected_without_execution(string $source): void
    {
        $method = new ReflectionMethod(ThemeContractCheck::class, 'markup');
        $this->expectException(RuntimeException::class);
        $method->invoke(app(ThemeContractCheck::class), $source);
    }

    public function test_core_preview_link_cancellation_remains_available(): void
    {
        app(ThemeContractCheck::class)->checkRenderedMarkup('<a href="#" onclick="event.preventDefault()">Example</a>');
        $this->expectException(RuntimeException::class);
        app(ThemeContractCheck::class)->checkRenderedMarkup(
            '<a href="#" onclick="event.preventDefault(); fetch(1)">Example</a>',
        );
    }

    public function test_rendered_inline_styles_cannot_load_resources(): void
    {
        $this->expectException(RuntimeException::class);
        app(ThemeContractCheck::class)->checkRenderedMarkup(
            '<div style="background:url(https://example.invalid)"></div>',
        );
    }

    public static function forbiddenPhp(): iterable
    {
        yield ["<x-legal.footer data-probe=\"{{ file_get_contents('/etc/passwd') }}\" />"];
        yield ["<x-legal.footer :title=\"'>' . file_get_contents('/etc/passwd')\" />"];
        foreach ([':foo1', ':foo_bar', ':foo.bar', 'bind:foo'] as $attribute) {
            yield ['<x-legal.footer '.$attribute."=\"file_get_contents('/etc/passwd')\" />"];
        }
        yield ["<<?php echo e('script'); ?>>alert(1)</script>"];
        yield ["{!! '<scr'.'ipt>alert(1)</script>' !!}"];
        yield ['{{ file_get_contents("/etc/passwd") }}'];
        yield ['@php $f = "file_get_contents"; $f("/etc/passwd"); @endphp'];
        yield ['{{ shell_exec("id") }}'];
        yield ['{{ app("db")->select("select 1") }}'];
        yield ['{{ \\Illuminate\\Support\\Facades\\Http::get("https://example.test") }}'];
        yield ['@php include "/etc/passwd"; @endphp'];
        yield ['@php new \\ReflectionClass("App"); @endphp'];
        yield ['@include("pages.private")'];
        yield ['@include($page->title)'];
        yield ['{{ $page->{"title"} }}'];
        yield ['{{ $GLOBALS["app"] }}'];
        yield ['{{ $page->title = "changed" }}'];
        yield ['<x-dynamic-component :component="$page->title" />'];
        yield ['{{ preg_replace_callback("/x/", "system", "id") }}'];
        yield ['{{ "id" |> "system" }}'];
        yield ["@php \$f = 'system'; @endphp\n{{ 'id' |> \$f }}"];
        yield ['{{ "select 1" |> ["Illuminate\\\\Support\\\\Facades\\\\DB", "select"] }}'];
        yield ['{{ "system" |> preg_replace_callback("/.+/", ?, "id") }}'];
        yield ['@<x-legal.footer />{{ shell_exec("id") }}'];
        yield ['@<x-legal.footer />@php system("id"); @endphp'];
        yield ['@verb<x-legal.footer />atim {{ shell_exec("id") }} @endverbatim'];
        // Tag-like text that Blade does not read as a component at runtime must not be read as one by the review.
        yield ["@php \$s = <<<X\n<x-legal.footer a=\"{\${system('id')}}\" />\nX;\n@endphp"];
        yield ["<x-legal.footer a=\"@php #\" />\n system('id'); @endphp"];
        yield ["{{--<x-legal.footer a=\"--}}\" /> {{ system('id') }} --}}"];
        yield ["<x-legal.footer a = \"{{ '\" b = \"' . system('id') }}\" />"];
        yield ["</x-legal.footer a=\"{{ '\" b=\"' . system('id') }}\">"];
        yield ["<x-legal.footer a=\"{{ '\" b=\"' . system('id') }}\" c->"];
        yield ["<x-legal.footer a=\"{{ '\" b=\"' . system('id') }}\" //>"];
        yield ["<x-legal.footer b=<x-legal.footer> a=\"{{ '\" c=\"' . system('id') }}\" />"];
        yield ["<x-legal.footer a=\"@php \$x = ' . system(1) . '; @endphp\" />"];
        yield ["<x-legal.footer a='<x-dynamic-component :component=\"\$page\" />'>"];
        yield ['<x-slot name="a">x</x-slot>'];
        yield ['{!! nl2br(use_xhtml: e("x"), string: $page->bio) !!}'];
        yield ['{{ preg_replace_callback(pattern: "/\w+(?=::(\w+))/", subject: function ($m) { return "x"; }, callback: "call_user_func") }}'];
        yield ['{{ max(...[1, 2]) }}'];
        yield ['@php foreach (["x"] as $page->title) {} @endphp'];
        yield ['@php foreach (["x"] as $page->title => $value) {} @endphp'];
        yield ['@php foreach ([1] as FOO->bar) {} @endphp'];
        yield ['@php foreach ($page->links as &$link) {} @endphp'];
    }

    #[DataProvider('forbiddenPhp')]
    public function test_forbidden_capabilities_are_rejected_by_ast_without_execution(string $source): void
    {
        $this->expectException(RuntimeException::class);
        app(PhpPresentationPolicy::class)->check($source, 'example');
    }
}
