<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Laravel\Passkeys\Passkey as LaravelPasskey;

class Passkey extends LaravelPasskey
{
    use HasUlids;
}
