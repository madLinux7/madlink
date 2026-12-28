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

#[Name('delete_account')]
#[Description('Deletes an account for good. It must not have pages, files, employees or open invitations. The account of the superadmin cannot be deleted.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class DeleteAccountTool extends MadlinkTool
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
        return ToolRight::ManageInstance;
    }

    #[Override]
    protected function run(array $input): array
    {
        $this->rest('DELETE', 'accounts/'.rawurlencode($input['id']));

        return ['deleted' => $input['id']];
    }
}
