<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class LegalToolsTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $superadmin;

    private Page $page;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $this->superadmin = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create(['owner_user_id' => $this->superadmin->id]);
        $this->token = $this->plainToken($this->tokenFor($this->superadmin));
    }

    public function test_text_is_created_changed_in_parts_and_assigned(): void
    {
        $imprint = $this->toolResult($this->token, 'save_legal_text', [
            'type' => 'imprint', 'name' => 'Imprint', 'company' => 'Example Ltd', 'operator_type' => 'legal_entity', 'phone' => '123',
        ]);
        $this->assertContains(['code' => 'missing_field', 'params' => ['field' => 'address']], $imprint['warnings']);
        $this->toolResult($this->token, 'save_legal_text', ['id' => $imprint['id'], 'address' => "Street 1\nTown"]);

        $text = $this->toolResult($this->token, 'get_legal_texts', ['id' => $imprint['id']]);
        $this->assertSame(['Imprint', 'Example Ltd', '123', "Street 1\nTown"], [$text['name'], $text['company'], $text['phone'], $text['address']]);

        $assigned = $this->toolResult($this->token, 'assign_page_legal_texts', [
            'page' => $this->page->slug, 'revisions' => ['legal' => 0], 'legal_text_ids' => [$imprint['id']],
        ]);
        $this->assertSame(['legal' => 1], $assigned['revisions']);
        $list = $this->toolResult($this->token, 'get_legal_texts')['legal_texts'];
        $this->assertSame([$this->page->slug], $list[0]['assigned_pages']);
        $this->assertArrayNotHasKey('company', $list[0]);
    }

    public function test_content_survives_partial_changes_and_gives_way_to_a_web_address(): void
    {
        $privacy = $this->toolResult($this->token, 'save_legal_text', [
            'type' => 'privacy_policy', 'name' => 'Privacy', 'privacy_config' => ['company' => 'Example Ltd', 'email' => 'info@example.com'],
        ])['id'];
        $terms = $this->toolResult($this->token, 'save_legal_text', ['type' => 'terms_of_service', 'name' => 'Terms', 'content_markdown' => '# Terms'])['id'];

        $this->toolResult($this->token, 'save_legal_text', ['id' => $privacy, 'privacy_config' => ['company' => 'New Ltd']]);
        $this->toolResult($this->token, 'save_legal_text', ['id' => $terms, 'name' => 'Our terms']);
        $this->assertSame(['New Ltd', 'info@example.com'], [Legal::query()->findOrFail($privacy)->privacy_config['company'], Legal::query()->findOrFail($privacy)->privacy_config['email']]);
        foreach (['content_html', 'content_html_en'] as $html) {
            $this->assertStringContainsString('<strong>New Ltd</strong>', Legal::query()->findOrFail($privacy)->{$html});
            $this->assertStringContainsString('info@example.com', Legal::query()->findOrFail($privacy)->{$html});
        }
        $this->assertSame(['Our terms', '# Terms'], [Legal::query()->findOrFail($terms)->name, Legal::query()->findOrFail($terms)->content_markdown]);

        $this->toolResult($this->token, 'save_legal_text', ['id' => $terms, 'external_url' => 'https://example.com/terms']);
        $this->assertSame(['https://example.com/terms', null], [Legal::query()->findOrFail($terms)->external_url, Legal::query()->findOrFail($terms)->content_markdown]);
        $this->toolResult($this->token, 'save_legal_text', ['id' => $terms, 'content_markdown' => '# Back']);
        $this->assertNull(Legal::query()->findOrFail($terms)->external_url);
    }

    public function test_imprint_details_replace_a_web_address(): void
    {
        $imprint = Legal::create(['type' => 'imprint', 'name' => 'Imprint', 'external_url' => 'https://example.com/imprint']);

        $this->toolResult($this->token, 'save_legal_text', ['id' => $imprint->id, 'name' => 'Renamed']);
        $this->assertSame('https://example.com/imprint', $imprint->fresh()?->external_url);
        $this->toolResult($this->token, 'save_legal_text', ['id' => $imprint->id, 'company' => 'Example Ltd']);
        $this->assertSame([null, 'Example Ltd'], [$imprint->fresh()?->external_url, $imprint->fresh()?->company]);
    }

    public function test_empty_list_takes_all_texts_off_a_page(): void
    {
        $this->page->legals()->attach(Legal::create(['type' => 'imprint', 'name' => 'Imprint']));

        $call = ['page' => $this->page->slug, 'revisions' => ['legal' => 0]];
        $this->assertStringContainsString('legal text ids', $this->toolRefusal($this->token, 'assign_page_legal_texts', $call));
        $this->assertSame(1, $this->page->legals()->count());
        $this->toolResult($this->token, 'assign_page_legal_texts', [...$call, 'legal_text_ids' => []]);
        $this->assertSame(0, $this->page->legals()->count());
    }

    public function test_text_on_a_page_outside_the_token_is_not_deleted(): void
    {
        $legal = Legal::create(['type' => 'imprint', 'name' => 'Imprint']);
        $this->page->legals()->attach($legal);
        $token = $this->plainToken($this->tokenFor($this->superadmin, TokenAbility::LegalDelete, TokenAbility::ManageInstance)->adjustedGlobally()->withoutPages());

        $this->assertStringContainsString('1 pages this token does not reach', $this->toolRefusal($token, 'delete_legal_text', ['id' => $legal->id]));
        $this->assertModelExists($legal);
    }

    public function test_assigned_text_needs_manage_instance_and_exactly_its_pages(): void
    {
        $legal = Legal::create(['type' => 'imprint', 'name' => 'Imprint']);
        $this->page->legals()->attach($legal);
        $named = ['id' => $legal->id, 'affected_page_ids' => [$this->page->id]];

        $this->assertStringContainsString('Manage instance', $this->toolRefusal($this->token, 'delete_legal_text', $named));
        $strong = $this->plainToken($this->tokenFor($this->superadmin, TokenAbility::ManageInstance));
        $this->assertStringContainsString($this->page->id, $this->toolRefusal($strong, 'delete_legal_text', ['id' => $legal->id]));
        $this->assertModelExists($legal);

        $this->toolResult($strong, 'delete_legal_text', $named);
        $this->assertModelMissing($legal);
    }

    public function test_instance_wide_text_is_set_and_cleared(): void
    {
        $legal = Legal::create(['type' => 'imprint', 'name' => 'Imprint']);

        $this->toolResult($this->token, 'assign_instance_legal_text', ['type' => 'imprint', 'legal_text_id' => $legal->id]);
        $this->assertTrue($legal->fresh()?->instance_wide);
        $this->toolResult($this->token, 'assign_instance_legal_text', ['type' => 'imprint', 'legal_text_id' => null]);
        $this->assertFalse($legal->fresh()?->instance_wide);
    }

    public function test_one_infrastructure_category_changes_and_the_others_stay(): void
    {
        $change = ['revision' => 0, 'categories' => ['hosting' => ['status' => 'configured', 'services' => [['provider' => 'Host Ltd', 'countries' => ['DE']]]]]];
        $this->assertSame(1, $this->toolResult($this->token, 'update_legal_infrastructure', $change)['revision']);
        $this->assertStringContainsString('revision changed', $this->toolRefusal($this->token, 'update_legal_infrastructure', $change));

        $this->toolResult($this->token, 'update_legal_infrastructure', ['revision' => 1, 'categories' => ['mail' => ['status' => 'not_used']]]);

        $stored = $this->toolResult($this->token, 'get_legal_infrastructure');
        $this->assertSame(2, $stored['revision']);
        $this->assertSame('Host Ltd', $stored['categories']['hosting']['services'][0]['provider']);

        $this->toolResult($this->token, 'update_legal_infrastructure', ['revision' => 2, 'categories' => ['hosting' => ['status' => 'not_used']]]);
        $hosting = $this->toolResult($this->token, 'get_legal_infrastructure')['categories']['hosting'];
        $this->assertSame(['not_used', 'Host Ltd'], [$hosting['status'], $hosting['services'][0]['provider']]);
        $this->toolResult($this->token, 'update_legal_infrastructure', ['revision' => 3, 'categories' => ['hosting' => ['status' => 'not_used', 'services' => []]]]);
        $this->assertSame([], $this->toolResult($this->token, 'get_legal_infrastructure')['categories']['hosting']['services']);
        $this->assertSame(7, LegalInfrastructure::query()->get()->filter(static fn (LegalInfrastructure $category): bool => $category->config === ['status' => 'not_used', 'services' => []])->count());
    }

    public function test_tools_without_their_right_are_missing(): void
    {
        $owner = User::factory()->owner()->withGlobalPermissions(['legal_create' => false, 'legal_delete' => false, 'legal_edit' => true])->create();
        $names = $this->toolNames($this->plainToken($this->tokenFor($owner)));
        $this->assertSame([], array_intersect(['delete_legal_text', 'assign_instance_legal_text', 'get_legal_infrastructure', 'update_legal_infrastructure'], $names));
        $this->assertContains('save_legal_text', $names);

        $owner->globalPermissions()->update(['legal_edit' => false]);
        $names = $this->toolNames($this->plainToken($this->tokenFor($owner)));
        $this->assertSame([], array_intersect(['get_legal_texts', 'save_legal_text', 'assign_page_legal_texts'], $names));
    }
}
