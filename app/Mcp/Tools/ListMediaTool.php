<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\MediaCategory;
use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('list_media')]
#[Description('Lists the files of the media library, newest first, and the pages that use them.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListMediaTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(255)->description('Part of the file name'),
            'category' => $schema->string()->enum(['all', ...array_column(MediaCategory::cases(), 'value')])->description('Where the files are used. Not together with page'),
            'page' => $schema->string()->description('Address (slug) of a page of another account, to list the library of that account'),
            'page_number' => $schema->integer()->min(1),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ReadMedia;
    }

    #[Override]
    protected function run(array $input): array
    {
        if (isset($input['page'], $input['category'])) {
            throw new ToolRefusal('Send either page or category.');
        }
        $data = $this->rest('GET', isset($input['page']) ? $this->pagePath($input['page'], 'media') : 'account/media', [
            ...array_intersect_key($input, ['search' => 0, 'category' => 0]),
            'page' => $input['page_number'] ?? 1,
        ]);

        return [
            'files' => array_map(static fn (array $file): array => [
                ...array_intersect_key($file, array_flip(['id', 'display_name', 'mime_type', 'bytes', 'width', 'height', 'unused', 'can_delete'])),
                'used_on' => array_map(
                    static fn (array $usage): array => ['page' => $usage['slug'], ...array_intersect_key($usage, ['page_id' => 0, 'link_id' => 0, 'kind' => 0])],
                    $file['usages'],
                ),
            ], $data['items']),
            'pagination' => $data['pagination'],
        ];
    }
}
