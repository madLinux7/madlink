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

#[Name('move_employee')]
#[Description('Moves an employee to another account. The employee loses all page access, is signed out everywhere and is disabled unless other rights remain.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class MoveEmployeeTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The employee')->required(),
            'account_owner_id' => $schema->string()->description('The new account')->required(),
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
        $employee = $this->rest('PUT', 'accounts/'.rawurlencode($input['id']).'/membership', ['owner_user_id' => $input['account_owner_id']]);

        return array_intersect_key($employee, array_flip(['id', 'account_owner_id', 'is_active', 'account_version']));
    }
}
