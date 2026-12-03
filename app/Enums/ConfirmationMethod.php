<?php

declare(strict_types=1);

namespace App\Enums;

enum ConfirmationMethod: string
{
    case Password = 'password';
    case Totp = 'totp';
    case RecoveryCode = 'recovery_code';
    case Passkey = 'passkey';
}
