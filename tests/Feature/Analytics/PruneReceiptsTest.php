<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewEuAttributionReceipt;
use App\Models\PageViewDaily;
use App\Services\PageViewEuAttributionService;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PruneReceiptsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('thresholds')]
    public function test_pruning_preserves_visits_and_only_removes_older_receipts(?int $threshold, bool $aggregate): void
    {
        $this->freezeTime();
        $minutes = $threshold ?? 5;
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $tokens = [];
        foreach ([$minutes * 60 + 1, $minutes * 60, 0] as $age) {
            $tokens[] = $service->record($page, ['visited_at' => now()->subDay()], ['utm_source' => 'campaign']);
            PageViewEuAttributionReceipt::findOrFail(explode('.', end($tokens))[0])
                ->forceFill(['created_at' => now()->subSeconds($age)])->save();
        }
        if ($aggregate) {
            $this->artisan('analytics:aggregate')->assertSuccessful();
        }
        $before = [PageView::all()->toArray(), PageViewDaily::all()->toArray()];
        $this->artisan('eu-attribution:prune', $threshold === null ? [] : ['--threshold' => $threshold])->assertSuccessful();
        $this->assertSame(2, PageViewEuAttributionReceipt::count());
        $this->assertSame($before, [PageView::all()->toArray(), PageViewDaily::all()->toArray()]);
        $this->assertFalse($service->attribute($page, $tokens[0], ['utm_source' => 'campaign']));
        $this->assertTrue($service->attribute($page, $tokens[1], ['utm_source' => 'campaign']));
        $this->artisan('eu-attribution:prune', $threshold === null ? [] : ['--threshold' => $threshold])->assertSuccessful();
        $this->assertSame(1, PageViewEuAttributionReceipt::count());
    }

    public static function thresholds(): array
    {
        return [[null, false], [null, true], [15, false], [15, true]];
    }

    public function test_invalid_thresholds_fail_without_deleting_receipts(): void
    {
        $page = Page::factory()->create();
        app(PageViewEuAttributionService::class)->record($page, ['visited_at' => now()], []);
        foreach (['-1', '1.5', 'invalid'] as $value) {
            $this->artisan('eu-attribution:prune', ['--threshold' => $value])->assertFailed();
            $this->assertSame(1, PageViewEuAttributionReceipt::count());
        }
    }

    public function test_cleanup_is_scheduled_daily_at_three(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(
            fn ($event): bool => str_contains($event->command ?? '', 'eu-attribution:prune'),
        );
        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }
}
