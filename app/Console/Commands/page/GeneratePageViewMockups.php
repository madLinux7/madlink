<?php

declare(strict_types=1);

namespace App\Console\Commands\page;

use App\Models\Page;
use App\Models\PageView;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GeneratePageViewMockups extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate-page-view-mockups {slug} {count} {utm=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate page views for a specific page with optional UTM mockups';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $slug = $this->argument('slug');
        $count = (int) $this->argument('count');

        $utmArg = $this->argument('utm');
        $useUtm = in_array(strtolower((string) $utmArg), ['true', '1', 'yes'], true) || $utmArg === true;

        $page = Page::query()->where('slug', $slug)->first();

        if (! $page) {
            $this->error("Page with slug '{$slug}' not found.");

            return self::FAILURE;
        }

        $this->info("Generating {$count} page views for '{$slug}' (UTMs: ".($useUtm ? 'Enabled' : 'Disabled').')...');

        $utmSources = ['twitter', 'facebook', 'newsletter', 'google', 'linkedin'];
        $utmMediums = ['social', 'email', 'organic', 'cpc', 'affiliate'];
        $utmCampaigns = ['summer_sale', 'launch_2026', 'promo_xyz', 'black_friday', 'retargeting'];
        $utmTerms = ['shoes', 'software', 'discounts', 'premium', null];
        $utmContents = ['header_link', 'footer_banner', 'in_text', 'sidebar', null];

        $referrers = ['https://twitter.com', 'https://facebook.com', 'https://google.com', null];
        $countries = ['US', 'UK', 'DE', 'FR', 'CA', null];

        $bar = $this->output->createProgressBar($count);

        $records = [];
        $now = Carbon::now();

        for ($i = 0; $i < $count; $i++) {
            // Hardcoded day: 2026-06-07 at random times
            $visitedAt = Carbon::create(2026, 6, 7, rand(0, 23), rand(0, 59), rand(0, 59));

            $record = [
                'id' => Str::ulid()->toString(),
                'page_id' => $page->id,
                'referrer' => $referrers[array_rand($referrers)],
                'country' => $countries[array_rand($countries)],
                'visited_at' => $visitedAt,
                'utm_source' => null,
                'utm_medium' => null,
                'utm_campaign' => null,
                'utm_term' => null,
                'utm_content' => null,
            ];

            if ($useUtm) {
                $record['utm_source'] = $utmSources[array_rand($utmSources)];
                $record['utm_medium'] = $utmMediums[array_rand($utmMediums)];
                $record['utm_campaign'] = $utmCampaigns[array_rand($utmCampaigns)];
                $record['utm_term'] = $utmTerms[array_rand($utmTerms)];
                $record['utm_content'] = $utmContents[array_rand($utmContents)];
            }

            $records[] = $record;

            if (count($records) >= 1000) {
                PageView::insert($records);
                $records = [];
            }

            $bar->advance();
        }

        if (count($records) > 0) {
            PageView::insert($records);
        }

        $bar->finish();
        $this->newLine();
        $this->info("Successfully generated {$count} page views.");

        return self::SUCCESS;
    }
}
