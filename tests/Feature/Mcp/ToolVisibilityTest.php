<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ToolVisibilityTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;

    private const array OWNER = [
        'get_overview', 'list_setting_values', 'get_page', 'create_page', 'update_page_profile', 'set_page_published',
        'change_page_address', 'update_page_design', 'create_links', 'update_links', 'delete_links', 'look_up_link',
        'set_support_links', 'get_page_statistics',
    ];

    public function test_owner_of_an_empty_account_sees_the_page_tools(): void
    {
        $token = $this->plainToken($this->tokenFor(User::factory()->owner()->create()));

        $this->assertEqualsCanonicalizing(self::OWNER, $this->toolNames($token));
    }

    public function test_adjusted_token_that_may_create_pages_sees_the_tools_it_will_need(): void
    {
        $token = $this->plainToken($this->tokenFor(User::factory()->owner()->create(), TokenAbility::CreatePages)->adjustedGlobally()->withoutPages());

        $this->assertEqualsCanonicalizing(self::OWNER, $this->toolNames($token));
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function pageRights(): array
    {
        return [
            'read only' => [['profile' => 'read', 'design' => 'read', 'links' => 'read', 'support' => 'read'], []],
            'profile' => [['profile' => 'write'], ['update_page_profile', 'set_page_published']],
            'design' => [['design' => 'write'], ['update_page_design']],
            'links' => [['links' => 'write'], ['create_links', 'update_links', 'delete_links', 'look_up_link']],
            'support' => [['support' => 'write'], ['set_support_links']],
            'statistics' => [['analytics' => 'read'], ['get_page_statistics']],
            'address' => [['profile' => 'read', 'can_change_slug' => true], ['change_page_address']],
        ];
    }

    /**
     * @param  array<string, mixed>  $rights
     * @param  list<string>  $tools
     */
    #[DataProvider('pageRights')]
    public function test_each_page_right_adds_its_tools(array $rights, array $tools): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create(['page_id' => $page->id, 'user_id' => $employee->id, ...$rights]);
        $expected = ['get_overview', 'list_setting_values', 'get_page', ...$tools];

        $this->assertEqualsCanonicalizing($expected, $this->toolNames($this->plainToken($this->tokenFor($employee))));
        $this->assertEqualsCanonicalizing($expected, $this->toolNames($this->plainToken($this->tokenFor($owner)->adjustedGlobally()->onPage($page, $rights))));
    }

    public function test_delete_page_needs_its_tick(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);

        $token = $this->plainToken($this->tokenFor($owner));
        $this->assertNotContains('delete_page', $this->toolNames($token));
        $this->callTool($token, 'delete_page', ['page' => $page->slug])->assertJsonPath('error.message', 'Tool [delete_page] not found.');
        $this->assertModelExists($page);

        $this->assertSame(['deleted' => $page->slug], $this->toolResult(
            $this->plainToken($this->tokenFor($owner, TokenAbility::DeletePages)),
            'delete_page',
            ['page' => $page->slug],
        ));
        $this->assertModelMissing($page);
    }

    public function test_hints_tell_reading_changing_and_deleting_apart(): void
    {
        $token = $this->plainToken($this->tokenFor(User::factory()->owner()->create(), TokenAbility::DeletePages));
        $hints = collect($this->mcp($token, 'tools/list')->json('result.tools'))->mapWithKeys(fn (array $tool): array => [
            $tool['name'] => $tool['annotations'],
        ]);

        $this->assertTrue($hints['get_page']['readOnlyHint']);
        $this->assertFalse($hints['update_links']['destructiveHint']);
        $this->assertTrue($hints['delete_links']['destructiveHint']);
        $this->assertTrue($hints['delete_page']['destructiveHint']);
        foreach ($hints as $name => $hint) {
            $this->assertTrue(isset($hint['readOnlyHint']) || isset($hint['destructiveHint']), $name);
        }
    }

    public function test_instructions_fit_what_clients_read(): void
    {
        $token = $this->plainToken($this->tokenFor(User::factory()->owner()->create()));
        $instructions = $this->mcp($token, 'initialize', [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
        ])->assertOk()->json('result.instructions');

        $this->assertStringContainsString('get_overview', $instructions);
        $this->assertLessThan(4096, mb_strlen($instructions));
    }
}
