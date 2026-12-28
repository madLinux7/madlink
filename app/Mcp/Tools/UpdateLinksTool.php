<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsLinks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_links')]
#[Description('Changes links, shows, hides or schedules them, puts them in a new order and switches UTM forwarding. Only the values you send change.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdateLinksTool extends MadlinkTool
{
    use EditsLinks;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'links' => $schema->array()->items($schema->object([
                'id' => $schema->string()->required(),
                ...$this->linkFields($schema),
            ])->withoutAdditionalProperties()),
            'order' => $schema->array()->items($schema->string())->description('The IDs of all links of the page in the new order'),
            'forward_utms' => $schema->boolean()->description('Whether UTM values of the page address are added to its links'),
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
        $links = array_column($this->currentLinks($input), null, 'id');
        foreach ($input['links'] ?? [] as $change) {
            $this->assertOnPage([$change['id']], $links);
            $links[$change['id']] = [...$links[$change['id']], ...$change];
        }
        if (isset($input['order'])) {
            $this->assertOnPage($input['order'], $links);
            if (array_diff(array_keys($links), $input['order']) !== [] || \count($input['order']) !== \count($links)) {
                throw new ToolRefusal('order has to name every link of the page exactly once: '.implode(', ', array_keys($links)));
            }
            $links = array_map(static fn (string $id): array => $links[$id], $input['order']);
        }
        if (array_intersect_key($input, ['links' => 0, 'order' => 0, 'forward_utms' => 0]) === []) {
            throw new ToolRefusal('Nothing to change: send links, order or forward_utms.');
        }
        [$revisions] = $this->saveLinks($input, array_values($links), array_intersect_key($input, ['forward_utms' => 0]));

        return ['changed' => array_column($input['links'] ?? [], 'id'), 'revisions' => $revisions];
    }
}
