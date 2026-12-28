<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Invitation;
use App\Models\Legal;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use SensitiveParameter;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** Takes one right away from a token that holds all others, then tries the tool and the REST request behind it. */
final class ToolPermissionTest extends TestCase
{
    use CallsMcpTools;
    use EnablesMailFeatures;
    use IssuesApiTokens;
    use RefreshDatabase;

    private const array EVERY_PAGE_RIGHT = [
        'profile' => 'write', 'design' => 'write', 'links' => 'write', 'support' => 'write', 'media' => 'write',
        'analytics' => 'read', 'can_change_slug' => true, 'can_upload_images' => true,
    ];

    private const array NO_PAGE = ['page' => false];

    private const array LEGAL = [TokenAbility::LegalCreate, TokenAbility::LegalEdit, TokenAbility::LegalDelete];

    /** Every token may use these. */
    private const array OPEN = ['get_overview', 'list_setting_values', 'list_themes'];

    /** @var array<string, string> */
    private array $ids;

    private User $superadmin;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableMailFeatures();
        Http::fake(['*' => Http::response('<title>Example</title>')]);
        $this->superadmin = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create(['owner_user_id' => $this->superadmin->id, 'slug' => 'own-page']);
        $owner = User::factory()->owner()->create();
        Storage::disk('local')->put('library/file.png', 'image');
        $this->ids = [
            '{page}' => $this->page->id,
            '{owner}' => $owner->id,
            '{employee}' => User::factory()->employee($this->superadmin)->create()->id,
            '{legal}' => Legal::create(['type' => 'imprint', 'name' => 'Imprint'])->id,
            '{media}' => Media::query()->create([
                'account_owner_id' => $this->superadmin->id, 'uploader_id' => $this->superadmin->id, 'path' => 'library/file.png', 'disk' => 'local',
                'display_name' => 'file.png', 'mime_type' => 'image/png', 'bytes' => 5, 'width' => 300, 'height' => 200,
            ])->id,
            '{invitation}' => Invitation::query()->create([
                'email' => 'invited@example.com', 'token_hash' => hash('sha256', 'invited'), 'role' => 'employee', 'locale' => 'en', 'page_access' => [],
                'account_owner_id' => $this->superadmin->id, 'invited_by' => $this->superadmin->id, 'expires_at' => now()->addDay(),
            ])->id,
        ];
    }

    /**
     * The missing right is a list of global rights or a change to the rights on the page.
     *
     * @return array<string, array{array<int|string, mixed>, string, string, 3?: array<string, mixed>}>
     */
    public static function tools(): array
    {
        $content = static fn (string $area, array $values): array => ['PATCH', 'pages/own-page/content', ['revisions' => [$area => 0], $area => $values]];
        $employees = [TokenAbility::ManageEmployees];
        $instance = [TokenAbility::ManageInstance];

        return [
            'get_page' => [self::NO_PAGE, 'GET', 'pages/own-page'],
            'create_page' => [[TokenAbility::CreatePages], 'POST', 'pages', ['slug' => 'another-page']],
            'update_page_profile' => [['profile' => 'read'], ...$content('profile', ['title' => 'New'])],
            'set_page_published' => [['profile' => 'read'], ...$content('profile', ['is_published' => true])],
            'change_page_address' => [['can_change_slug' => false], 'PUT', 'pages/own-page', ['slug' => 'new-address']],
            'delete_page' => [[TokenAbility::DeletePages], 'DELETE', 'pages/own-page'],
            'update_page_design' => [['design' => 'read'], ...$content('design', ['theme' => 'humilis'])],
            'create_links' => [['links' => 'read'], ...$content('links', ['items' => []])],
            'update_links' => [['links' => 'read'], ...$content('links', ['items' => []])],
            'delete_links' => [['links' => 'read'], ...$content('links', ['items' => []])],
            'look_up_link' => [['links' => 'read'], 'POST', 'pages/own-page/links/metadata', ['url' => 'https://example.com']],
            'set_support_links' => [['support' => 'read'], ...$content('support', ['support_links' => []])],
            'set_page_image' => [['media' => 'read', 'can_upload_images' => false], 'POST', 'pages/own-page/images/background', ['media_id' => '{media}']],
            'create_image_upload' => [['media' => 'read', 'can_upload_images' => false], 'POST', 'pages/own-page/image-uploads/background'],
            'list_media' => [['media' => 'none'], 'GET', 'pages/own-page/media'],
            'delete_media' => [['media' => 'read'], 'POST', 'pages/own-page/media/deletion-preview', ['ids' => ['{media}']]],
            'get_page_statistics' => [['analytics' => 'none'], 'GET', 'pages/own-page/analytics/overview'],
            'get_legal_texts' => [self::LEGAL, 'GET', 'legals'],
            'save_legal_text' => [self::LEGAL, 'POST', 'legals', ['type' => 'imprint', 'name' => 'Second']],
            'delete_legal_text' => [[TokenAbility::LegalDelete], 'DELETE', 'legals/{legal}'],
            'assign_page_legal_texts' => [self::LEGAL, ...$content('legal', ['ids' => ['{legal}']])],
            'assign_instance_legal_text' => [[TokenAbility::InstanceWideLegalsEdit], 'PUT', 'instance-legals/imprint', ['legal_id' => '{legal}']],
            'get_legal_infrastructure' => [[TokenAbility::InfrastructureEdit], 'GET', 'legal-infrastructure'],
            'update_legal_infrastructure' => [[TokenAbility::InfrastructureEdit], 'PUT', 'legal-infrastructure', ['revision' => 0]],
            'install_theme' => [[TokenAbility::ThemeInstall], 'POST', 'themes/install'],
            'update_theme' => [$instance, 'POST', 'themes/updates/humilis/apply'],
            'uninstall_theme' => [[TokenAbility::ThemeUninstall], 'DELETE', 'themes/unknown-theme'],
            'list_employees' => [$employees, 'GET', 'employees'],
            'update_employee' => [$employees, 'PUT', 'employees/{employee}/permissions', ['is_active' => false]],
            'remove_employee' => [$employees, 'DELETE', 'employees/{employee}'],
            'send_invitation' => [[...$employees, ...$instance], 'POST', 'invitations', ['email' => 'new@example.com', 'role' => 'employee', 'locale' => 'en', 'page_access' => []]],
            'change_invitation' => [[...$employees, ...$instance], 'DELETE', 'invitations/{invitation}'],
            'get_accounts' => [$instance, 'GET', 'accounts'],
            'update_account' => [$instance, 'PUT', 'accounts/{owner}', ['name' => 'New']],
            'delete_account' => [$instance, 'DELETE', 'accounts/{owner}'],
            'move_employee' => [$instance, 'PUT', 'accounts/{employee}/membership', ['owner_user_id' => '{owner}']],
            'preview_page_transfer' => [$instance, 'POST', 'page-assignments/{page}/preview', ['owner_user_id' => '{owner}']],
            'transfer_page' => [$instance, 'PUT', 'page-assignments/{page}', ['owner_user_id' => '{owner}']],
            'get_instance_settings' => [$instance, 'GET', 'settings/global'],
            'update_instance_settings' => [$instance, 'PUT', 'settings/global'],
            'get_security_audit_log' => [$instance, 'GET', 'audits'],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $missing
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('tools')]
    public function test_tool_and_its_rest_request_are_refused_without_the_right(array $missing, string $method, string $path, array $body = []): void
    {
        $tool = (string) $this->dataName();
        $weak = $this->tokenWithout($missing);
        $strong = $this->tokenWithout([]);

        $this->assertNotContains($tool, $this->toolNames($weak));
        $this->assertContains($tool, $this->toolNames($strong));
        $this->callTool($weak, $tool)->assertJsonPath('error.message', "Tool [{$tool}] not found.");

        $this->request($weak, $method, $path, $body)->assertForbidden();
        $this->assertNotContains($this->request($strong, $method, $path, $body)->status(), [401, 403, 500]);
    }

    public function test_the_list_above_covers_every_tool(): void
    {
        $this->assertEqualsCanonicalizing(
            $this->toolNames($this->tokenWithout([])),
            [...array_keys(self::tools()), ...self::OPEN],
        );
    }

    /** @param array<int|string, mixed> $missing */
    private function tokenWithout(array $missing): string
    {
        $abilities = array_filter(TokenAbility::cases(), static fn (TokenAbility $ability): bool => ! \in_array($ability, $missing, true));
        $pageRights = array_filter($missing, is_string(...), ARRAY_FILTER_USE_KEY);
        if ($pageRights !== []) {
            // Whoever may create pages is offered the page tools anyway.
            $abilities = array_filter($abilities, static fn (TokenAbility $ability): bool => $ability !== TokenAbility::CreatePages);
        }
        $token = $this->tokenFor($this->superadmin, ...array_values($abilities))->adjustedGlobally();

        return $this->plainToken($missing === self::NO_PAGE
            ? $token->withoutPages()
            : $token->onPage($this->page, [...self::EVERY_PAGE_RIGHT, ...$pageRights]));
    }

    /** @param array<string, mixed> $body */
    private function request(#[SensitiveParameter] string $token, string $method, string $path, array $body): TestResponse
    {
        array_walk_recursive($body, function (mixed &$value): void {
            $value = \is_string($value) ? strtr($value, $this->ids) : $value;
        });

        return $this->usingToken($token)->json($method, '/api/v1/'.strtr($path, $this->ids), $body);
    }
}
