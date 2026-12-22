<?php

declare(strict_types=1);
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Distribution\CommitClient;

require dirname(__DIR__).'/vendor/autoload.php';

$lock = json_decode(file_get_contents(__DIR__.'/Fixtures/official-themes.lock.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($lock['entries'] as $entry) {
    $snapshot = ThemePackageSnapshot::capture(__DIR__.'/Fixtures/official-themes/'.$entry['slug']);
    if (
        $snapshot->faults !== []
        || CommitClient::hashes($snapshot->files) != $entry['files']
    ) {
        throw new RuntimeException(
            'Prepare the pinned official integration packages before PHPUnit: ./dex php docker/theme-checker/prepare-official-themes.php <commit-archive-directory>. Invalid fixture: '
            .$entry['slug'],
        );
    }
}
