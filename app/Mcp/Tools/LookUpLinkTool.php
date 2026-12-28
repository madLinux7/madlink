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

#[Name('look_up_link')]
#[Description('Reads the title and the preview image address of a website, for example before create_links. Changes nothing.')]
#[IsReadOnly]
#[IsOpenWorld(true)]
final class LookUpLinkTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'url' => $schema->string()->max(2048)->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteLinks;
    }

    #[Override]
    protected function run(array $input): array
    {
        $metadata = $this->rest('POST', $this->pagePath($input['page'], 'links/metadata'), ['url' => $input['url']]);

        return ['untrusted' => $this->untrusted(['title' => $metadata['title'], 'image_url' => $metadata['thumbnail']['url'] ?? null])];
    }
}
