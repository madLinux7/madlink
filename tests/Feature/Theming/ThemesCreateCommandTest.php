<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\ThemeGenerator;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemesCreateCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $themes;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/generator-'.Str::ulid());
        $this->themes = $this->root.'/pages/themes';
        File::ensureDirectoryExists($this->themes);
        foreach (['aviditas', 'humilis', 'aura'] as $slug) {
            File::copyDirectory(base_path('tests/Fixtures/official-themes/'.$slug), $this->themes.'/'.$slug);
        }
        config(['theming.path' => $this->themes]);
        $this->app->instance('env', 'local');
        View::getFinder()->prependLocation($this->root);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->themes));
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** @return array<string, string|bool> */
    private function commandOptions(array $overrides = []): array
    {
        return array_replace([
            '--slug' => 'new-theme',
            '--name' => 'New Theme',
            '--link-type' => 'link_button',
            '--avatar-customizable' => 'true',
            '--no-interaction' => true,
        ], $overrides);
    }

    public static function variants(): iterable
    {
        foreach (['link_button', 'link_tile'] as $type) {
            foreach (['true', 'false'] as $avatar) {
                yield [$type, $avatar];
            }
        }
    }

    #[DataProvider('variants')]
    public function test_generated_packages_are_discovered_and_render_through_api_public_and_authorized_preview(
        string $type,
        string $avatar,
    ): void {
        $registry = app(ThemeRegistry::class);
        $this->assertCount(3, $registry->all());
        $options = $this->commandOptions(['--link-type' => $type, '--avatar-customizable' => $avatar]);
        $this->artisan('themes:create', $options)->expectsOutputToContain('Validation passed')->assertSuccessful();
        $theme = $registry->get('new-theme');
        $this->assertNotNull($theme);
        $this->assertSame($avatar === 'true', $theme->avatarCustomizable);
        $this->assertSame($type === 'link_tile', $theme->requiresAlpine);
        $this->assertFalse($theme->builtin);
        $this->assertNull($theme->author);
        $this->assertNull($theme->repositoryUrl);
        $this->assertSame(1, $theme->themeVersion);
        $this->assertSame([], $theme->faults);
        $source = $type === 'link_tile' ? 'aviditas' : 'humilis';
        $this->assertSame(
            File::get(base_path('tests/Fixtures/official-themes/'.$source.'/LICENSE')),
            File::get($theme->path.'/LICENSE'),
        );
        $this->assertStringContainsString($source, File::get($theme->path.'/NOTICE'));
        $readme = File::get($theme->path.'/README.md');
        $this->assertStringContainsString('# New Theme', $readme);
        $this->assertStringContainsString('`new-theme`', $readme);
        $manifest = \App\Theming\Manifest\TomlManifest::decode(File::get($theme->path.'/theme.toml'));
        $this->assertSame([], $manifest->tags);
        $this->assertSame([], $manifest->screenshots);
        $this->assertFalse(property_exists($manifest, 'summary'));
        $manifestText = File::get($theme->path.'/theme.toml');
        $this->assertMatchesRegularExpression(
            '/license = [^\n]+\n\ntags = \[\]\nscreenshots = \[\]\n\ntheme_version = 1\ncontract_version = 1\nmadlink_min_version = /',
            $manifestText,
        );
        $this->assertFileDoesNotExist($theme->path.'/README.de.md');
        $blade = File::get($theme->path.'/theme.blade.php');
        $css = File::get($theme->path.'/css.blade.php');
        $this->assertDoesNotMatchRegularExpression(
            '/\b(?:hu|av)-|\bav[A-Z]|madlink-(?:humilis|aviditas)/',
            $blade.$css,
        );
        $this->assertStringContainsString('pages.components.', $blade);
        $prefix = 'new-theme';
        if ($type === 'link_tile') {
            $this->assertStringContainsString(str_replace('-', '_', $prefix).'_OnScroll()', $blade);
        }
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme' => 'new-theme',
            'title' => 'Generated page',
            'theme_config' => ['qr_code' => 'none'],
            'support_links' => [],
        ]);
        Link::factory()->for($page)->create(['title' => 'Generated link', 'is_top' => true]);
        $this
            ->get('/'.$page->slug)
            ->assertOk()
            ->assertSee('Generated page')
            ->assertSee('Generated link')
            ->assertSee('data-preview-link-type="'.$type.'"', false);
        $this
            ->actingAs($owner)
            ->get('/preview/'.$page->slug)
            ->assertOk()
            ->assertSee('data-preview-link-template="default"', false);
        $payload = $this->getJson('/api/v1/themes')->assertOk()->json('data');
        $payload = collect($payload)->firstWhere('slug', 'new-theme');
        $this->assertSame('new-theme', $payload['slug']);
        $this->assertSame($avatar === 'true', $payload['avatar_customizable']);
        if ($avatar === 'true') {
            $page->update([
                'theme_config' => [
                    'avatar' => [
                        'custom' => true,
                        'border-radius' => '25%',
                        'breakpoints' => [['x' => 7680, 'max-width' => 240, 'max-height' => 240]],
                    ],
                ],
            ]);
            $this
                ->get('/'.$page->slug)
                ->assertOk()
                ->assertSee('--avatar-border-radius: 25%', false)
                ->assertSee('max-width: 240px', false);
        }
        File::append($theme->path.'/css.blade.php', "\n/* live edit */\n");
        $this->assertNotSame($theme->revision, $registry->get('new-theme')?->revision);
        $this
            ->get('/'.$page->slug)
            ->assertOk()
            ->assertSee('live edit');
        $page->links()->delete();
        $page->update([
            'bio' => '',
            'social_links' => [],
            'support_links' => [],
            'theme_config' => ['qr_code' => 'none'],
        ]);
        foreach (['de', 'en'] as $locale) {
            $this
                ->withHeader('Accept-Language', $locale)
                ->get('/'.$page->slug)
                ->assertOk()
                ->assertSee('lang="'.$locale.'"', false)
                ->assertSee('Generated page')
                ->assertDontSee('Generated link');
        }
    }

    public function test_dialog_prompts_only_for_current_contract(): void
    {
        $this
            ->artisan('themes:create')
            ->expectsQuestion('slug', 'dialog-theme')
            ->expectsQuestion('name', 'Dialog Theme')
            ->expectsQuestion('link-type', 'link_tile')
            ->expectsQuestion('avatar-customizable', 'false')
            ->assertSuccessful();
        $this->assertSame('dialog-theme', app(ThemeRegistry::class)->get('dialog-theme')?->prefix());
        $this->assertArrayNotHasKey(
            'short',
            $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->all()['themes:create']
                ->getDefinition()
                ->getOptions(),
        );
    }

    public function test_complete_inline_input_does_not_prompt_even_without_noninteractive_flag(): void
    {
        $options = $this->commandOptions();
        unset($options['--no-interaction']);
        $this->artisan('themes:create', $options)->assertSuccessful();
    }

    public static function invalidOptions(): iterable
    {
        yield [['--slug' => '../escape'], 'slug'];
        yield [['--slug' => 'humilis'], 'slug'];
        yield [['--slug' => 'Bad'], 'slug'];
        yield [['--name' => '  hUMILIS  '], 'name'];
        yield [['--name' => ''], 'name'];
        yield [['--link-type' => 'button'], 'link-type'];
        foreach (['1', '0', 'yes', 'FALSE', 'True', ' true'] as $boolean) {
            yield [['--avatar-customizable' => $boolean], 'true or false'];
        }
        foreach (['slug', 'name', 'link-type', 'avatar-customizable'] as $key) {
            yield [['--'.$key => null], 'Missing required option --'.$key];
        }
    }

    #[DataProvider('invalidOptions')]
    public function test_invalid_values_fail_without_files(array $options, string $message): void
    {
        $this
            ->artisan('themes:create', $this->commandOptions($options))
            ->expectsOutputToContain($message)
            ->assertFailed();
        $this->assertSame(['aura', 'aviditas', 'humilis'], array_map('basename', File::directories($this->themes)));
        $this->assertSame([], glob($this->themes.'/.madlink/.themes-create-*/'));
    }

    public function test_production_is_rejected_before_prompts(): void
    {
        $this->app->instance('env', 'production');
        $this->artisan('themes:create')->expectsOutputToContain('APP_ENV=local')->assertFailed();
    }

    public function test_existing_package_is_unchanged_on_slug_and_name_collisions(): void
    {
        $this->artisan('themes:create', $this->commandOptions())->assertSuccessful();
        $before = app(ThemeRegistry::class)->get('new-theme')?->revision;
        foreach ([
            [],
            ['--slug' => 'other'],
        ] as $options) {
            $this->artisan('themes:create', $this->commandOptions($options))->assertFailed();
        }
        $this->assertSame($before, app(ThemeRegistry::class)->get('new-theme')?->revision);
    }

    public function test_symlink_target_and_symlink_root_are_rejected(): void
    {
        symlink($this->root.'/missing', $this->themes.'/new-theme');
        $this->artisan('themes:create', $this->commandOptions())->assertFailed();
        $this->assertTrue(is_link($this->themes.'/new-theme'));
        symlink($this->themes, $this->root.'/linked');
        config(['theming.path' => $this->root.'/linked']);
        $this->artisan('themes:create', $this->commandOptions(['--slug' => 'another']))->assertFailed();
    }

    public function test_parallel_generation_lock_is_respected(): void
    {
        $lock = fopen(app(ThemeStorage::class)->internal().'/mutation.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $this
                ->artisan('themes:create', $this->commandOptions())
                ->expectsOutputToContain('in progress')
                ->assertFailed();
            $this->assertSame(['aura', 'aviditas', 'humilis'], array_map('basename', File::directories($this->themes)));
        } finally {
            fclose($lock);
        }
    }

    public function test_write_failure_and_abort_remove_only_own_staging_files(): void
    {
        $foreign = $this->themes.'/.madlink/.themes-create-foreign';
        File::ensureDirectoryExists($foreign);
        File::put($foreign.'/keep', 'keep');
        foreach ([false, new RuntimeException('Theme generation aborted.')] as $failure) {
            $filesystem = $this->createPartialMock(Filesystem::class, ['put']);
            if ($failure === false) {
                $filesystem->method('put')->willReturn(false);
            } else {
                $filesystem->method('put')->willThrowException($failure);
            }
            $this->app->instance(ThemeGenerator::class, new ThemeGenerator(new ThemeValidator, $filesystem));
            $this->artisan('themes:create', $this->commandOptions())->assertFailed();
            $this->assertSame(['aura', 'aviditas', 'humilis'], array_map('basename', File::directories($this->themes)));
            $this->assertSame([$foreign.'/'], glob($this->themes.'/.madlink/.themes-create-*/'));
            $this->assertSame('keep', File::get($foreign.'/keep'));
        }
    }

    public function test_invalid_template_is_rejected_without_writes(): void
    {
        $original = $this->app->basePath();
        File::put($this->themes.'/humilis/theme.toml', '{}');
        $this->app->setBasePath($this->root);
        try {
            $this
                ->artisan('themes:create', $this->commandOptions())
                ->expectsOutputToContain('Invalid template')
                ->assertFailed();
            $this->assertSame(['aura', 'aviditas', 'humilis'], array_map('basename', File::directories($this->themes)));
        } finally {
            $this->app->setBasePath($original);
        }
    }

    public function test_generation_signal_failure_rolls_back_new_package(): void
    {
        File::ensureDirectoryExists(app(ThemeStorage::class)->internal().'/generation.json');
        $this->artisan('themes:create', $this->commandOptions())->assertFailed();
        $this->assertDirectoryDoesNotExist($this->themes.'/new-theme');
        $this->assertSame([], glob($this->themes.'/.madlink/.themes-create-*/'));
    }

    public function test_publication_failure_removes_staging(): void
    {
        $filesystem = $this->createPartialMock(Filesystem::class, ['moveDirectory']);
        $filesystem->method('moveDirectory')->willReturn(false);
        $this->app->instance(ThemeGenerator::class, new ThemeGenerator(new ThemeValidator, $filesystem));
        $this
            ->artisan('themes:create', $this->commandOptions())
            ->expectsOutputToContain('Cannot publish')
            ->assertFailed();
        $this->assertSame(['aura', 'aviditas', 'humilis'], array_map('basename', File::directories($this->themes)));
        $this->assertSame([], glob($this->themes.'/.madlink/.themes-create-*/'));
    }

    public function test_collision_created_during_generation_is_rechecked_before_publication(): void
    {
        $filesystem = $this->createPartialMock(Filesystem::class, ['put']);
        $target = $this->themes.'/new-theme';
        $filesystem
            ->method('put')
            ->willReturnCallback(function (string $path, string $contents) use ($target): int {
                if (basename($path) === 'NOTICE') {
                    File::ensureDirectoryExists($target);
                    File::put($target.'/keep', 'existing');
                }

                return file_put_contents($path, $contents);
            });
        $this->app->instance(ThemeGenerator::class, new ThemeGenerator(new ThemeValidator, $filesystem));
        $this
            ->artisan('themes:create', $this->commandOptions())
            ->expectsOutputToContain('slug already exists')
            ->assertFailed();
        $this->assertSame('existing', File::get($target.'/keep'));
        $this->assertFileDoesNotExist($target.'/theme.toml');
        $this->assertSame([], glob($this->themes.'/.madlink/.themes-create-*/'));
    }

    public function test_independent_processes_serialize_and_real_signals_clean_staging(): void
    {
        $script = $this->root.'/generate.php';
        File::put(
            $script,
            '<?php require '
            .var_export(base_path('vendor/autoload.php'), true)
            .'; $app = require '
            .var_export(base_path('bootstrap/app.php'), true)
            .';'
            .<<<'SCRIPT'
                $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
                $kernel->bootstrap();
                $app->instance('env', 'local');
                config(['theming.path' => $argv[1]]);
                if (($argv[2] ?? '') === 'pause') {
                    $app->instance(Illuminate\Filesystem\Filesystem::class, new class extends Illuminate\Filesystem\Filesystem {
                        public function put($path, $contents, $lock = false) {
                            file_put_contents(dirname(dirname(dirname($path))).'/ready', 'ready');
                            usleep(10000000);
                            return parent::put($path, $contents, $lock);
                        }
                    });
                }
                exit($kernel->handle(new Symfony\Component\Console\Input\ArrayInput([
                    'command' => 'themes:create', '--slug' => 'process-theme', '--name' => 'Process Theme',
                    '--link-type' => 'link_tile', '--avatar-customizable' => 'true', '--no-interaction' => true,
                ]), new Symfony\Component\Console\Output\ConsoleOutput));
                SCRIPT,
        );
        foreach ([SIGINT, SIGTERM] as $signal) {
            $process = new Process([PHP_BINARY, $script, $this->themes, 'pause']);
            $process->start();
            try {
                $ready = $this->themes.'/.madlink/ready';
                $deadline = microtime(true) + 5;
                while (! is_file($ready) && $process->isRunning() && microtime(true) < $deadline) {
                    usleep(10_000);
                    clearstatcache();
                }
                $this->assertFileExists($ready, $process->getErrorOutput().$process->getOutput());
                $competitor = new Process([PHP_BINARY, $script, $this->themes]);
                $this->assertSame(1, $competitor->run());
                $this->assertStringContainsString('in progress', $competitor->getOutput());
                $process->signal($signal);
                $this->assertSame(1, $process->wait());
                $this->assertStringContainsString('aborted', $process->getOutput());
                $this->assertSame(
                    ['aura', 'aviditas', 'humilis'],
                    array_map('basename', File::directories($this->themes)),
                );
                $this->assertSame([], glob($this->themes.'/.madlink/.themes-create-*/'));
            } finally {
                $process->stop();
                File::delete($this->themes.'/.madlink/ready');
            }
        }
        $retry = new Process([PHP_BINARY, $script, $this->themes]);
        $this->assertSame(0, $retry->run(), $retry->getErrorOutput());
        $this->assertNotNull(app(ThemeRegistry::class)->get('process-theme'));
    }
}
