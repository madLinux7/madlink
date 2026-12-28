<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('transfer_page')]
#[Description('Moves a page with its files to another account. Employees lose their access to it. Show the user the result of preview_page_transfer first.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class TransferPageTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_id' => $schema->string()->required(),
            'account_owner_id' => $schema->string()->description('The new account')->required(),
            'confirmation' => $schema->string()->description('From preview_page_transfer')->required(),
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
        $path = 'page-assignments/'.rawurlencode($input['page_id']);
        $target = ['owner_user_id' => $input['account_owner_id']];
        if ($this->rest('POST', $path.'/preview', $target)['confirmation'] !== $input['confirmation']) {
            throw new ToolRefusal('Nothing was moved, because the confirmation is outdated or wrong. Call preview_page_transfer again and show the user the result.');
        }
        $this->rest('PUT', $path, [...$target, 'confirmation' => $input['confirmation']]);

        return ['transferred' => $input['page_id'], 'account_owner_id' => $input['account_owner_id']];
    }
}
