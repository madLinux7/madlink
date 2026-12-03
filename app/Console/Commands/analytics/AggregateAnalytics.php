<?php

declare(strict_types=1);

namespace App\Console\Commands\analytics;

use App\Models\LinkClick;
use App\Models\LinkClickDaily;
use App\Models\PageView;
use App\Models\PageViewEuAttributionReceipt;
use App\Models\PageViewDaily;
use App\Services\AnalyticsWriteLock;
use App\Services\PageViewEuAttributionService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class AggregateAnalytics extends Command
{
    protected $signature = 'analytics:aggregate
                            {--retention=30 : Days to keep raw event data}';

    protected $description = 'Aggregate raw analytics events into daily summaries and purge old raw data';

    public function handle(AnalyticsWriteLock $lock): int
    {
        $today = now()->toDateString();
        $this->info('Aggregating analytics data...');
        foreach ([[PageView::class, PageViewDaily::class, 'visited_at'], [LinkClick::class, LinkClickDaily::class, 'clicked_at']] as [$raw, $daily, $time]) {
            $pageIds = $raw::query()->whereDate($time, '<', $today)->distinct()->pluck('page_id');
            foreach ($pageIds as $pageId) {
                $lock->run($pageId, function () use ($pageId, $raw, $daily, $time, $today): void {
                    do {
                        $events = $raw::query()->where('page_id', $pageId)->whereDate($time, '<', $today)->orderBy('id')->limit(500)->get();
                        $groups = $events->groupBy(fn (Model $event): string => json_encode($this->dimensions($event, $time), JSON_THROW_ON_ERROR));
                        foreach ($groups as $eventsInGroup) {
                            $dimensions = $this->dimensions($eventsInGroup->first(), $time);
                            $aggregate = $daily::firstOrCreate($dimensions, ['count' => 0]);
                            $aggregate->increment('count', $eventsInGroup->count());
                            $ids = $eventsInGroup->modelKeys();
                            if ($raw === PageView::class) {
                                PageViewEuAttributionReceipt::whereIn('page_view_id', $ids)->update([
                                    'page_view_id' => null,
                                    'page_view_daily_id' => $aggregate->id,
                                ]);
                            }
                            $raw::whereIn('id', $ids)->delete();
                        }
                    } while ($events->count() === 500);
                });
            }
        }
        $this->info('Analytics aggregation complete.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function dimensions(Model $event, string $time): array
    {
        $fields = ['page_id', ...PageViewEuAttributionService::UTM_FIELDS];
        $fields = $event instanceof PageView ? [...$fields, 'referrer', 'country'] : [...$fields, 'link_id'];

        return [...$event->only($fields), 'date' => $event->{$time}->toDateString()];
    }
}
