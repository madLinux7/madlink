<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_overview')]
#[Description('Shows who this token acts for, what it may do, the account limits and all pages it reaches. Start here.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetOverviewTool extends MadlinkTool
{
    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::None;
    }

    #[Override]
    protected function run(array $input): array
    {
        $user = $this->rest('GET', 'me');

        return [
            'user' => ['id' => $user['id'], 'name' => $user['name'], 'role' => $user['role'], 'locale' => $user['locale']],
            'may' => [
                'create_pages' => $user['permissions']['create_page'],
                'legal_texts' => $user['global_legal_capabilities'],
                'instance_wide_legal_texts' => $user['global_instance_wide_legals_capabilities']['edit'],
                'infrastructure_details' => $user['global_infrastructure_capabilities']['edit'],
                'themes' => $user['global_theme_capabilities'],
                'manage_employees' => $user['navigation']['sharing'],
                'manage_instance' => $user['navigation']['account_management'],
            ],
            'account_limits' => array_map(
                static fn (array $quota): array => ['used' => $quota['usage'], 'limit' => $quota['limit']],
                $this->rest('GET', 'account/quota')['quotas'],
            ),
            'pages' => array_map($this->page(...), $this->rest('GET', 'pages')),
        ];
    }

    /**
     * Without versions, because the assistant has not read the content yet.
     *
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function page(array $page): array
    {
        $areas = array_filter($page['permissions'], \is_array(...));

        return [
            'page' => $page['slug'],
            'id' => $page['id'],
            'account_id' => $page['owner_user_id'],
            'url' => $page['public_url'],
            ...array_intersect_key($page, ['title' => 0, 'is_published' => 0]),
            'write' => array_keys(array_filter($areas, static fn (array $area): bool => $area['write'] ?? false)),
            'read' => array_keys(array_filter($areas, static fn (array $area): bool => $area['read'])),
            'change_address' => $page['permissions']['change_slug'],
            'delete' => $page['permissions']['delete'],
        ];
    }
}
