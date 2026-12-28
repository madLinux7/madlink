<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('list_themes')]
#[Description('Lists installed themes and the themes of the catalog, what may be done with them and which pages use them. With the right "Manage instance" it also shows available updates.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListThemesTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(160),
            'tag' => $schema->string()->max(96),
            'origin' => $schema->string()->enum(['official', 'community']),
            'installed' => $schema->boolean(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::None;
    }

    #[Override]
    protected function run(array $input): array
    {
        $data = $this->rest('GET', 'themes/marketplace', array_filter([
            'q' => $input['search'] ?? null,
            'tag' => $input['tag'] ?? null,
            'catalog_origin' => $input['origin'] ?? null,
        ]));
        $updates = $this->rest('GET', 'me')['navigation']['account_management']
            ? array_column($this->rest('GET', 'themes/updates')['candidates'], null, 'slug')
            : [];
        $themes = array_filter(
            array_merge(...array_values($data['groups'])),
            static fn (array $theme): bool => ! isset($input['installed']) || $input['installed'] === ($theme['installed'] !== null),
        );

        return [
            'catalog' => array_diff_key($data['catalog'], ['revision' => 0]),
            'themes' => array_values(array_map(fn (array $theme): array => $this->theme($theme, $updates[$theme['slug']] ?? null), $themes)),
            // Theme authors write these texts, not the operator of this instance.
            'untrusted' => $this->untrusted(array_column(array_map(static fn (array $theme): array => [
                'slug' => $theme['slug'],
                'texts' => [
                    'name' => $theme['name'],
                    'summary' => $theme['card']['summary'],
                    'tags' => array_column($theme['card']['tags'], 'label'),
                    'author' => $theme['card']['author'],
                ],
            ], $themes), 'texts', 'slug')),
        ];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @param  array<string, mixed>|null  $update
     * @return array<string, mixed>
     */
    private function theme(array $theme, ?array $update): array
    {
        return [
            'slug' => $theme['slug'],
            'origin' => $theme['origin'],
            'installed_version' => $theme['installed']['theme_version'] ?? null,
            'usable' => $theme['installed_valid'],
            'installable_version' => array_find($theme['versions'], static fn (array $version): bool => $version['can_install'])['theme_version'] ?? null,
            'can_uninstall' => $theme['actions']['uninstall'],
            ...($theme['usage'] === null ? [] : [
                'used_on' => array_column($theme['usage']['pages'], 'slug'),
                'used_on_pages_you_cannot_see' => $theme['usage']['foreign_usage'],
            ]),
            ...($update === null ? [] : [
                'update' => [
                    'theme_version' => $update['target_version'],
                    'catalog_revision' => $update['catalog_revision'],
                    'fingerprint' => $update['fingerprint'],
                ],
                'update_possible' => $update['can_apply'],
                'update_notice' => $update['reason'],
            ]),
        ];
    }
}
