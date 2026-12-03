<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\Link;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

trait ValidatesLinkSchedule
{
    /** @param array<string, mixed> $item */
    private function validateLinkSchedule(
        Validator $validator,
        array $item,
        ?Link $persisted = null,
        string $prefix = '',
    ): void {
        $startField = $prefix.'schedule_start';
        $endField = $prefix.'schedule_end';
        if ($validator->errors()->has($startField) || $validator->errors()->has($endField)) {
            return;
        }
        $start = array_key_exists('schedule_start', $item) ? $item['schedule_start'] : $persisted?->schedule_start;
        $end = array_key_exists('schedule_end', $item) ? $item['schedule_end'] : $persisted?->schedule_end;
        if (
            $start !== null
            && $end !== null
            && Carbon::parse($end)->getTimestamp() <= Carbon::parse($start)->getTimestamp()
        ) {
            $validator->errors()->add($endField, __('validation.after', [
                'attribute' => 'schedule end',
                'date' => 'schedule start',
            ]));
        }
    }
}
