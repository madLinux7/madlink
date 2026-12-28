<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsPageAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('list_employees')]
#[Description('Lists the employees of the account with their access per page, and the invitations of the account.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListEmployeesTool extends MadlinkTool
{
    use EditsPageAccess;

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ManageEmployees;
    }

    #[Override]
    protected function run(array $input): array
    {
        $accountId = $this->rest('GET', 'me')['id'];

        return [
            'employees' => array_map(
                fn (array $employee): array => [...$employee, 'page_access' => $this->withoutRowIds($employee['page_access'])],
                $this->rest('GET', 'employees'),
            ),
            'invitations' => array_values(array_filter(
                $this->rest('GET', 'invitations'),
                static fn (array $invitation): bool => $invitation['account_owner_id'] === $accountId,
            )),
        ];
    }
}
