<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\GlobalSetting;
use App\Services\MailAvailabilityService;
use Illuminate\Support\Facades\DB;

trait EnablesMailFeatures
{
    protected function enableMailFeatures(): void
    {
        $this
            ->mock(MailAvailabilityService::class)
            ->shouldReceive('status')
            ->andReturn(['available' => true, 'reason' => null]);
        foreach (GlobalSetting::cases() as $setting) {
            DB::table('global_settings')->updateOrInsert(['key' => $setting->value], ['value' => 'true']);
        }
    }
}
