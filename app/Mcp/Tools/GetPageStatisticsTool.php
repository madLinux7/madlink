<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_page_statistics')]
#[Description('Returns views, clicks, clicks per link, countries, referrers and UTM values of a page. Default: the last 30 days.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetPageStatisticsTool extends MadlinkTool
{
    private const array SECTIONS = ['overview', 'clicks', 'countries', 'referrers', 'utms'];

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'from' => $schema->string()->format('date'),
            'to' => $schema->string()->format('date'),
            'sections' => $schema->array()->items($schema->string()->enum(self::SECTIONS))->description('Default: all'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ReadStatistics;
    }

    #[Override]
    protected function run(array $input): array
    {
        $period = array_intersect_key($input, ['from' => 0, 'to' => 0]);
        if (\count($period) === 2 && $period['from'] > $period['to']) {
            throw new ToolRefusal('from has to be before to.');
        }
        $data = [];
        foreach ($input['sections'] ?? self::SECTIONS as $section) {
            $data += $this->rest('GET', $this->pagePath($input['page'], 'analytics/'.$section), $period);
        }
        if (isset($data['links'])) {
            $data['links'] = array_map(static fn (array $link): array => array_diff_key($link, ['url' => 0]), $data['links']);
        }
        $trusted = array_intersect_key($data, array_flip(['period', 'page_views', 'link_clicks', 'daily', 'links', 'countries']));
        $foreign = array_diff_key($data, $trusted);

        return [...$trusted, ...($foreign === [] ? [] : ['untrusted' => $this->untrusted($foreign)])];
    }
}
