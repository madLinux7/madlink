<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use Throwable;

class DatabaseRefreshCopyService
{
    /**
     * @return array{source: string, target: string, tables: int, rows: int}
     */
    public function copy(): array
    {
        [$source, $target] = $this->resolvePaths();
        $staging = $this->createStagingPath($target);

        try {
            $this->migrateStagingDatabase($staging);

            $sourceConnection = $this->connect($source);
            $stagingConnection = $this->connect($staging);
            $tables = $this->assertCompatibleTables($sourceConnection, $stagingConnection);
            $rows = $this->copyTables($sourceConnection, $stagingConnection, $tables);

            $this->assertCopiedDataIsValid($sourceConnection, $stagingConnection, $tables);
            $this->replaceTarget($staging, $target);

            return [
                'source' => $source,
                'target' => $target,
                'tables' => count($tables),
                'rows' => $rows,
            ];
        } catch (Throwable $exception) {
            if (is_file($staging)) {
                unlink($staging);
            }

            throw $exception;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvePaths(): array
    {
        if (config('database.default') !== 'sqlite') {
            throw new LogicException('The database refresh copy command only supports the SQLite connection.');
        }

        $target = config('database.connections.sqlite.database');
        if (! is_string($target) || $target === '' || $target === ':memory:' || str_contains($target, 'mode=memory')) {
            throw new LogicException('The configured SQLite database must be a file path.');
        }

        $directory = dirname($target);
        if (! is_dir($directory) || ! is_writable($directory)) {
            throw new LogicException("The target directory is not writable: {$directory}");
        }

        $source = $directory.DIRECTORY_SEPARATOR.'backup_database.sqlite';
        if (! is_file($source) || ! is_readable($source)) {
            throw new LogicException("The backup database is missing or unreadable: {$source}");
        }

        if (realpath($source) === realpath($target)) {
            throw new LogicException('The backup database and target database must be different files.');
        }

        return [$source, $target];
    }

    private function createStagingPath(string $target): string
    {
        $staging = tempnam(dirname($target), '.madlink-refresh-');
        if ($staging === false || ! unlink($staging)) {
            throw new LogicException('Unable to create a staging database file.');
        }

        return $staging;
    }

    private function migrateStagingDatabase(string $staging): void
    {
        $originalDatabase = config('database.connections.sqlite.database');

        try {
            Config::set('database.connections.sqlite.database', $staging);
            DB::purge('sqlite');

            if (
                Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true, '--no-interaction' => true])
                !== 0
            ) {
                throw new LogicException('Unable to migrate the staging database.');
            }
        } finally {
            Config::set('database.connections.sqlite.database', $originalDatabase);
            DB::purge('sqlite');
        }
    }

    private function connect(string $path): PDO
    {
        $connection = new PDO('sqlite:'.$path);
        EmailAddress::configureSqlite($connection);
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $connection;
    }

    /**
     * @return list<string>
     */
    private function assertCompatibleTables(PDO $source, PDO $staging): array
    {
        $sourceTables = $this->applicationTables($source);
        $stagingTables = $this->applicationTables($staging);

        if ($sourceTables !== $stagingTables) {
            throw new LogicException('The backup database tables do not match the fresh schema.');
        }

        foreach ($sourceTables as $table) {
            $sourceColumns = $this->columnsFor($source, $table);
            $stagingColumns = $this->columnsFor($staging, $table);
            sort($sourceColumns);
            sort($stagingColumns);

            if ($sourceColumns !== $stagingColumns) {
                throw new LogicException(
                    "The backup database columns do not match the fresh schema for table {$table}.",
                );
            }
        }

        return $sourceTables;
    }

    /**
     * @param  list<string>  $tables
     */
    private function copyTables(PDO $source, PDO $staging, array $tables): int
    {
        $staging->exec('PRAGMA foreign_keys = OFF');
        $staging->beginTransaction();

        try {
            $rows = 0;

            foreach ($tables as $table) {
                $staging->exec("DELETE FROM {$this->quoteIdentifier($table)}");
                $columns = $this->columnsFor($staging, $table);
                $quotedColumns = implode(', ', array_map($this->quoteIdentifier(...), $columns));
                $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                $insert = $staging->prepare(
                    "INSERT INTO {$this->quoteIdentifier($table)} ({$quotedColumns}) VALUES ({$placeholders})",
                );
                $records = $source->query("SELECT {$quotedColumns} FROM {$this->quoteIdentifier($table)}");

                while ($record = $records->fetch(PDO::FETCH_ASSOC)) {
                    $insert->execute(array_values($record));
                    $rows++;
                }
            }

            $staging->commit();
        } catch (Throwable $exception) {
            $staging->rollBack();

            throw $exception;
        } finally {
            $staging->exec('PRAGMA foreign_keys = ON');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $tables
     */
    private function assertCopiedDataIsValid(PDO $source, PDO $staging, array $tables): void
    {
        foreach ($tables as $table) {
            $sourceCount = (int) $source->query("SELECT COUNT(*) FROM {$this->quoteIdentifier($table)}")->fetchColumn();
            $stagingCount = (int) $staging
                ->query("SELECT COUNT(*) FROM {$this->quoteIdentifier($table)}")
                ->fetchColumn();

            if ($sourceCount !== $stagingCount) {
                throw new LogicException("Copied row count does not match for table {$table}.");
            }
        }

        if ($staging->query('PRAGMA foreign_key_check')->fetch() !== false) {
            throw new LogicException('The copied database has foreign key violations.');
        }
    }

    private function replaceTarget(string $staging, string $target): void
    {
        if (! rename($staging, $target)) {
            throw new LogicException('Unable to replace the target database with the validated staging database.');
        }
    }

    /**
     * @return list<string>
     */
    private function applicationTables(PDO $connection): array
    {
        $tables = $connection
            ->query(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name != 'migrations' AND name NOT LIKE 'sqlite_%' ORDER BY name",
            )
            ->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_map(static fn (mixed $table): string => (string) $table, $tables));
    }

    /**
     * @return list<string>
     */
    private function columnsFor(PDO $connection, string $table): array
    {
        $columns = $connection
            ->query("PRAGMA table_info({$this->quoteIdentifier($table)})")
            ->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(static fn (array $column): string => $column['name'], $columns));
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
