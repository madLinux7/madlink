<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\AccountRole;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsPageAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('send_invitation')]
#[Description('Sends an invitation by email. An employee needs access to at least one page. The permissions cannot be changed afterwards, only by revoking the invitation and sending a new one.')]
#[IsDestructive(false)]
#[IsOpenWorld(true)]
final class SendInvitationTool extends MadlinkTool
{
    use EditsPageAccess;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'email' => $schema->string()->max(255)->required(),
            'locale' => $schema->string()->enum(['de', 'en'])->description('Language of the email')->required(),
            'role' => $schema->string()->enum([AccountRole::Employee, AccountRole::Owner])->description('owner creates an own account and needs the right "Manage instance"')->required(),
            'account_owner_id' => $schema->string()->description('Account the employee joins. Default: the own account'),
            'page_access' => $this->pageAccessSchema($schema)->description('Only for employees'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::Invite;
    }

    #[Override]
    protected function run(array $input): array
    {
        if ($input['role'] === AccountRole::Employee->value) {
            $input['account_owner_id'] ??= $this->rest('GET', 'me')['id'];
        }

        return $this->rest('POST', 'invitations', [
            ...$input,
            'page_access' => $this->mergePageAccess([], $input['page_access'] ?? []),
        ]);
    }
}
