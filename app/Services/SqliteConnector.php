<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connectors\SQLiteConnector as LaravelSqliteConnector;
use PDO;

final class SqliteConnector extends LaravelSqliteConnector
{
    #[\Override]
    public function connect(array $config): PDO
    {
        $connection = parent::connect($config);
        EmailAddress::configureSqlite($connection);

        return $connection;
    }
}
