<?php

declare(strict_types=1);

namespace App\Console\Commands\database;

use App\Services\DatabaseRefreshCopyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature(
    'database:copy-to-fresh-db {--force : Replace the configured SQLite database with a fresh copy of its backup}',
)]
#[Description('Rebuild the configured SQLite database from backup_database.sqlite')]
class CopyDatabaseToFreshDatabase extends Command
{
    public function handle(DatabaseRefreshCopyService $databaseRefreshCopy): int
    {
        if (! $this->option('force')) {
            $this->error('This command replaces the configured SQLite database. Re-run it with --force.');

            return self::FAILURE;
        }

        try {
            $result = $databaseRefreshCopy->copy();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(
            "Copied {$result['rows']} rows from {$result['source']} to {$result['target']} across {$result['tables']} tables.",
        );

        return self::SUCCESS;
    }
}
