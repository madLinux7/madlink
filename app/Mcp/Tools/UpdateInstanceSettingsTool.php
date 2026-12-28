<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\GlobalSetting;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_instance_settings')]
#[Description('Changes settings of the instance. Only the values you send change. Switching central_legal_text_management changes the privacy policies of the pages that get_instance_settings lists.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateInstanceSettingsTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            ...array_fill_keys(array_column(GlobalSetting::cases(), 'value'), $schema->boolean()),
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
        $settings = array_diff_key($input, ['limits' => 0]);
        // The REST API takes the switches only as a complete set.
        $stored = $settings === [] ? [] : $this->rest('GET', 'settings/global')['stored'];

        return $this->rest('PUT', 'settings/global', [...$stored, ...$input]);
    }
}
