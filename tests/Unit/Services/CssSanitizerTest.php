<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Rules\SafeStylesheet;
use App\Services\CssSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CssSanitizerTest extends TestCase
{
    #[DataProvider('unsafeStylesheets')]
    public function test_style_breakouts_are_rejected_before_storage_and_when_rendering(string $css): void
    {
        $sanitizer = new CssSanitizer;

        $this->assertSame('', $sanitizer->sanitizeStylesheet($css));
        $this->assertFalse($sanitizer->isSafeStylesheet($css));

        $rejected = false;
        new SafeStylesheet()->validate('custom_css', $css, function () use (&$rejected): void {
            $rejected = true;
        });
        $this->assertTrue($rejected);
    }

    /** @return array<string, array{string}> */
    public static function unsafeStylesheets(): array
    {
        return [
            'literal closing tag' => ['a{content:"</style><script>alert(1)</script>"}'],
            'escaped slashes' => ['a{content:"<\/style><script>alert(1)<\/script>"}'],
            'mixed case escaped closing tag' => ['a{content:"<\/StYlE ><script>alert(1)<\/script>"}'],
            'hex escaped closing tag' => ['a{content:"\3c/style\3e\3cscript\3e alert(1)\3c/script\3e"}'],
            'external resource' => ['a{background:url(https://example.invalid/pixel)}'],
            'escaped url after form feed in attribute string' => ["a[x=\"\f]{} b{background:\\75rl(https://example.invalid/p.gif)}"],
            'escaped url after line feed in attribute string' => ["a[x=\"\n]{} b{background:\\75rl(https://example.invalid/p.gif)}"],
            'control character' => ["a{color:red\x01}"],
            'escaped content' => ['a::before{content:"\\2022"}'],
        ];
    }

    public function test_allowed_link_declarations_survive_sanitization(): void
    {
        $css = 'color: #123456; padding: 2rem; border-radius: 8px;';
        $sanitizer = new CssSanitizer;

        $this->assertSame('color:#123456;padding:2rem;border-radius:8px', $sanitizer->sanitizeDeclarations($css));
        $this->assertTrue($sanitizer->isSafeDeclarations($css));
    }

    #[DataProvider('unsafeDeclarations')]
    public function test_disallowed_link_declarations_remain_rejected(string $css): void
    {
        $sanitizer = new CssSanitizer;

        $this->assertSame('', $sanitizer->sanitizeDeclarations($css));
        $this->assertFalse($sanitizer->isSafeDeclarations($css));
    }

    /** @return array<string, array{string}> */
    public static function unsafeDeclarations(): array
    {
        return [
            'disallowed property' => ['color: #123456; position: fixed;'],
            'external resource' => ['background: url(https://example.invalid/pixel);'],
            'selector breakout' => ['color: red;} body {display: none;'],
            'style breakout' => ['color: red;</style><script>alert(1)</script>'],
            'at rule' => ['@import "https://example.invalid/style.css";'],
            'expression' => ['color: expression(alert(1));'],
            'hex escaped url' => ['background:\\75rl("https://attacker.example/p.gif")'],
            'zero padded escaped url' => ['background:\\000075rl("https://attacker.example/p.gif")'],
            'partially escaped url' => ['background:u\\72l("https://attacker.example/p.gif")'],
            'uppercase escaped url' => ['background:\\55RL("https://attacker.example/p.gif")'],
            'escaped image-set' => ['background:\\69mage-set("https://attacker.example/p.gif" 1x)'],
            'escape followed by space' => ['background:\\75 rl("https://attacker.example/p.gif")'],
            'control character' => ["color:red\x0b"],
        ];
    }

    public function test_formatted_stylesheets_with_tabs_and_line_breaks_remain_valid(): void
    {
        $css = "@media (min-width: 600px) {\r\n\t.title {\n\t\tcolor: #abcdef;\n\t}\n}\n";
        $sanitizer = new CssSanitizer;

        $this->assertTrue($sanitizer->isSafeStylesheet($css));
        $this->assertStringContainsString('color: #abcdef', $sanitizer->sanitizeStylesheet($css));
    }

    public function test_safe_stylesheets_retain_their_rules(): void
    {
        $css = '@media (min-width: 600px) {.title { color: #abcdef; padding: 2rem; }}';
        $sanitizer = new CssSanitizer;
        $result = $sanitizer->sanitizeStylesheet($css);

        $this->assertTrue($sanitizer->isSafeStylesheet($css));
        $this->assertStringContainsString('@media', $result);
        $this->assertStringContainsString('color: #abcdef', $result);
        $this->assertStringContainsString('padding: 2rem', $result);
    }

    #[DataProvider('storedStylesheets')]
    public function test_sanitizing_a_sanitized_stylesheet_again_changes_nothing(string $css): void
    {
        $sanitizer = new CssSanitizer;
        $stored = $sanitizer->sanitizeStylesheet($css);

        $this->assertNotSame('', $stored);
        $this->assertSame($stored, $sanitizer->sanitizeStylesheet($stored));
    }

    /** @return array<string, array{string}> */
    public static function storedStylesheets(): array
    {
        return [
            'compact rule' => ['.a{color:red}'],
            'media query' => ['@media (min-width: 600px) {.title { color: #abcdef; padding: 2rem; }}'],
            'less than inside a string' => ['a::before{content:"1 < 2"}'],
            'less than inside an attribute selector' => ['a[title="<b>"]{color:red}'],
        ];
    }

    #[DataProvider('storedDeclarations')]
    public function test_sanitizing_sanitized_declarations_again_changes_nothing(string $css): void
    {
        $sanitizer = new CssSanitizer;
        $stored = $sanitizer->sanitizeDeclarations($css);

        $this->assertNotSame('', $stored);
        $this->assertSame($stored, $sanitizer->sanitizeDeclarations($stored));
    }

    /** @return array<string, array{string}> */
    public static function storedDeclarations(): array
    {
        return [
            'spaced declarations' => ['color: #123456; padding: 2rem;'],
            'less than inside a string' => ['font-family: "a<b", serif'],
        ];
    }
}
