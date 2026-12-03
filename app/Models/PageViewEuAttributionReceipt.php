<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['page_id', 'page_view_id', 'page_view_daily_id', 'utm_hmac'])]
class PageViewEuAttributionReceipt extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;
}
