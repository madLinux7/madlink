<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LegalInfrastructure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LegalInfrastructureState
{
    public function snapshot(): LegalInfrastructureSnapshot
    {
        $rows = LegalInfrastructure::query()->select('legal_infrastructure.*')
            ->selectSub(DB::table('global_settings')->select('value')->where('key', 'central_legal_text_management'), 'management_enabled')
            ->selectSub(DB::table('global_settings')->select('value')->where('key', 'legal_infrastructure_revision'), 'management_revision')
            ->get();

        return new LegalInfrastructureSnapshot($rows->first()?->management_enabled === 'true', (int) $rows->first()?->management_revision, $rows->pluck('config', 'scope')->all(), $rows->max('updated_at'));
    }

    public function forRequest(Request $request): LegalInfrastructureSnapshot
    {
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, $this->snapshot());
        }

        return $request->attributes->get(self::class);
    }

    public function lock(): void
    {
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => DB::raw('value')]);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->lockForUpdate()->first();
    }

    public function advance(): void
    {
        $revision = DB::table('global_settings')->where('key', 'legal_infrastructure_revision');
        $nextRevision = (int) $revision->value('value') + 1;
        $revision->update(['value' => (string) $nextRevision]);
        LegalInfrastructure::query()->update(['updated_at' => now()]);
    }
}
