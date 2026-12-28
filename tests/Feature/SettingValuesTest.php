<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\InfrastructureCategory;
use App\Enums\LegalType;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class SettingValuesTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_save_accepts_every_listed_value(): void
    {
        $this->getJson('/api/v1/setting-values')->assertUnauthorized();
        $user = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $this->actingAs($user);
        $values = $this->getJson('/api/v1/setting-values')->assertOk()->json('data');

        foreach (['fonts', 'gradients', 'backgrounds', 'qr_codes', 'link_button', 'link', 'social_platforms'] as $list) {
            $this->assertNotEmpty($values[$list]);
            $this->assertNotContains([], $values[$list]);
        }
        $configs = [
            ...array_map(fn (array $font): array => ['font' => [
                'head' => ['family' => $font['value'], 'weight' => $font['fixed_weight'] ?? 700],
            ]], $values['fonts']),
            ...array_map(fn (array $gradient): array => ['gradient' => $gradient['value']], $values['gradients']),
            ...array_map(fn (string $value): array => ['background' => $value], $values['backgrounds']),
            ...array_map(fn (string $value): array => ['qr_code' => $value], $values['qr_codes']),
            ...array_map(fn (string $value): array => ['avatar' => ['border-radius' => $value]], array_values($values['avatar']['border_radius'])),
        ];
        foreach ($values['link_button'] as $option => $allowed) {
            array_push($configs, ...array_map(fn (string $value): array => ['link_button' => [$option => $value]], $allowed));
        }
        foreach ($configs as $config) {
            $this->save($page, 'design', ['theme_config' => $config]);
        }

        $items = [];
        foreach ($values['link'] as $option => $allowed) {
            foreach ($allowed as $value) {
                $items[] = ['client_key' => $option.$value, 'title' => 'Link', 'url' => 'https://example.com', $option => $value];
            }
        }
        $this->save($page, 'links', ['items' => $items]);
        $this->save($page, 'profile', ['social_links' => array_map(fn (array $platform): array => [
            'platform' => $platform['value'],
            'url' => $platform['value'] === 'email' ? 'mailto:me@example.com' : 'https://'.($platform['hosts'][0] ?? 'example.com').'/me',
        ], $values['social_platforms'])]);

        $this->assertCount(\count($items), $page->links);
        $this->assertSame(['donation', 'crypto'], array_keys($values['support_platforms']));
        $this->assertSame(array_column(LegalType::cases(), 'value'), $values['legal_types']);
        $this->assertSame(array_column(InfrastructureCategory::cases(), 'value'), $values['infrastructure_categories']);
    }

    /** @param array<string, mixed> $fields */
    private function save(Page $page, string $area, array $fields): void
    {
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => [$area => $page->fresh()->{$area.'_revision'}],
                $area => $fields,
            ])
            ->assertOk();
    }
}
