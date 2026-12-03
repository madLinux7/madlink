<?php

declare(strict_types=1);
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeInstaller;
use Illuminate\Contracts\Console\Kernel;
use Tests\Concerns\ThemePackages;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require dirname(__DIR__).'/Concerns/ThemePackages.php';

final class ThemeUpdateProcess
{
    use ThemePackages;

    public function run(string $root): void
    {
        config(['theming.path' => $root]);
        $this->fakeCatalog([$this->entry('example', 1), $this->entry('example', 2)]);
        app(ThemeCatalog::class)->refresh();
        $snapshot = ThemePackageSnapshot::capture($root.'/example');
        app(ThemeInstaller::class)->update('example', 2, str_repeat('a', 40), $snapshot->revision, false);
    }
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    (new ThemeUpdateProcess)->run($argv[1]);
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(42);
}
