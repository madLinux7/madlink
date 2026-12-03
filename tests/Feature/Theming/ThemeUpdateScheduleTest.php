<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Services\ThemeUpdateService;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Distribution\ThemeUpdateState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class ThemeUpdateScheduleTest extends TestCase
{
    public function test_scheduled_command_searches_regardless_of_last_attempt(): void
    {
        $root = storage_path('framework/testing/update-schedule-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root, 'theming.update_apply_mode' => 'manual']);
        try {
            $state = new ThemeUpdateState(new ThemeStorage($root));
            $state->begin('one', 'cli');
            $state->finish('one', false, null, []);
            Http::fake(['*' => Http::response(status: 503)]);
            $this->travel(1)->minutes();
            $this->artisan('themes:check-updates')->assertFailed();
            $this->assertNotSame('one', $state->read()['run_id']);
        } finally {
            $this->travelBack();
            File::deleteDirectory($root);
        }
    }

    public function test_invalid_apply_mode_is_rejected(): void
    {
        config(['theming.update_apply_mode' => 'sometimes']);
        $this->expectException(RuntimeException::class);
        app(ThemeUpdateService::class)->configuration();
    }
}
