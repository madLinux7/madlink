<?php

declare(strict_types=1);

namespace App\Console\Commands\audit;

use App\Models\SecurityAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:prune')]
#[Description('Prune security audit entries older than the configured retention period')]
class PruneSecurityAudits extends Command
{
    public function handle(): int
    {
        $days = (int) config('madlink.audit_retention_days', 400);
        $deleted = SecurityAudit::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Pruned {$deleted} security audit entries.");

        return self::SUCCESS;
    }
}
