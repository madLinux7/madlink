<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\PageImageSlot;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('create_image_upload')]
#[Description('Creates a one-time address for an image on the computer of the user. Send the file with the returned command. It goes straight to its place on the page and into the library, and the answer contains the new versions. A rejected file does not use up the address. Profile images have to be square.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class CreateImageUploadTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'slot' => $schema->string()->enum(PageImageSlot::class)->description('og-image is the share image')->required(),
            'link_id' => $schema->string()->description('Only for link-thumbnail, and required there'),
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
        return $this->rest(
            'POST',
            $this->pagePath($input['page'], 'image-uploads/'.$input['slot']),
            array_intersect_key($input, ['revisions' => 0, 'link_id' => 0]),
        );
    }
}
