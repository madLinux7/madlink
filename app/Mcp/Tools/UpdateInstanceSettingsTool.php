<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\GlobalSetting;
use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_instance_settings')]
#[Description('Changes settings of the instance. Only the values you send change. The MCP server itself is switched on and off in the dashboard. Switching central_legal_text_management changes the privacy policies of the pages that get_instance_settings lists.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateInstanceSettingsTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            ...array_fill_keys(
                // An assistant that switched off the MCP server could not switch it on again.
                array_diff(array_column(GlobalSetting::cases(), 'value'), [GlobalSetting::McpServer->value]),
                $schema->boolean(),
            ),
            'limits' => $schema->object([
                'max_image_dimension' => $schema->integer()->description('Pixels, 200 to 16383'),
                'max_media_size' => $schema->integer()->min(1)->description('Bytes'),
            ])->withoutAdditionalProperties(),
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
        if ($input === []) {
            throw new ToolRefusal('Nothing to change: name at least one value.');
        }

        return $this->rest('PUT', 'settings/global', $input);
    }
}
