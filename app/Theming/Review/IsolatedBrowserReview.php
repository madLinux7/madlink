<?php

declare(strict_types=1);

namespace App\Theming\Review;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Runs only inside the network-disabled checker; fulfills a closed resource map in memory. */
final class IsolatedBrowserReview
{
    /** @param array<string, array{body: string, type: string}> $resources */
    public function capture(string $html, array $resources, string $output): void
    {
        foreach ($resources as &$resource) {
            $resource['body'] = base64_encode($resource['body']);
        }
        unset($resource);
        $process = new Process([
            'node',
            base_path('docker/theme-checker/browser.cjs'),
            (string) config('scraper.chromium_path', 'chromium-browser'),
        ]);
        $process->setInput(json_encode([
            'html' => $html,
            'resources' => $resources,
            'output' => $output,
        ], JSON_THROW_ON_ERROR));
        $process->setTimeout(25);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException(basename($output).': '.$process->getErrorOutput());
        }
    }
}
