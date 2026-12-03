<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Theming\Distribution\ThemeStorage;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThemeUpdateRecoveryTest extends TestCase
{
    use \Tests\Concerns\ThemePackages;

    public static function installerFaults(): iterable
    {
        foreach (['journal', 'backup', 'activation', 'metadata', 'signal', 'commit'] as $phase) {
            yield 'kill after '.$phase => [$phase, 'kill'];
        }
        foreach (['journal', 'backup', 'activation', 'metadata', 'commit'] as $phase) {
            yield 'fail '.$phase => [$phase, 'fail'];
        }
    }

    #[DataProvider('installerFaults')]
    public function test_actual_installer_recovers_from_syscall_interruption(string $phase, string $mode): void
    {
        $library = storage_path('framework/testing/theme-update-rename-faults.so');
        if (PHP_OS_FAMILY !== 'Linux' || !is_file($library)) {
            $this->markTestSkipped('Compile tests/Fixtures/theme-update-rename-faults.c as the documented optional Linux preload before running syscall acceptance.');
        }
        $root = storage_path('framework/testing/update-syscall-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $root]);
        try {
            $this->fakeCatalog([$this->entry('example', 1)]);
            app(\App\Theming\Catalog\ThemeCatalog::class)->refresh();
            app(\App\Theming\Distribution\ThemeInstaller::class)->install('example', 1, str_repeat('a', 40));
            $storage = app(ThemeStorage::class);
            $previous = $storage->readJson('installed-example');
            $process = new \Symfony\Component\Process\Process(
                [PHP_BINARY, base_path('tests/Fixtures/theme-update-process.php'), $root],
                base_path(),
                ['LD_PRELOAD' => $library, 'MADLINK_RENAME_ROOT' => $root, 'MADLINK_RENAME_PHASE' => $phase, 'MADLINK_RENAME_MODE' => $mode],
                timeout: 30,
            );
            try {
                $process->run();
            } catch (\Symfony\Component\Process\Exception\ProcessSignaledException) {
            }
            if ($mode === 'kill') {
                $this->assertTrue($process->hasBeenSignaled(), $process->getErrorOutput());
                $this->assertSame(SIGKILL, $process->getTermSignal());
            } else {
                $this->assertSame(42, $process->getExitCode(), $process->getErrorOutput());
            }
            $committed = $mode === 'kill' && $phase === 'commit';
            $storage->locked(function () use ($root, $storage, $previous, $committed): void {
                $snapshot = \App\Theming\Assets\ThemePackageSnapshot::capture($root.'/example');
                $this->assertSame([], $snapshot->faults);
                $this->assertEquals($this->packageFiles('example', $committed ? 2 : 1), $snapshot->files);
                $installed = $storage->readJson('installed-example');
                if ($committed) {
                    $this->assertSame(2, $installed['theme_version']);
                    $this->assertSame(sha1('example:2'), $installed['commit']);
                    $this->assertSame($snapshot->revision, $installed['revision']);
                    $this->assertEquals(\App\Theming\Distribution\CommitClient::hashes($snapshot->files), $installed['files']);
                } else {
                    $this->assertSame($previous, $installed);
                }
            });
            $storage->locked(static fn () => null);
            $this->assertSame([], glob($storage->internal().'/update-journal-*.json'));
            $this->assertSame([], glob($storage->internal().'/backup-*'));
            $this->assertNotNull($storage->generation());
        } finally {
            File::deleteDirectory($root);
        }
    }

    public static function crashTransitions(): iterable
    {
        foreach (range(0, 4) as $transition) {
            yield 'transition '.$transition => [$transition];
        }
    }

    #[DataProvider('crashTransitions')]
    public function test_next_process_recovers_after_abrupt_process_death(int $transition): void
    {
        $root = storage_path('framework/testing/update-process-'.bin2hex(random_bytes(8)));
        try {
            $storage = new ThemeStorage($root);
            $internal = $storage->internal();
            $id = str_repeat('c', 24);
            File::makeDirectory($root.'/example');
            file_put_contents($root.'/example/value', 'v1');
            File::makeDirectory($internal.'/stage');
            file_put_contents($internal.'/stage/value', 'v2');
            $storage->writeJson('installed-example', ['theme_version' => 1]);
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid);
            if ($pid === 0) {
                $storage->locked(function () use ($storage, $id, $root, $internal, $transition): void {
                    $journal = ['id' => $id, 'slug' => 'example', 'previous' => ['theme_version' => 1], 'committed' => false];
                    $storage->writeJson('update-journal-'.$id, $journal);
                    if ($transition >= 1) {
                        rename($root.'/example', $internal.'/backup-'.$id);
                    }
                    if ($transition >= 2) {
                        rename($internal.'/stage', $root.'/example');
                    }
                    if ($transition >= 3) {
                        $storage->writeJson('installed-example', ['theme_version' => 2]);
                        $storage->signal();
                    }
                    if ($transition >= 4) {
                        $storage->writeJson('update-journal-'.$id, [...$journal, 'committed' => true]);
                    }
                    posix_kill(getmypid(), SIGKILL);
                });
                exit(99);
            }
            pcntl_waitpid($pid, $status);
            $this->assertTrue(pcntl_wifsignaled($status));
            $storage->locked(function () use ($storage, $root, $transition): void {
                $this->assertSame($transition === 4 ? 'v2' : 'v1', file_get_contents($root.'/example/value'));
                $this->assertSame($transition === 4 ? 2 : 1, $storage->readJson('installed-example')['theme_version']);
            });
            $storage->locked(static fn () => null);
            $this->assertSame([], glob($internal.'/update-journal-*.json'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_uncommitted_swap_is_restored_before_next_storage_operation(): void
    {
        $root = storage_path('framework/testing/update-recovery-'.bin2hex(random_bytes(8)));
        try {
            $storage = new ThemeStorage($root);
            $id = str_repeat('a', 24);
            $internal = $storage->internal();
            File::makeDirectory($internal.'/backup-'.$id);
            file_put_contents($internal.'/backup-'.$id.'/old', 'v1');
            File::makeDirectory($root.'/example');
            file_put_contents($root.'/example/new', 'v2');
            $storage->writeJson('installed-example', ['theme_version' => 2]);
            $storage->writeJson('update-journal-'.$id, ['id' => $id, 'slug' => 'example', 'previous' => ['theme_version' => 1], 'committed' => false]);
            $storage->locked(function () use ($root, $storage): void {
                $this->assertFileExists($root.'/example/old');
                $this->assertFileDoesNotExist($root.'/example/new');
                $this->assertSame(1, $storage->readJson('installed-example')['theme_version']);
            });
            $storage->locked(fn () => $this->assertFileExists($root.'/example/old'));
            $this->assertSame([], glob($internal.'/update-journal-*.json'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_committed_swap_retains_new_version_and_cleans_backup(): void
    {
        $root = storage_path('framework/testing/update-recovery-'.bin2hex(random_bytes(8)));
        try {
            $storage = new ThemeStorage($root);
            $id = str_repeat('b', 24);
            $internal = $storage->internal();
            File::makeDirectory($internal.'/backup-'.$id);
            File::makeDirectory($root.'/example');
            file_put_contents($root.'/example/new', 'v2');
            $storage->writeJson('installed-example', ['theme_version' => 2]);
            $storage->writeJson('update-journal-'.$id, ['id' => $id, 'slug' => 'example', 'previous' => ['theme_version' => 1], 'committed' => true]);
            $storage->locked(fn () => $this->assertFileExists($root.'/example/new'));
            $this->assertDirectoryDoesNotExist($internal.'/backup-'.$id);
            $this->assertSame(2, $storage->readJson('installed-example')['theme_version']);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
