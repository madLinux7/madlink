<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalInfrastructureReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_is_revision_bound_and_preserves_individual_content(): void
    {
        $user = User::factory()->withGlobalPermissions(['legal_edit' => true])->create();
        $legal = Legal::query()->create(['type' => LegalType::TermsOfService, 'content_markdown' => 'Original text', 'content_html' => '<p>Original text</p>']);
        $other = Legal::query()->create(['type' => LegalType::PrivacyPolicy, 'external_url' => 'https://example.com/privacy']);
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '1']);
        $this->actingAs($user)->getJson('/api/v1/legals/'.$legal->id)->assertJsonPath('data.infrastructure_review.required', true);
        $this->postJson('/api/v1/legals/'.$legal->id.'/infrastructure-review', ['revision' => 1])->assertOk()->assertJsonPath('data.infrastructure_review.required', false);
        $this->assertNull($other->fresh()->reviewed_infrastructure_revision);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '2']);
        $this->getJson('/api/v1/legals/'.$legal->id)->assertJsonPath('data.infrastructure_review.required', true);
        $this->postJson('/api/v1/legals/'.$legal->id.'/infrastructure-review', ['revision' => 1])->assertConflict();
        $this->assertSame(1, $legal->fresh()->reviewed_infrastructure_revision);
        $this->postJson('/api/v1/legals/'.$other->id.'/infrastructure-review', ['revision' => 2])->assertOk();
        $this->assertSame('https://example.com/privacy', $other->fresh()->external_url);
        $this->assertSame('Original text', $legal->fresh()->content_markdown);
        $this->assertSame('<p>Original text</p>', $legal->fresh()->content_html);
    }

    public function test_disabled_management_has_no_review_hint_and_rejects_confirmation(): void
    {
        $user = User::factory()->withGlobalPermissions(['legal_edit' => true])->create();
        $legal = Legal::query()->create(['type' => LegalType::PrivacyPolicy, 'external_url' => 'https://example.com/privacy']);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '3']);
        $this->actingAs($user)->getJson('/api/v1/legals/'.$legal->id)->assertJsonPath('data.infrastructure_review.required', false);
        $this->postJson('/api/v1/legals/'.$legal->id.'/infrastructure-review', ['revision' => 3])->assertForbidden();
        $this->assertNull($legal->fresh()->reviewed_infrastructure_revision);
    }

    public function test_only_legal_edit_permission_can_confirm(): void
    {
        $legal = Legal::query()->create(['type' => LegalType::PrivacyPolicy, 'external_url' => 'https://example.com/privacy']);
        $this->postJson('/api/v1/legals/'.$legal->id.'/infrastructure-review', ['revision' => 0])->assertUnauthorized();
        $this->actingAs(User::factory()->withGlobalPermissions(['infrastructure_edit' => true, 'legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create())->postJson('/api/v1/legals/'.$legal->id.'/infrastructure-review', ['revision' => 0])->assertForbidden();
        $this->assertNull($legal->fresh()->reviewed_infrastructure_revision);
    }
}
