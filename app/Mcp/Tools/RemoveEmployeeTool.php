<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('remove_employee')]
#[Description('Deletes the user account of an employee of the own account for good. For other accounts use delete_account. To block the sign-in only, use update_employee with is_active.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class RemoveEmployeeTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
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
        $this->rest('DELETE', 'employees/'.rawurlencode($input['id']));

        return ['removed' => $input['id']];
    }
}
