<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\RestDispatcher;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_overview')]
#[Description('Shows who this token acts for, what it may do, the account limits and all pages it reaches. Start here.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetOverviewTool extends Tool
{
    public function handle(RestDispatcher $rest): Response|ResponseFactory
    {
        $user = $rest->send('GET', 'me');
        $pages = $rest->send('GET', 'pages');

        return Response::structured([
            'user' => ['name' => $user->data['name'], 'role' => $user->data['role']],
            'pages' => array_map(static fn (array $page): array => [
                'slug' => $page['slug'],
                'url' => $page['public_url'],
                'revisions' => $page['revisions'],
            ], $pages->data),
        ]);
    }
}
