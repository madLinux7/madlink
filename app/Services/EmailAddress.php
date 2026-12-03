<?php

declare(strict_types=1);

namespace App\Services;

final class EmailAddress
{
    public static function configureSqlite(\PDO $connection): void
    {
        $connection->sqliteCreateFunction(
            'madlink_normalize_email',
            self::normalize(...),
            1,
            \PDO::SQLITE_DETERMINISTIC,
        );
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }
}
