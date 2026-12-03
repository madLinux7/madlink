<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

class AnalyticsWriteLock
{
    public function run(string $pageId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($pageId, $callback): mixed {
            // A write before any read serializes SQLite too; FOR UPDATE alone does not.
            DB::table('pages')->where('id', $pageId)->update(['id' => DB::raw('id')]);
            DB::table('pages')->where('id', $pageId)->lockForUpdate()->first();

            return $callback();
        }, 5);
    }
}
