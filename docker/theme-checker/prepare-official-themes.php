<?php

declare(strict_types=1);

use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Distribution\ThemeArchive;
use Illuminate\Support\Facades\File;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$source = $argv[1] ?? throw new RuntimeException('Supply the directory containing pinned commit archives. No network is used.');
$lock = json_decode(file_get_contents(base_path('tests/Fixtures/official-themes.lock.json')), true, flags: JSON_THROW_ON_ERROR);
$target = base_path('tests/Fixtures/official-themes');
File::ensureDirectoryExists($target);
foreach ($lock['entries'] as $entry) {
    $archive = $source.'/'.$entry['slug'].'-'.$entry['theme_version'].'.tar.gz';
    $bytes = file_get_contents($archive);
    $root = App\Theming\Distribution\CommitClient::archiveRoot($entry['repository_url'], $entry['commit']);
    if (App\Theming\Distribution\CommitClient::hashes((new ThemeArchive)->files($bytes, $root)) != $entry['files']) {
        throw new RuntimeException('Pinned commit inventory mismatch: '.$entry['slug']);
    }
    $path = $target.'/'.$entry['slug'];
    if (is_dir($path)) {
        $snapshot = ThemePackageSnapshot::capture($path);
        if ($snapshot->faults === [] && App\Theming\Distribution\CommitClient::hashes($snapshot->files) == $entry['files']) {
            continue;
        }
        throw new RuntimeException('Existing integration fixture differs from lock; preserve and inspect it before replacing: '.$path);
    }
    (new ThemeArchive)->extract($bytes, $root, $path);
}
echo "Pinned official packages prepared offline.\n";
