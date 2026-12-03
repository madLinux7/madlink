<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountQuotaResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'account_id' => $this->resource['account_id'],
            'quotas' => $this->resource['quotas'],
            'employee_reservations_available' => $this->resource['employee_reservations_available'],
        ];
    }
}
