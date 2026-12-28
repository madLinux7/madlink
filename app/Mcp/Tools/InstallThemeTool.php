<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('install_theme')]
#[Description('Installs a theme from the catalog. It then can be chosen for pages on the whole instance.')]
#[IsDestructive(false)]
#[IsOpenWorld(true)]
final class InstallThemeTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->description('From list_themes')->required(),
            'theme_version' => $schema->integer()->min(1)->description('Default: the newest version that fits'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::InstallThemes;
    }

    #[Override]
    protected function run(array $input): array
    {
        $data = $this->rest('GET', 'themes/marketplace', ['q' => $input['slug']]);
        $theme = array_find(array_merge(...array_values($data['groups'])), static fn (array $theme): bool => $theme['slug'] === $input['slug']);
        if ($theme === null) {
            throw new ToolRefusal('The catalog has no theme with this slug. Call list_themes.');
        }
        if ($theme['installed'] !== null) {
            throw new ToolRefusal('This theme is already installed.');
        }
        $version = $input['theme_version']
            ?? array_find($theme['versions'], static fn (array $version): bool => $version['can_install'])['theme_version']
            ?? throw new ToolRefusal('No version of this theme can be installed now. Either none fits this madLink version, or the catalog could not be updated.');
        $this->rest('POST', 'themes/install', [
            'slug' => $input['slug'],
            'theme_version' => $version,
            'catalog_revision' => $data['catalog']['revision'],
        ]);

        return ['installed' => $input['slug'], 'theme_version' => $version];
    }
}
