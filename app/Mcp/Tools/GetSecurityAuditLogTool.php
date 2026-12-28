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

#[Name('get_security_audit_log')]
#[Description('Lists security events of the instance, newest first. Events about passwords, two-factor sign-in and passkeys are left out.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetSecurityAuditLogTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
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
        return $this->rest('GET', 'audits', ['page' => $input['page_number'] ?? 1]);
    }
}
