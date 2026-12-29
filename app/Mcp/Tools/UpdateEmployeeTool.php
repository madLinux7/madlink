<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsPageAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_employee')]
#[Description('Enables or disables an employee of the own account and changes the access to the pages you send. For other accounts use update_account. The access to all other pages stays. An employee without any access is disabled. Rights the person holds beyond this token stay as they are, so compare the result with what you asked for.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateEmployeeTool extends MadlinkTool
{
    use EditsPageAccess;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'account_version' => $schema->integer()->description('From list_employees')->required(),
            'is_active' => $schema->boolean(),
            'page_access' => $this->pageAccessSchema($schema)->description('Only the pages to change, and on them only the areas to change'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ManageEmployees;
    }

    #[Override]
    protected function run(array $input): array
    {
        $employee = array_find($this->rest('GET', 'employees'), static fn (array $employee): bool => $employee['id'] === $input['id'])
            ?? throw new ToolRefusal('The account has no employee with this ID. Call list_employees.');
        $saved = $this->rest('PUT', 'employees/'.$employee['id'].'/permissions', [
            ...array_intersect_key($input, ['account_version' => 0, 'is_active' => 0]),
            'page_access' => $this->mergePageAccess($employee['page_access'], $input['page_access'] ?? []),
        ]);

        return [...$saved, 'page_access' => $this->withoutRowIds($saved['page_access'])];
    }
}
