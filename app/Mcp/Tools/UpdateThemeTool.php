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

#[Name('update_theme')]
#[Description('Updates an installed theme. Pages with this theme change at once. overwrite_local_changes discards files that were changed on the server.')]
#[IsDestructive]
#[IsOpenWorld(true)]
final class UpdateThemeTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->required(),
            'update' => $schema->object([
                'theme_version' => $schema->integer()->required(),
                'catalog_revision' => $schema->string()->required(),
                'fingerprint' => $schema->string()->required(),
            ])->withoutAdditionalProperties()->description('The update object from list_themes')->required(),
            'overwrite_local_changes' => $schema->boolean(),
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
        $data = $this->rest('POST', 'themes/updates/'.rawurlencode($input['slug']).'/apply', [
            ...$input['update'],
            'overwrite_local_changes' => $input['overwrite_local_changes'] ?? false,
        ]);
        $result = array_find($data['state']['results'], static fn (array $result): bool => $result['slug'] === $input['slug']);
        if (! \in_array($result['code'] ?? null, ['updated', 'already_current'], true)) {
            throw new ToolRefusal('The theme was not updated. Reason: '.($result['code'] ?? 'unknown').'.');
        }

        return ['theme' => $input['slug'], 'result' => $result['code']];
    }
}
