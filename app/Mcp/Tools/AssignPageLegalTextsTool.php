<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('assign_page_legal_texts')]
#[Description('Sets the legal texts of a page, at most one per type. Texts you leave out are removed from the page.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class AssignPageLegalTextsTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'legal_text_ids' => $schema->array()->items($schema->string())->description('IDs from get_legal_texts')->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::AssignLegalTexts;
    }

    #[Override]
    protected function run(array $input): array
    {
        [$revisions, $page] = $this->save($input, 'legal', ['ids' => $input['legal_text_ids']]);

        return ['legal_text_ids' => $page['legal_ids'], 'revisions' => $revisions];
    }
}
