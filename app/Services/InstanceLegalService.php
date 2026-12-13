<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LegalType;
use App\Models\Legal;
use Illuminate\Support\Facades\DB;

/** The legal texts the instance itself publishes, as opposed to those of a page. */
readonly class InstanceLegalService
{
    /** @var list<LegalType> */
    public const array TYPES = [LegalType::Imprint, LegalType::PrivacyPolicy];

    public function deliverable(LegalType $type): ?Legal
    {
        if (! \in_array($type, self::TYPES, true)) {
            return null;
        }
        $legal = Legal::query()->ofType($type)->where('instance_wide', true)->first();

        return $legal?->isDeliverable() ? $legal : null;
    }

    public function publicUrl(LegalType $type): string
    {
        return rtrim((string) config('app.url'), '/').'/'.$type->canonicalPath();
    }

    /** @return array<string, ?string> */
    public function publicUrls(): array
    {
        return collect(self::TYPES)->mapWithKeys(fn (LegalType $type): array => [
            $type->value => $this->deliverable($type) === null ? null : $this->publicUrl($type),
        ])->all();
    }

    /** At most one text per type carries the flag: clearing the others first also heals a duplicate. */
    public function assign(LegalType $type, ?string $legalId): void
    {
        DB::transaction(function () use ($type, $legalId): void {
            Legal::query()->ofType($type)->where('instance_wide', true)->update(['instance_wide' => false]);
            if ($legalId !== null) {
                Legal::query()->ofType($type)->whereKey($legalId)->update(['instance_wide' => true]);
            }
        });
    }
}
