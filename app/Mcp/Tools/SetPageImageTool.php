<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\PageImageSlot;
use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('set_page_image')]
#[Description('Puts a library file or an image from a web address into a place on the page, or empties the place. Profile images have to be square. SVG files are accepted only through create_image_upload.')]
#[IsDestructive(false)]
#[IsOpenWorld(true)]
final class SetPageImageTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'slot' => $schema->string()->enum(PageImageSlot::class)->description('og-image is the share image')->required(),
            'link_id' => $schema->string()->description('Only for link-thumbnail, and required there'),
            'media_id' => $schema->string()->description('File from list_media'),
            'url' => $schema->string()->max(2048)->description('Web address of the image'),
            'remove' => $schema->boolean()->description('true empties the place'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::PlaceImages;
    }

    #[Override]
    protected function run(array $input): array
    {
        $remove = $input['remove'] ?? false;
        $source = array_intersect_key($input, ['media_id' => 0, 'url' => 0]);
        if (\count($source) + (int) $remove !== 1) {
            throw new ToolRefusal('Send exactly one of media_id, url and remove.');
        }
        $data = $this->rest(
            $remove ? 'DELETE' : 'POST',
            $this->pagePath($input['page'], 'images/'.$input['slot']),
            [...array_intersect_key($input, ['revisions' => 0, 'link_id' => 0]), ...$source],
        );

        return [
            'revisions' => [...$input['revisions'], ...$data['revisions']],
            ...($data['outdated_revisions'] === [] ? [] : ['read_again' => $data['outdated_revisions']]),
        ];
    }
}
