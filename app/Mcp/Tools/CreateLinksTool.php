<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsLinks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('create_links')]
#[Description('Adds links to the end of a page. Icons are fetched automatically. For a thumbnail use set_page_image or create_image_upload with the ID from the result.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class CreateLinksTool extends MadlinkTool
{
    use EditsLinks;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'links' => $schema->array()->min(1)->required()->items($schema->object([
                ...$this->linkFields($schema),
                'title' => $schema->string()->max(255)->required(),
                'url' => $schema->string()->max(2048)->required(),
            ])->withoutAdditionalProperties()),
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
        $links = $this->currentLinks($input);
        $new = array_map(
            static fn (int $index, array $link): array => [...$link, 'client_key' => 'new-'.$index],
            array_keys($input['links']),
            $input['links'],
        );
        [$revisions, $page] = $this->saveLinks($input, [...$links, ...$new]);

        return [
            'created' => array_map(
                static fn (array $link): array => ['id' => $link['id'], 'title' => $link['title']],
                \array_slice($page['links'], \count($links)),
            ),
            'revisions' => $revisions,
        ];
    }
}
