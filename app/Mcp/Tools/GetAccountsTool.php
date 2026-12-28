<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\AccountRole;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\DescribesAccounts;
use App\Mcp\Tools\Concerns\EditsPageAccess;
use App\Services\AccountDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_accounts')]
#[Description('Lists all accounts and users of the instance and the invitations of account owners. With id it returns one account with permissions, page access, version, limits and what blocks its deletion.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetAccountsTool extends MadlinkTool
{
    use DescribesAccounts, EditsPageAccess;

    private const int PER_PAGE = 50;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string(),
            'search' => $schema->string()->description('Part of a name or email address'),
            'page_number' => $schema->integer()->min(1),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ManageInstance;
    }

    #[Override]
    protected function run(array $input): array
    {
        if (isset($input['id'])) {
            return $this->account(rawurlencode($input['id']));
        }
        $accounts = array_filter(
            $this->rest('GET', 'accounts'),
            static fn (array $account): bool => mb_stripos($account['name'].' '.$account['email'], $input['search'] ?? '') !== false,
        );

        return [
            'accounts' => array_map(
                static fn (array $account): array => array_intersect_key($account, array_flip(['id', 'name', 'email', 'role', 'account_owner_id', 'is_active'])),
                \array_slice($accounts, (($input['page_number'] ?? 1) - 1) * self::PER_PAGE, self::PER_PAGE),
            ),
            'pagination' => ['total' => \count($accounts), 'per_page' => self::PER_PAGE],
            'owner_invitations' => array_values(array_filter(
                $this->rest('GET', 'invitations'),
                static fn (array $invitation): bool => $invitation['role'] === AccountRole::Owner->value,
            )),
        ];
    }

    /** @return array<string, mixed> */
    private function account(string $id): array
    {
        $account = $this->rest('GET', 'accounts/'.$id);
        $deletion = $this->rest('GET', "accounts/{$id}/deletion-preview");

        return [
            ...array_intersect_key($account, array_flip(['id', 'name', 'email', 'role', 'account_owner_id', 'is_active', 'account_version'])),
            'permissions' => $this->permissions($account),
            ...($account['role'] === AccountRole::Employee->value ? ['page_access' => $this->withoutRowIds($account['page_access'])] : [
                'pages' => $deletion['blockers']['pages'],
                'limits' => $this->rest('GET', "accounts/{$id}/limits")['quotas'],
            ]),
            'can_be_deleted' => $deletion['allowed'],
            'deletion_blocked_by' => AccountDeletionService::describe($deletion['blockers']),
        ];
    }
}
