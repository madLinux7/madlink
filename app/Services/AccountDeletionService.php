<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Invitation;
use App\Models\Media;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;

class AccountDeletionService
{
    /** @return array<string, mixed> */
    public function preview(User $account): array
    {
        $blockers = $account->isAccountOwner()
            ? [
                'pages' => Page::withoutGlobalScopes()
                    ->where('owner_user_id', $account->id)
                    ->orderBy('id')
                    ->get(['id', 'slug', 'title'])
                    ->toArray(),
                'media' => Media::query()
                    ->where('account_owner_id', $account->id)
                    ->orderBy('id')
                    ->get(['id', 'display_name', 'bytes'])
                    ->toArray(),
                'employees' => $account
                    ->employees()
                    ->orderBy('id')
                    ->get(['id', 'name', 'email', 'is_active'])
                    ->toArray(),
                'invitations' => Invitation::query()
                    ->where('account_owner_id', $account->id)
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->orderBy('id')
                    ->get(['id', 'email', 'expires_at'])
                    ->toArray(),
                'drafts' => TemporaryAsset::query()
                    ->where('account_owner_id', $account->id)
                    ->orderBy('id')
                    ->get(['id', 'page_id', 'kind', 'original_name', 'expires_at'])
                    ->toArray(),
            ] : [];

        return [
            'allowed' => ! $account->isSuperadmin() && collect($blockers)->every(fn (array $items): bool => $items === []),
            'blockers' => $blockers,
        ];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $blockers
     * @return list<string> one line per type with its count and the first 20 names
     */
    public static function describe(array $blockers): array
    {
        $lines = [];
        foreach (array_filter($blockers) as $type => $items) {
            $names = array_map(
                static fn (array $item): string => $item['slug'] ?? $item['display_name'] ?? $item['email'] ?? $item['original_name'] ?? $item['id'],
                \array_slice($items, 0, 20),
            );
            $lines[] = \sprintf('%s: %d (%s)', $type, \count($items), implode(', ', $names));
        }

        return $lines;
    }
}
