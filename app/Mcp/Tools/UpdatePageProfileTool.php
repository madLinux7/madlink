<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Rules\SocialLinkUrl;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_page_profile')]
#[Description('Changes title, bio, social links and search engine texts of a page. Only the values you send change; null clears one. On a published page the change is public at once.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdatePageProfileTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'title' => $schema->string()->max(255),
            'bio' => $schema->string()->max(2000)->nullable(),
            'social_links' => $schema->array()->description('Replaces the whole ordered list')->items($schema->object([
                'platform' => $schema->string()->enum(SocialLinkUrl::PLATFORMS)->required(),
                'url' => $schema->string()->required(),
            ])->withoutAdditionalProperties()),
            'seo_title' => $schema->string()->max(255)->nullable(),
            'seo_description' => $schema->string()->max(500)->nullable(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteProfile;
    }

    #[Override]
    protected function run(array $input): array
    {
        [$revisions] = $this->save($input, 'profile', array_diff_key($input, ['page' => 0, 'revisions' => 0]));

        return ['revisions' => $revisions];
    }
}
