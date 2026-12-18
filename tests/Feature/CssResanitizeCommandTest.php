<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Services\CssSanitizer;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class CssResanitizeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_marker_mismatch_rewrites_every_page_and_link_row(): void
    {
        $page = Page::factory()->create();
        $faultyThemePage = Page::factory()->create(['theme' => 'missing-theme']);
        $link = Link::factory()->for($page)->create();
        $rejectedLink = Link::factory()->for($page)->create();
        $this->storeRawCss('pages', $page->id, '.a{color:red}');
        $this->storeRawCss('pages', $faultyThemePage->id, '.b{color:blue}');
        $this->storeRawCss('links', $link->id, 'color: red;   padding:1rem');
        $this->storeRawCss('links', $rejectedLink->id, 'position: fixed;');
        DB::table('global_settings')->insert(['key' => 'css_sanitizer_marker', 'value' => 'outdated']);

        $this->artisan('css:resanitize')->assertSuccessful();

        $this->assertSame('.a {color: red;}', $this->rawCss('pages', $page->id));
        $this->assertSame('.b {color: blue;}', $this->rawCss('pages', $faultyThemePage->id));
        $this->assertSame('color:red;padding:1rem', $this->rawCss('links', $link->id));
        $this->assertNull($this->rawCss('links', $rejectedLink->id));
        $this->assertNotSame('outdated', DB::table('global_settings')->where('key', 'css_sanitizer_marker')->value('value'));
    }

    public function test_matching_marker_writes_nothing(): void
    {
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create();
        $this->artisan('css:resanitize')->assertSuccessful();
        $this->storeRawCss('pages', $page->id, '.a{color:red}');
        $this->storeRawCss('links', $link->id, 'color: red;   padding:1rem');

        $this->artisan('css:resanitize')->assertSuccessful();

        $this->assertSame('.a{color:red}', $this->rawCss('pages', $page->id));
        $this->assertSame('color: red;   padding:1rem', $this->rawCss('links', $link->id));
    }

    /**
     * @return array<string, array{CssSanitizer}>
     */
    public static function brokenSanitizers(): array
    {
        return [
            'stylesheets' => [new class extends CssSanitizer
            {
                #[Override]
                public function sanitizeStylesheet(?string $css): string
                {
                    return '';
                }
            }],
            'declarations' => [new class extends CssSanitizer
            {
                #[Override]
                public function sanitizeDeclarations(?string $css): string
                {
                    return '';
                }
            }],
        ];
    }

    #[DataProvider('brokenSanitizers')]
    public function test_a_sanitizer_that_empties_valid_css_fails_without_writing(CssSanitizer $sanitizer): void
    {
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create();
        $this->storeRawCss('pages', $page->id, '.a{color:red}');
        $this->storeRawCss('links', $link->id, 'color: red;   padding:1rem');
        $this->app->instance(CssSanitizer::class, $sanitizer);

        $this->artisan('css:resanitize')->assertFailed();

        $this->assertSame('.a{color:red}', $this->rawCss('pages', $page->id));
        $this->assertSame('color: red;   padding:1rem', $this->rawCss('links', $link->id));
        $this->assertNull(DB::table('global_settings')->where('key', 'css_sanitizer_marker')->value('value'));
    }

    private function storeRawCss(string $table, string $id, string $css): void
    {
        DB::table($table)->where('id', $id)->update(['custom_css' => $css]);
    }

    private function rawCss(string $table, string $id): ?string
    {
        return DB::table($table)->where('id', $id)->value('custom_css');
    }
}
