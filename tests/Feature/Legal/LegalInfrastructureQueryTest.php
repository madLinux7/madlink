<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Http\Resources\LegalResource;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalInfrastructureQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_collections_share_infrastructure_and_assignment_queries(): void
    {
        $user = User::factory()->owner()->withGlobalPermissions(['legal_edit' => true])->create();
        for ($index = 0; $index < 4; $index++) {
            $page = Page::factory()->create(['owner_user_id' => $user->id]);
            $page->legals()->attach($this->legal());
        }
        $this->actingAs($user);
        DB::enableQueryLog();
        foreach (['/api/v1/pages', '/api/v1/legals'] as $path) {
            DB::flushQueryLog();
            $this->getJson($path)->assertOk();
            $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_starts_with(strtolower($sql), 'select'));
            $this->assertCount(1, $queries->filter(fn (string $sql): bool => str_contains($sql, 'from "legal_infrastructure"')));
            $this->assertCount(1, $queries->filter(fn (string $sql): bool => str_contains($sql, 'page_legal_map') && ! str_starts_with(strtolower($sql), 'select exists')));
        }
        DB::disableQueryLog();
    }

    public function test_resource_collection_uses_one_revision_until_next_request(): void
    {
        $legal = $this->legal();
        $request = Request::create('/api/v1/legals');
        $first = new LegalResource($legal)->toArray($request);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '1']);
        $second = new LegalResource($legal->fresh())->toArray($request);
        $next = new LegalResource($legal->fresh())->toArray(Request::create('/api/v1/legals'));
        $this->assertSame(0, $first['infrastructure_review']['revision']);
        $this->assertSame(0, $second['infrastructure_review']['revision']);
        $this->assertSame(1, $next['infrastructure_review']['revision']);
    }

    private function legal(): Legal
    {
        return Legal::query()->create(['type' => LegalType::PrivacyPolicy, 'name' => 'Privacy', 'company' => 'Operator', 'privacy_config' => ['company' => 'Operator']]);
    }
}
