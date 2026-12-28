<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

trait DescribesAccounts
{
    /**
     * @param  array<string, mixed>  $account
     * @return array<string, mixed>
     */
    private function permissions(array $account): array
    {
        return [
            'legal_texts' => $account['global_legal_capabilities'],
            'instance_wide_legal_texts' => $account['global_instance_wide_legals_capabilities']['edit'],
            'infrastructure_details' => $account['global_infrastructure_capabilities']['edit'],
            'themes' => $account['global_theme_capabilities'],
        ];
    }
}
