<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\LegalType;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_legal_texts')]
#[Description('Lists the legal texts with missing details and the pages they are assigned to. With id it returns the content of one text.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetLegalTextsTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string(),
            'type' => $schema->string()->enum(LegalType::class)->description('Limits the list'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ReadLegalTexts;
    }

    #[Override]
    protected function run(array $input): array
    {
        if (isset($input['id'])) {
            $text = $this->rest('GET', 'legals/'.rawurlencode($input['id']));

            return array_filter(
                array_diff_key($text, array_flip(['permissions', 'canonical_path', $text['content_markdown'] === null ? '' : 'content_html'])),
                static fn (mixed $value): bool => $value !== null,
            );
        }

        return ['legal_texts' => array_map(static fn (array $text): array => [
            ...array_intersect_key($text, array_flip(['id', 'type', 'name', 'is_external', 'instance_wide', 'other_assigned_pages_count'])),
            'assigned_pages' => array_column($text['assigned_pages'], 'slug'),
            'warnings' => $text['completeness']['warnings'],
        ], $this->rest('GET', 'legals', array_intersect_key($input, ['type' => 0])))];
    }
}
