<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\InfrastructureCategory;
use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Models\User;
use App\Services\LegalCompletenessService;
use App\Services\LegalInfrastructureState;
use App\Services\LegalService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalCompletenessTest extends TestCase
{
    use RefreshDatabase;

    private const EMPTY_SERVICE = [
        'provider' => null, 'address' => null, 'countries' => [], 'purpose' => null, 'data_categories' => [], 'recipient_role' => null,
        'retention' => null, 'third_country_status' => 'unknown', 'target_country' => null, 'transfer_mechanism' => null, 'evidence_notes' => null,
    ];

    /** @return array<string, array{array<string, mixed>}> */
    public static function singleFilledDetailProvider(): array
    {
        return [
            'third-country status' => [['third_country_status' => 'no']],
            'list field' => [['countries' => ['DE']]],
            'evidence notes' => [['evidence_notes' => 'Contract signed']],
        ];
    }

    /** @param array<string, mixed> $detail */
    #[DataProvider('singleFilledDetailProvider')]
    public function test_any_single_filled_detail_clears_the_service_warning(array $detail): void
    {
        $legal = Legal::query()->create([
            'type' => LegalType::PrivacyPolicy, 'company' => 'Example', 'address' => 'Berlin', 'email' => 'a@example.test',
            'privacy_config' => ['company' => 'Example', 'dsb_status' => 'not_appointed'],
        ]);
        $categories = [];
        foreach (InfrastructureCategory::cases() as $category) {
            $categories[$category->value] = ['status' => 'not_used', 'services' => []];
        }
        $categories['hosting'] = ['status' => 'configured', 'services' => [[...self::EMPTY_SERVICE, 'provider' => 'Provider', ...$detail]]];
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $this->saveCategories($categories);

        $result = app(LegalCompletenessService::class)->forLegal($legal, app(LegalInfrastructureState::class)->snapshot());

        $this->assertTrue($result['complete']);
    }

    public function test_conditional_details_warn_for_applicable_fields(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $legal = Legal::query()->create([
            'type' => LegalType::Imprint, 'company' => 'Example', 'address' => 'Berlin', 'email' => 'a@example.test',
            'operator_type' => 'natural_person', 'register_required' => false, 'supervision_required' => false,
            'regulated_profession' => false,
        ]);
        $service = app(LegalCompletenessService::class);
        $this->assertTrue($service->forLegal($legal, app(LegalInfrastructureState::class)->snapshot())['complete']);
        $legal->update(['operator_type' => 'legal_entity', 'register_required' => true, 'regulated_profession' => true]);
        $fields = array_column(array_column($service->forLegal($legal, app(LegalInfrastructureState::class)->snapshot())['warnings'], 'params'), 'field');
        foreach (['legal_form', 'representative', 'register_number', 'professional_title'] as $field) {
            $this->assertContains($field, $fields);
        }
    }

    public function test_structured_details_are_public_with_loaded_and_unloaded_relations(): void
    {
        $page = Page::factory()->create(['theme' => 'missing-theme']);
        $legal = Legal::query()->create([
            'type' => LegalType::Imprint, 'company' => 'Example', 'address' => 'Berlin', 'email' => 'a@example.test',
            'legal_form' => 'Example legal form', 'representative' => 'Example Representative',
            'professional_rules' => 'Example professional rules',
        ]);
        $page->legals()->attach($legal);
        foreach ([false, true] as $loaded) {
            $candidate = $page->fresh();
            if ($loaded) {
                $candidate->load('legals');
            }
            $data = app(LegalService::class)->publicPageData($candidate);
            $this->assertSame('Example Representative', $data['imprint']->representative);
            $this->assertSame('Example professional rules', $data['imprint']->professional_rules);
        }
        $this->get('/'.$page->slug.'/imprint')->assertOk()->assertSeeText('Example Representative')->assertSeeText('Example professional rules');
    }

    public function test_missing_legal_information_does_not_block_publication_and_returns_warnings(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id]);
        $response = $this->actingAs($owner)->putJson('/api/v1/pages/'.$page->slug, ['is_published' => true]);
        $response->assertOk()->assertJsonPath('data.is_published', true);
        $this->assertContains('missing_imprint', array_column($response->json('data.legal_warnings'), 'code'));
    }

    public function test_only_configured_infrastructure_requires_complete_details(): void
    {
        $legal = Legal::query()->create([
            'type' => LegalType::PrivacyPolicy, 'company' => 'Example', 'address' => 'Berlin', 'email' => 'a@example.test',
            'privacy_config' => ['company' => 'Example', 'dsb_status' => 'not_appointed'],
        ]);
        $categories = [];
        foreach (InfrastructureCategory::cases() as $category) {
            $categories[$category->value] = ['status' => 'not_used', 'services' => []];
        }
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $this->saveCategories($categories);
        $service = app(LegalCompletenessService::class);
        $snapshot = fn () => app(LegalInfrastructureState::class)->snapshot();
        $this->assertTrue($service->forLegal($legal, $snapshot())['complete']);
        $empty = self::EMPTY_SERVICE;
        $categories['hosting'] = ['status' => 'configured', 'services' => [[...$empty, 'provider' => 'Provider', 'purpose' => 'Hosting']]];
        $categories['mail'] = ['status' => 'configured', 'services' => [[...$empty, 'provider' => 'Mailer'], $empty]];
        $this->saveCategories($categories);
        $this->assertSame([
            ['code' => 'service_incomplete', 'params' => ['provider' => 'Mailer', 'category' => 'mail']],
            ['code' => 'service_incomplete', 'params' => ['provider' => '', 'category' => 'mail']],
        ], $service->forLegal($legal, $snapshot())['warnings']);
        $categories['mail']['services'] = [[...$empty, 'provider' => 'Mailer', 'third_country_status' => 'no']];
        $this->saveCategories($categories);
        $this->assertTrue($service->forLegal($legal, $snapshot())['complete']);
        $legal->privacy_config = ['company' => 'Example', 'dsb_status' => 'appointed'];
        $this->assertContains('dsb_contact', array_column(array_column($service->forLegal($legal, $snapshot())['warnings'], 'params'), 'field'));
    }

    public function test_disabled_checks_do_not_describe_unchecked_documents_as_complete(): void
    {
        $legal = Legal::query()->create(['type' => LegalType::PrivacyPolicy]);
        $service = app(LegalCompletenessService::class);
        $this->assertSame(['enabled' => false, 'complete' => false, 'warnings' => []], $service->forLegal($legal, app(LegalInfrastructureState::class)->snapshot()));
        $this->assertSame([], $service->forPage(Page::factory()->create()));
    }

    private function saveCategories(array $categories): void
    {
        foreach ($categories as $scope => $config) {
            LegalInfrastructure::query()->whereKey($scope)->update(['config' => $config]);
        }
    }

    public function test_missing_imprint_on_faulty_theme_has_no_redirect_loop(): void
    {
        $page = Page::factory()->create(['theme' => 'missing-theme']);
        $this->get('/'.$page->slug.'/imprint')->assertOk()->assertHeaderMissing('Location')->assertSeeText('has not yet been provided');
    }
}
