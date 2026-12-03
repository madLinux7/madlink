<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThemeCatalogScheduleTest extends TestCase
{
    public static function timezoneValues(): iterable
    {
        yield 'missing' => [null, 'UTC'];
        yield 'empty' => ['', 'UTC'];
        yield 'configured' => ['Europe/Berlin', 'Europe/Berlin'];
        yield 'invalid nonempty value' => ['0', '0'];
    }

    #[DataProvider('timezoneValues')]
    public function test_timezone_configuration(?string $value, string $expected): void
    {
        $repository = Env::getRepository();
        $original = $repository->get('TIMEZONE');
        try {
            if ($value === null) {
                $repository->clear('TIMEZONE');
            } else {
                $repository->set('TIMEZONE', $value);
            }
            $settings = require config_path('theming.php');
            $this->assertSame($expected, $settings['catalog_timezone']);
        } finally {
            if ($original === null) {
                $repository->clear('TIMEZONE');
            } else {
                $repository->set('TIMEZONE', $original);
            }
        }
    }

    public static function scheduledDays(): iterable
    {
        yield 'winter' => ['2026-01-15', [2, 14]];
        yield 'summer' => ['2026-07-15', [1, 13]];
        yield 'spring transition' => ['2026-03-29', [1, 13]];
        yield 'autumn transition' => ['2026-10-25', [2, 14]];
    }

    #[DataProvider('scheduledDays')]
    public function test_checks_updates_each_hour_across_dst_changes(string $day, array $hours): void
    {
        $event = $this->catalogEvent('Europe/Berlin');
        $due = [];
        try {
            for ($minute = 0; $minute < 1440; $minute++) {
                $now = Carbon::parse($day.' 00:00:00', 'UTC')->addMinutes($minute);
                Carbon::setTestNow($now);
                if ($event->isDue($this->app)) {
                    $due[] = $now->format('H:i');
                }
            }
        } finally {
            Carbon::setTestNow();
        }
        $this->assertCount(24, $due);
        $this->assertSame('00:00', $due[0]);
        $this->assertSame('23:00', $due[23]);
    }

    public function test_refresh_is_protected(): void
    {
        $event = $this->catalogEvent('Europe/Berlin');
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->runInBackground);
    }

    public function test_invalid_catalog_timezone_keeps_hourly_update_search(): void
    {
        $events = $this->registerSchedule('Invalid/Zone');
        $this->assertCount(9, $events);
        $this->assertSame('0 * * * *', $this->catalogEvent('Invalid/Zone')->expression);
        $this->assertSame(
            [],
            array_values(array_filter($events, fn (Event $event): bool => str_contains(
                $event->command ?? '',
                'themes:refresh-catalog',
            ))),
        );
    }

    public function test_geoip_database_update_runs_daily_at_three_without_overlap(): void
    {
        $events = array_values(array_filter($this->registerSchedule('Europe/Berlin'), fn (Event $event): bool => str_contains(
            $event->command ?? '',
            'app:download-geoip',
        )));
        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events[0]->expression);
        $this->assertSame('Europe/Berlin', $events[0]->timezone);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    private function catalogEvent(string $timezone): Event
    {
        $events = $this->registerSchedule($timezone);
        $matches = array_values(array_filter($events, fn (Event $event): bool => str_contains(
            $event->command ?? '',
            'themes:check-updates',
        )));
        $this->assertCount(1, $matches);

        return $matches[0];
    }

    /**
     * Registers the console schedule the way the console kernel does, with the application timezone from TIMEZONE.
     *
     * @return list<Event>
     */
    private function registerSchedule(string $timezone): array
    {
        config(['app.timezone' => $timezone]);
        ScheduleFacade::swap(new Schedule(config('app.timezone')));
        require base_path('routes/console.php');

        return ScheduleFacade::events();
    }
}
