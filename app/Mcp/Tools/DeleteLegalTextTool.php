<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\NamesAffectedPages;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('delete_legal_text')]
#[Description('Deletes a legal text for good. An assigned text disappears from its pages. That needs the affected pages in the call and the right "Manage instance".')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class DeleteLegalTextTool extends MadlinkTool
{
    use NamesAffectedPages;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'affected_page_ids' => $schema->array()->items($schema->string())->description('The IDs of exactly the pages the text is assigned to'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::DeleteLegalTexts;
    }

    #[Override]
    protected function run(array $input): array
    {
        $path = 'legals/'.rawurlencode($input['id']);
        $text = $this->rest('GET', $path);
        if ($text['other_assigned_pages_count'] > 0) {
            throw new ToolRefusal("Nothing was deleted. The text is also used on {$text['other_assigned_pages_count']} pages this token does not reach. Delete it in the dashboard, or with a token that reaches them and holds the right \"Manage instance\".");
        }
        $named = $input['affected_page_ids'] ?? [];
        $this->assertPagesNamed($text['assigned_pages'], $named, 'The text is assigned to pages. Deleting it there needs the right "Manage instance"');
        $this->rest('DELETE', $path, $named === [] ? [] : ['force' => true, 'affected_page_ids' => $named]);

        return ['deleted' => $input['id'], 'changed_pages' => array_column($text['assigned_pages'], 'slug')];
    }
}
