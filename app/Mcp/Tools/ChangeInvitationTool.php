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

#[Name('change_invitation')]
#[Description('Sends an invitation again with a new link that is valid for 7 days, or revokes it.')]
#[IsDestructive(false)]
#[IsOpenWorld(true)]
final class ChangeInvitationTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'action' => $schema->string()->enum(['resend', 'revoke'])->required(),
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
        $path = 'invitations/'.rawurlencode($input['id']);

        return $input['action'] === 'resend' ? $this->rest('POST', $path.'/resend') : $this->rest('DELETE', $path);
    }
}
