<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LegalInfrastructure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LegalInfrastructureService
{
    public function __construct(private LegalService $legalService, private LegalInfrastructureState $state) {}

    public function snapshot(): LegalInfrastructureSnapshot
    {
        return $this->state->snapshot();
    }

    /** @param array<string, mixed> $data */
    public function write(array $data): LegalInfrastructureSnapshot
    {
        return DB::transaction(function () use ($data): LegalInfrastructureSnapshot {
            $this->state->lock();
            $snapshot = $this->snapshot();
            if (! $snapshot->enabled) {
                throw new AccessDeniedHttpException('Central legal text management is disabled.');
            }
            if ($snapshot->revision !== (int) $data['revision']) {
                throw new ConflictHttpException('The infrastructure revision changed. Reload before saving.');
            }
            foreach ($data['categories'] as $scope => $config) {
                LegalInfrastructure::query()->whereKey($scope)->update(['config' => $config]);
            }
            $this->state->advance();
            $snapshot = $this->snapshot();
            $this->legalService->refreshInfrastructure($snapshot);

            return $snapshot;
        }, 5);
    }
}
