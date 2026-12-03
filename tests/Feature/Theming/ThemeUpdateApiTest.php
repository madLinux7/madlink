<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\User;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Distribution\ThemeUpdateState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemeUpdateApiTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\ThemePackages;

    public function test_validated_numeric_string_versions_apply_and_repeat_idempotently(): void
    {
        $root = storage_path('framework/testing/update-api-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(\App\Theming\Catalog\ThemeCatalog::class)->refresh();
            app(\App\Theming\Distribution\ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
            $candidate = app(\App\Services\ThemeUpdateService::class)->search()['candidates'][0];
            $target = ['theme_version' => '2', 'catalog_revision' => $candidate['catalog_revision'], 'fingerprint' => $candidate['fingerprint']];
            $this->actingAs(User::factory()->superadmin()->create());
            $this->postJson('/api/v1/themes/updates/example/apply', $target)->assertOk()->assertJsonPath('data.state.results.0.status', 'updated');
            $this->postJson('/api/v1/themes/updates/example/apply', $target)->assertOk()->assertJsonPath('data.state.results.0.code', 'already_current');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_update_routes_require_active_superadmin_and_read_is_offline(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->getJson('/api/v1/themes/updates')->assertUnauthorized();
        $owner = User::factory()->owner()->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        foreach (['/api/v1/themes/updates', '/api/v1/themes/updates/search', '/api/v1/themes/updates/apply', '/api/v1/themes/updates/example/apply'] as $url) {
            if ($url === '/api/v1/themes/updates') {
                $this->actingAs($owner)->getJson($url)->assertForbidden();
            } else {
                $this->actingAs($owner)->postJson($url, [])->assertForbidden();
            }
        }
        $this->actingAs(User::factory()->superadmin()->create())->getJson('/api/v1/themes/updates')->assertOk()->assertJsonPath('data.mode', 'manual');
        Http::assertNothingSent();
    }

    public function test_batch_does_not_reject_more_than_one_hundred_targets(): void
    {
        $root = storage_path('framework/testing/update-api-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        try {
            $this->fakeCatalog([]);
            $targets = array_map(static fn (int $index): array => ['slug' => 'example'.$index, 'theme_version' => 2, 'catalog_revision' => str_repeat('a', 40), 'fingerprint' => 'snapshot'], range(1, 101));
            $this->actingAs(User::factory()->superadmin()->create())
                ->postJson('/api/v1/themes/updates/apply', ['targets' => $targets])
                ->assertOk()->assertJsonCount(101, 'data.state.results');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_concurrent_run_returns_conflict_and_running_status_is_accurate(): void
    {
        $root = storage_path('framework/testing/update-api-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        $storage = new ThemeStorage($root);
        $storage->internal();
        $pid = pcntl_fork();
        if ($pid === 0) {
            $storage->locked(function () use ($root, $storage): void {
                (new ThemeUpdateState($storage))->begin('concurrent', 'manual');
                file_put_contents($root.'/ready', 'yes');
                while (! is_file($root.'/done')) {
                    usleep(10000);
                }
            }, 'update-run');
            exit(0);
        }
        try {
            $deadline = microtime(true) + 5;
            while (! is_file($root.'/ready') && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($root.'/ready');
            $this->actingAs(User::factory()->superadmin()->create());
            $this->getJson('/api/v1/themes/updates')->assertOk()->assertJsonPath('data.state.status', 'running');
            $this->postJson('/api/v1/themes/updates/search', [])->assertConflict()->assertJsonPath('errors.code', 'theme_update_conflict');
        } finally {
            file_put_contents($root.'/done', 'yes');
            pcntl_waitpid($pid, $status);
            File::deleteDirectory($root);
        }
    }

    public function test_batch_cannot_request_overwrite_and_single_requires_pins(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->postJson('/api/v1/themes/updates/example/apply', [])->assertUnprocessable()->assertJsonValidationErrors(['theme_version', 'catalog_revision', 'fingerprint']);
        $this->postJson('/api/v1/themes/updates/apply', ['targets' => [['slug' => 'example', 'theme_version' => 2, 'catalog_revision' => str_repeat('a', 40), 'fingerprint' => 'snapshot', 'overwrite_local_changes' => true]]])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.overwrite_local_changes']);
    }
}
