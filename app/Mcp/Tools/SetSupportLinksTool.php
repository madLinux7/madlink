<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Rules\SupportLinkValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('set_support_links')]
#[Description('Replaces the ordered list of support entries (donation services and crypto addresses) of a page. Read the current list with get_page first and send all entries that should stay.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class SetSupportLinksTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'support_links' => $schema->array()->required()->items($schema->object([
                'platform' => $schema->string()->enum(SupportLinkValue::PLATFORMS)->required(),
                'url' => $schema->string()->description('Web address of the service, or the plain crypto address without a name or a prefix like bitcoin:')->required(),
            ])->withoutAdditionalProperties()),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteSupport;
    }

    #[Override]
    protected function run(array $input): array
    {
        [$revisions] = $this->save($input, 'support', ['support_links' => $input['support_links']]);

        return ['revisions' => $revisions];
    }
}
