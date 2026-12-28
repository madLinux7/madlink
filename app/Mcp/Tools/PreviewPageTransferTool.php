<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('preview_page_transfer')]
#[Description('Shows what moving a page to another account would move and remove, and what blocks it. Changes nothing. The confirmation in the result is needed for transfer_page.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class PreviewPageTransferTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_id' => $schema->string()->required(),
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
        return $this->rest('POST', 'page-assignments/'.rawurlencode($input['page_id']).'/preview', ['owner_user_id' => $input['account_owner_id']]);
    }
}
