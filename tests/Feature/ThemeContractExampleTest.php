<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemeContractExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_documented_reference_package_loads_renders_and_serves_its_module(): void
    {
        $root = storage_path('framework/testing/theme-example-'.Str::ulid());
        $package = $root.'/pages/themes/example-theme';
        $document = File::get(base_path('docs/theme-contract.md'));
        File::ensureDirectoryExists($package.'/assets');

        try {
            foreach (['theme.toml', 'theme.blade.php', 'css.blade.php', 'assets/interaction.js'] as $file) {
                $matched = preg_match(
                    '/### '.preg_quote($file, '/').'\n.*?```(?:toml|blade|css|js)\n(.*?)```/s',
                    $document,
                    $matches,
                );
                $this->assertSame(1, $matched, 'Missing complete example: '.$file);
                File::put($package.'/'.$file, $matches[1]);
            }
            File::copy(base_path('LICENSE'), $package.'/LICENSE');
            View::getFinder()->prependLocation($root);
            $registry = new ThemeRegistry($root.'/pages/themes', watch: false);
            $registry->scan();
            $this->app->instance(ThemeRegistry::class, $registry);
            $theme = $registry->withFaulty()['example-theme'];
            $this->assertSame([], $theme?->faults);

            $owner = User::factory()->owner()->create();
            $page = Page::factory()->create([
                'owner_user_id' => $owner->id,
                'theme' => 'example-theme',
                'title' => 'Reference example',
            ]);
            Link::factory()->for($page)->create(['title' => 'Reference link']);
            $this
                ->get('/'.$page->slug)
                ->assertOk()
                ->assertSee('Reference example')
                ->assertSee('Reference link')
                ->assertSee('data-preview-link-type="link_button"', false);
            $this
                ->actingAs($owner)
                ->get('/preview/'.$page->slug)
                ->assertOk()
                ->assertSee('data-preview-link-template="default"', false);
            $this
                ->get('/theme-assets/example-theme/'.$theme?->revision.'/assets/interaction.js')
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertSee('export function init', false);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
