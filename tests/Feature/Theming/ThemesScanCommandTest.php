<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Page;
use App\Models\User;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemesScanCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-scan-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_command_reports_found_themes_and_exits_zero_when_all_valid(): void
    {
        $this->register(['example-tile' => false, 'example-button' => false]);

        $this
            ->artisan('themes:scan')
            ->expectsOutputToContain('Found 2 Themes:')
            ->expectsOutputToContain('Example-tile')
            ->expectsOutputToContain('Example-button')
            ->assertSuccessful();
    }

    public function test_command_warns_about_faulty_themes_and_still_exits_zero_by_default(): void
    {
        $this->makeValid('example-tile');
        $this->makeFaulty('broken');
        $this->rebindRegistry();

        $this
            ->artisan('themes:scan')
            ->expectsOutputToContain('WARNING: Theme "broken" has a faulty directory structure')
            ->assertSuccessful();
    }

    public function test_command_outputs_each_theme_validation_fault(): void
    {
        $this->makeValid('example-tile');
        $dir = $this->tempRoot.'/humilis';
        mkdir($dir, 0o777, true);
        file_put_contents($dir.'/theme.blade.php', '<div></div>');
        file_put_contents($dir.'/css.blade.php', '<style></style>');
        file_put_contents($dir.'/theme.toml', TomlManifest::encode([
            'slug' => 'humilis',
            'name' => 'Humilis',
            'builtin' => true,
            'link_type' => 'link_button',
            'avatar_customizable' => true,
            'avatar_breakpoint_class' => 'hu-avatar',
            'default_config' => [
                'avatar' => [
                    'border-radius' => '50%',
                    'breakpoints' => [[
                        'x' => 7680,
                        'min-width' => 168,
                        'min-height' => 168,
                    ]],
                ],
            ],
        ]));
        $this->rebindRegistry();

        $this
            ->artisan('themes:scan')
            ->expectsOutputToContain('WARNING: Theme "humilis" has a faulty directory structure')
            ->expectsOutputToContain('default_config.avatar.breakpoints.0')
            ->assertSuccessful();
    }

    public function test_strict_flag_exits_nonzero_when_faulty_themes_present(): void
    {
        $this->makeValid('example-tile');
        $this->makeFaulty('broken');
        $this->rebindRegistry();

        $this->artisan('themes:scan --strict')->assertFailed();
    }

    public function test_strict_flag_exits_zero_when_all_valid(): void
    {
        $this->register(['example-tile' => false]);

        $this->artisan('themes:scan --strict')->assertSuccessful();
    }

    public function test_command_logs_error_for_faulty_theme_in_use_by_pages(): void
    {
        // 'humilis' is registered but faulty (missing manifest); a page using
        // the valid enum value 'humilis' is therefore affected.
        $this->makeValid('example-tile');
        $this->makeFaulty('humilis');
        $this->rebindRegistry();

        $user = User::factory()->create();
        $affected = Page::factory()->create(['slug' => 'affected']);
        $affected->update(['theme' => 'humilis']);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message) use ($affected): bool {
                return (
                    str_contains($message, 'Theme "humilis" is in use by 1 page(s)')
                    && str_contains($message, $affected->id)
                );
            });

        $this
            ->artisan('themes:scan')
            ->expectsOutputToContain('Theme "humilis" is in use by 1 page(s)')
            ->assertSuccessful();
    }

    /**
     * Rebind the registry to a temp path and re-scan.
     *
     * @param  array<string, bool>  $themes  slug => builtin
     */
    private function register(array $themes): void
    {
        foreach ($themes as $slug => $builtin) {
            $this->makeValid($slug, builtin: $builtin);
        }
        $this->rebindRegistry();
    }

    private function makeValid(string $slug, bool $builtin = true): void
    {
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);
        file_put_contents($dir.'/theme.blade.php', '<div></div>');
        file_put_contents($dir.'/css.blade.php', '<style></style>');
        file_put_contents($dir.'/theme.toml', TomlManifest::encode([
            'slug' => $slug,
            'name' => ucfirst($slug),
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'builtin' => $builtin,
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ]));
    }

    private function makeFaulty(string $slug): void
    {
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);

        // No theme.toml / blade files -> faulty.
    }

    private function rebindRegistry(): void
    {
        $this->app->forgetInstance(ThemeRegistry::class);
        $this->app->singleton(ThemeRegistry::class, fn (): ThemeRegistry => new ThemeRegistry($this->tempRoot));
        $this->app->make(ThemeRegistry::class)->scan();
    }

    private function removeDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $entries = scandir($path) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path.'/'.$entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
