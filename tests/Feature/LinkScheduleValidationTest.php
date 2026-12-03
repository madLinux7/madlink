<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkScheduleValidationTest extends TestCase
{
    use RefreshDatabase;

    public static function writes(): iterable
    {
        foreach (['link', 'content', 'preview'] as $surface) {
            yield $surface.' start only' => [$surface, ['schedule_start' => '2026-10-31T13:00:00Z'], false];
            yield $surface.' end only' => [$surface, ['schedule_end' => '2026-10-31T09:00:00Z'], false];
            yield $surface.' equal offsets' => [$surface, ['schedule_end' => '2026-10-31T11:00:00+01:00'], false];
            yield $surface.' within one stored second' => [
                $surface,
                ['schedule_start' => '2026-10-31T10:00:00.001Z', 'schedule_end' => '2026-10-31T10:00:00.999Z'],
                false,
            ];
            yield $surface.' invalid date' => [$surface, ['schedule_end' => 'invalid'], false];
            yield $surface.' clear end' => [
                $surface,
                ['schedule_start' => '2026-10-31T13:00:00Z', 'schedule_end' => null],
                true,
            ];
            yield $surface.' clear start' => [
                $surface,
                ['schedule_start' => null, 'schedule_end' => '2026-10-31T09:00:00Z'],
                true,
            ];
            yield $surface.' omit dates' => [$surface, ['title' => 'Changed'], true];
            yield $surface.' both null' => [$surface, ['schedule_start' => null, 'schedule_end' => null], true];
        }
    }

    #[DataProvider('writes')]
    public function test_sparse_schedule_writes(string $surface, array $patch, bool $valid): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $link = Link::factory()->for($page)->create([
            'schedule_start' => '2026-10-31T10:00:00Z',
            'schedule_end' => '2026-10-31T12:00:00Z',
        ]);
        $original = $link->fresh()->getAttributes();
        $this->actingAs($user);
        $base = "/api/v1/pages/{$page->slug}";
        $field = 'schedule_end';
        if ($surface === 'link') {
            $response = $this->putJson("{$base}/links/{$link->id}", $patch);
        } elseif ($surface === 'content') {
            $field = 'links.items.0.schedule_end';
            $response = $this->withHeader('Idempotency-Key', (string) Str::ulid())->patchJson("{$base}/content", [
                'revisions' => ['links' => 0],
                'links' => ['items' => [['id' => $link->id, 'title' => $link->title, 'url' => $link->url, ...$patch]]],
            ]);
        } else {
            $field = 'link_delta.patches.0.schedule_end';
            $response = $this->postJson("{$base}/preview/render", [
                'revision' => 1,
                'link_delta' => ['base_revision' => 0, 'patches' => [['id' => $link->id, ...$patch]]],
            ]);
        }
        if ($valid) {
            $response->assertOk();
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        if (! $valid || $surface === 'preview') {
            $this->assertSame($original, $link->fresh()->getAttributes());
        } else {
            foreach (['schedule_start', 'schedule_end'] as $key) {
                if (! \array_key_exists($key, $patch)) {
                    $this->assertSame($original[$key], $link->fresh()->getAttributes()[$key]);
                } elseif ($patch[$key] === null) {
                    $this->assertNull($link->fresh()?->{$key});
                }
            }
        }
    }

    public function test_batch_rejection_is_atomic_and_cross_page_links_are_rejected(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $first = Link::factory()->for($page)->create();
        $second = Link::factory()->for($page)->create([
            'schedule_start' => '2026-10-31T10:00:00Z',
            'schedule_end' => '2026-10-31T12:00:00Z',
        ]);
        $other = Link::factory()->create();
        $this->actingAs($user)->withHeader('Idempotency-Key', (string) Str::ulid());
        $url = "/api/v1/pages/{$page->slug}/content";
        $original = $first->fresh()->getAttributes();
        $this
            ->patchJson($url, [
                'revisions' => ['links' => 0],
                'links' => [
                    'items' => [
                        ['id' => $first->id, 'title' => 'Should not save', 'url' => $first->url],
                        [
                            'id' => $second->id,
                            'title' => $second->title,
                            'url' => $second->url,
                            'schedule_start' => '2026-10-31T13:00:00Z',
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('links.items.1.schedule_end');
        $this->assertSame($original, $first->fresh()->getAttributes());
        $this
            ->patchJson($url, [
                'revisions' => ['links' => 0],
                'links' => [
                    'items' => [
                        ['id' => $other->id, 'title' => $other->title, 'url' => $other->url],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('links.items.0.id');
        $this->putJson("/api/v1/pages/{$page->slug}/links/{$other->id}", ['schedule_start' => null])->assertNotFound();
        $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 1,
                'link_delta' => ['base_revision' => 0, 'patches' => [['id' => $other->id, 'schedule_start' => null]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('link_delta.patches.0.id');
    }

    public function test_public_schedule_boundaries_remain_inclusive(): void
    {
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create([
            'title' => 'Scheduled boundary link',
            'schedule_start' => '2026-10-31T10:00:00Z',
            'schedule_end' => '2026-10-31T12:00:00Z',
        ]);
        foreach ([
            '09:59:59' => false,
            '10:00:00' => true,
            '11:00:00' => true,
            '12:00:00' => true,
            '12:00:01' => false,
        ] as $time => $included) {
            $this->travelTo(Carbon::parse('2026-10-31T'.$time.'Z'));
            $response = $this->get('/'.$page->slug)->assertOk();
            if ($included) {
                $response->assertSee($link->title);
            } else {
                $response->assertDontSee($link->title);
            }
        }
    }

    public static function offsetWrites(): iterable
    {
        foreach (['store', 'link', 'content', 'preview'] as $surface) {
            yield $surface => [$surface];
        }
    }

    #[DataProvider('offsetWrites')]
    public function test_offset_aware_writes_preserve_instants(string $surface): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $link = Link::factory()->for($page)->create();
        $original = $link->fresh()->getAttributes();
        $patch = ['schedule_start' => '2026-10-31T12:00:00+02:00', 'schedule_end' => '2026-10-31T11:00:00Z'];
        $this->actingAs($user);
        $base = "/api/v1/pages/{$page->slug}";
        if ($surface === 'store') {
            $id = $this->postJson("{$base}/links", [
                'title' => 'Offset',
                'url' => 'https://example.com',
                ...$patch,
            ])->assertCreated()->json('data.id');
            $link = Link::findOrFail($id);
        } elseif ($surface === 'link') {
            $this->putJson("{$base}/links/{$link->id}", $patch)->assertOk();
        } elseif ($surface === 'content') {
            $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson("{$base}/content", [
                    'revisions' => ['links' => 0],
                    'links' => [
                        'items' => [['id' => $link->id, 'title' => $link->title, 'url' => $link->url, ...$patch]],
                    ],
                ])
                ->assertOk();
        } else {
            $html = $this
                ->postJson("{$base}/preview/render", [
                    'revision' => 1,
                    'link_delta' => ['base_revision' => 0, 'patches' => [['id' => $link->id, ...$patch]]],
                ])
                ->assertOk()
                ->json('data.html');
            $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $metadata = json_decode(
                $doc->getElementsByTagName('body')[0]->getAttribute('data-preview-schedules'),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            $this->assertSame(
                Carbon::parse('2026-10-31T10:00:00Z')->getTimestampMs(),
                $metadata['links'][$link->id]['start'],
            );
            $this->assertSame($original, $link->fresh()->getAttributes());

            return;
        }
        $this->assertSame('2026-10-31T10:00:00+00:00', $link->fresh()->schedule_start->utc()->toIso8601String());
        $this->assertSame('2026-10-31T11:00:00+00:00', $link->fresh()->schedule_end->utc()->toIso8601String());
    }

    public function test_creation_allows_either_open_bound_and_rejects_equal_instants(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $user->id]);
        $this->actingAs($user);
        $url = "/api/v1/pages/{$page->slug}/links";
        foreach (['schedule_start', 'schedule_end'] as $key) {
            $this
                ->postJson($url, [
                    'title' => 'Subsecond',
                    'url' => 'https://example.com',
                    'schedule_start' => '2026-10-31T10:00:00.001Z',
                    'schedule_end' => '2026-10-31T10:00:00.999Z',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('schedule_end');
            $this->postJson($url, [
                'title' => 'Open',
                'url' => 'https://example.com',
                $key => '2026-10-31T10:00:00Z',
            ])->assertCreated();
        }
        $this
            ->postJson($url, [
                'title' => 'Empty',
                'url' => 'https://example.com',
                'schedule_start' => '2026-10-31T10:00:00Z',
                'schedule_end' => '2026-10-31T11:00:00+01:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('schedule_end');
    }
}
