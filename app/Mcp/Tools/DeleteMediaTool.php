<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\NamesAffectedPages;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('delete_media')]
#[Description('Deletes files from the media library for good and removes them from the pages that use them. For files in use, name the affected pages.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class DeleteMediaTool extends MadlinkTool
{
    use NamesAffectedPages;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'media_ids' => $schema->array()->min(1)->max(100)->items($schema->string())->required(),
            'affected_page_ids' => $schema->array()->items($schema->string())->description('The IDs of exactly the pages that use the files'),
            'page' => $schema->string()->description('Address (slug) of a page of another account, to delete from the library of that account'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteMedia;
    }

    #[Override]
    protected function run(array $input): array
    {
        $library = isset($input['page']) ? $this->pagePath($input['page'], 'media') : 'account/media';
        $preview = $this->rest('POST', $library.'/deletion-preview', ['ids' => $input['media_ids']]);
        $pages = array_column(array_merge(...array_column($preview['items'], 'pages')), null, 'id');
        $this->assertPagesNamed($pages, $input['affected_page_ids'] ?? [], 'These files are used on pages, which would lose them');
        $this->rest('DELETE', $library, ['ids' => $input['media_ids'], 'confirmation' => $preview['confirmation']]);

        return ['deleted' => $input['media_ids'], 'changed_pages' => array_column($pages, 'slug')];
    }
}
