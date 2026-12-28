<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Mcp\RestResponse;
use App\Mcp\ToolRefusal;
use App\Mcp\ToolRight;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Services\LinkMetadataService;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ToolRefusalTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $owner;

    private Page $page;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->owner = User::factory()->owner()->create();
        $this->page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $this->token = $this->plainToken($this->tokenFor($this->owner));
    }

    public function test_missing_right_on_one_page_is_named(): void
    {
        $readable = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $token = $this->plainToken($this->tokenFor($this->owner)
            ->onPage($this->page, ['links' => 'write'])
            ->onPage($readable, ['links' => 'read']));

        $refusal = $this->toolRefusal($token, 'create_links', [
            'page' => $readable->slug, 'revisions' => ['links' => 0], 'links' => [['title' => 'A', 'url' => 'https://example.com']],
        ]);

        $this->assertSame('Not allowed. This needs write access to the links of the page.', $refusal);
        $this->assertDatabaseEmpty('links');
    }

    public function test_unknown_page_points_to_the_overview(): void
    {
        $this->assertStringContainsString('get_overview', $this->toolRefusal($this->token, 'get_page', ['page' => 'unknown']));
    }

    public function test_outdated_version_names_the_area_and_the_tool_to_read_it_with(): void
    {
        $this->page->increment('profile_revision');

        $refusal = $this->toolRefusal($this->token, 'update_page_profile', [
            'page' => $this->page->slug, 'revisions' => ['profile' => 0], 'title' => 'Changed',
        ]);

        $this->assertStringContainsString('Call get_page with areas [profile]', $refusal);
    }

    public function test_invalid_link_is_named_by_its_title(): void
    {
        Link::factory()->for($this->page)->create();

        $refusal = $this->toolRefusal($this->token, 'create_links', [
            'page' => $this->page->slug, 'revisions' => ['links' => 0], 'links' => [['title' => 'Shop', 'url' => 'javascript:alert(1)']],
        ]);

        $this->assertStringContainsString('url of "Shop"', $refusal);
        $this->assertStringNotContainsString('links.items', $refusal);
    }

    public function test_misspelled_or_wrongly_typed_arguments_are_refused_before_anything_is_saved(): void
    {
        $base = ['page' => $this->page->slug, 'revisions' => ['profile' => 0], 'title' => 'Changed'];

        $this->assertStringContainsString('bio', $this->toolRefusal($this->token, 'update_page_profile', [...$base, 'bio' => ['no text']]));
        $this->assertSame('This tool has no argument named titel.', $this->toolRefusal($this->token, 'update_page_profile', [...$base, 'titel' => 'Changed']));
        $this->assertStringContainsString('page', $this->toolRefusal($this->token, 'get_page'));
        $this->assertSame(0, $this->page->fresh()?->profile_revision);
    }

    public function test_misspelled_values_inside_lists_and_objects_are_refused(): void
    {
        $link = Link::factory()->for($this->page)->create();

        $this->assertStringContainsString('named links.0.visible.', $this->toolRefusal($this->token, 'update_links', [
            'page' => $this->page->slug, 'revisions' => ['links' => 0], 'links' => [['id' => $link->id, 'visible' => false]],
        ]));
        $this->assertStringContainsString('named theme_config.link_button.colour.', $this->toolRefusal($this->token, 'update_page_design', [
            'page' => $this->page->slug, 'revisions' => ['design' => 0], 'theme_config' => ['link_button' => ['colour' => 'red']],
        ]));
        $this->assertSame([0, 0], [$this->page->fresh()?->links_revision, $this->page->fresh()?->design_revision]);
    }

    public function test_reached_account_limit_is_named_with_its_numbers(): void
    {
        $this->owner->forceFill(['quota_overrides' => ['pages' => ['mode' => 'custom', 'value' => 1]]])->save();

        $refusal = $this->toolRefusal($this->token, 'create_page', ['address' => 'second']);

        $this->assertStringContainsString('The account limit for pages is reached: 1 of 1 used, 1 more needed.', $refusal);
    }

    public function test_too_many_lookups_name_the_waiting_time(): void
    {
        Http::fake(['https://8.8.8.8/*' => Http::response('<title>Site</title>', 200, ['Content-Type' => 'text/html'])]);
        $arguments = ['page' => $this->page->slug, 'url' => 'https://8.8.8.8/'];
        for ($call = 0; $call < 20; $call++) {
            $this->toolResult($this->token, 'look_up_link', $arguments);
        }

        $this->assertMatchesRegularExpression('/^Too many requests. Try again in \d+ seconds.$/', $this->toolRefusal($this->token, 'look_up_link', $arguments));
    }

    public function test_unexpected_error_hides_its_details(): void
    {
        $this->mock(LinkMetadataService::class)->shouldReceive('resolve')->andThrow(new LogicException('secret path /srv/app'));

        $refusal = $this->toolRefusal($this->token, 'look_up_link', ['page' => $this->page->slug, 'url' => 'https://8.8.8.8/']);

        $this->assertStringContainsString('unexpected error', $refusal);
        $this->assertStringNotContainsString('secret', $refusal);
    }

    public function test_file_faults_are_put_into_words(): void
    {
        $response = new RestResponse(422, null, 'validation_failed', ['file' => [
            'code' => 'profile_image_dimensions', 'params' => ['width' => 1200, 'height' => 800, 'min' => 200],
        ]], null);

        $this->assertSame(
            'file: A profile image has to be square and at least 200 pixels wide. This image has 1200 x 800 pixels. Ask the user how to crop it.',
            ToolRefusal::fromResponse($response, ToolRight::PlaceImages)->getMessage(),
        );
    }
}
