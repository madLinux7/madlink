<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\RestDispatcher;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('set_page_published')]
#[Description('Makes a page public or takes it offline.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class SetPagePublishedTool extends Tool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('Address (slug) of the page')->required(),
            'revision' => $schema->integer()->description('Last profile version read')->required(),
            'published' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request, RestDispatcher $rest): Response|ResponseFactory
    {
        $input = $request->validate([
            'page' => ['required', 'string'],
            'revision' => ['required', 'integer'],
            'published' => ['required', 'boolean'],
        ]);
        $response = $rest->send('PATCH', 'pages/'.rawurlencode($input['page']).'/content', [
            'revisions' => ['profile' => $input['revision']],
            'profile' => ['is_published' => $input['published']],
        ], ['Idempotency-Key' => (string) Str::ulid()]);

        return $response->successful()
            ? Response::structured(['revisions' => $response->data['revisions']])
            : Response::error($response->message);
    }
}
