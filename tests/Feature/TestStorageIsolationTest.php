<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TestStorageIsolationTest extends TestCase
{
    public function test_fake_disks_from_another_process_preserve_current_process_files(): void
    {
        if (getenv('MADLINK_STORAGE_ISOLATION_CHILD') === '1') {
            foreach (['local', 'public'] as $disk) {
                Storage::disk($disk)->put('child.txt', 'child');
                Storage::disk($disk)->assertExists('child.txt');
            }

            return;
        }

        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->put('parent.txt', 'parent');
        }

        $process = new Process([
            PHP_BINARY,
            base_path('vendor/bin/phpunit'),
            '--configuration', base_path('phpunit.xml'),
            '--filter', __FUNCTION__,
            __FILE__,
        ], base_path(), [
            'MADLINK_STORAGE_ISOLATION_CHILD' => '1',
            'TEST_TOKEN' => false,
            'LARAVEL_PARALLEL_TESTING' => false,
        ]);
        $process->setTimeout(30);
        $process->mustRun();

        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->assertExists('parent.txt');
            Storage::disk($disk)->assertMissing('child.txt');
        }
    }
}
