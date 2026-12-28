<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\CompactsLinks;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_page')]
#[Description('Returns the content of a page and the versions that every change needs. Values missing on a link are the defaults: visible, centered title, icon top-left.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetPageTool extends MadlinkTool
{
    use CompactsLinks;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'areas' => $schema->array()
                ->items($schema->string()->enum(Page::CONTENT_AREAS))
                ->description('Parts to read. Default: all but the links, of which only the number is returned'),
            'links_offset' => $schema->integer()->min(0)->description('Skips this many links, for pages with more than 200'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ViewPage;
    }

    #[Override]
    protected function run(array $input): array
    {
        $areas = $input['areas'] ?? array_diff(Page::CONTENT_AREAS, ['links']);
        $page = $this->rest('GET', $this->pagePath($input['page']));
        $may = $page['permissions'];
        $readable = array_filter($areas, static fn (string $area): bool => $area === 'legal' || $may[$area]['read']);

        return [
            'page' => $page['slug'],
            'id' => $page['id'],
            'url' => $page['public_url'],
            ...array_merge(...array_map(fn (string $area): array => match ($area) {
                'profile' => $this->profile($page),
                'design' => $this->design($page),
                'support' => ['support_links' => $page['support_links'] ?? []],
                'links' => $this->links($page, $input['links_offset'] ?? 0),
                'legal' => ['legal_text_ids' => $page['legal_ids']],
            }, array_values($readable))),
            ...($may['links']['read'] ? ['links_total' => \count($page['links'])] : []),
            // Only for what this result shows: a version stands for content the assistant has seen.
            'revisions' => array_intersect_key($page['revisions'], array_flip($readable)),
            ...($readable === $areas ? [] : ['no_access_to' => array_values(array_diff($areas, $readable))]),
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function profile(array $page): array
    {
        return [
            ...array_intersect_key($page, array_flip([
                'title', 'bio', 'social_links', 'seo_title', 'seo_description', 'is_published', 'legal_warnings',
            ])),
            'has_profile_image' => $page['image_url'] !== null,
            'has_share_image' => $page['og_image_url'] !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function design(array $page): array
    {
        return [
            ...array_intersect_key($page, array_flip(['theme', 'theme_faulty', 'theme_config', 'custom_css'])),
            'has_background_file' => $page['background_url'] !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function links(array $page, int $offset): array
    {
        return [
            'forward_utms' => $page['forward_utms'],
            'links' => array_map($this->compactLink(...), \array_slice($page['links'], $offset, 200)),
        ];
    }
}
