<?php

declare(strict_types=1);

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli' || getenv('MADLINK_SCREENSHOT_SEED') !== '1') {
    throw new RuntimeException('This helper only runs inside the isolated screenshot container.');
}

require '/app/vendor/autoload.php';

$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (
    ! $app->environment('local')
    || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== '/data/database.sqlite'
    || ! in_array(parse_url((string) config('app.url'), PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true)
) {
    throw new RuntimeException('Screenshot preparation requires the isolated local SQLite configuration.');
}

// Laravel registers the email-normalization function used by SQLite indexes.
if (DB::scalar('PRAGMA integrity_check') !== 'ok') {
    throw new RuntimeException('The copied SQLite database failed integrity_check.');
}

$user = User::query()
    ->where('role', AccountRole::Superadmin)
    ->where('is_active', true)
    ->orderBy('id')
    ->firstOrFail();

$password = Str::random(48);
$user->forceFill([
    'password' => $password,
    'locale' => 'en',
    'remember_token' => null,
    'two_factor_secret' => null,
    'two_factor_recovery_codes' => null,
    'two_factor_confirmed_at' => null,
    'two_factor_last_used_timestep' => null,
    'authentication_version' => $user->authentication_version + 1,
])->save();

$temporary = tempnam('/data', '.screenshot-login-');
if ($temporary === false) {
    throw new RuntimeException('Unable to create the private screenshot login file.');
}

try {
    $credentials = json_encode([
        'baseUrl' => rtrim((string) config('app.url'), '/'),
        'email' => $user->email,
        'password' => $password,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

    if (
        file_put_contents($temporary, $credentials.PHP_EOL) === false
        || ! chmod($temporary, 0o600)
        || ! rename($temporary, '/data/screenshot-login.json')
    ) {
        throw new RuntimeException('Unable to save the private screenshot login file.');
    }
} finally {
    if (is_file($temporary)) {
        unlink($temporary);
    }
}

fwrite(STDOUT, "Prepared the cloned superadmin login for screenshot capture.\n");
