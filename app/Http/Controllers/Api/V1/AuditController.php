<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SecurityAuditResource;
use App\Http\Traits\ApiResponse;
use App\Models\SecurityAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditController extends Controller
{
    use ApiResponse;

    /** Events about passwords, two-factor setup and passkeys, which API tokens may not see. */
    private const array SIGN_IN_METHOD_EVENTS = [
        'password.%',
        'totp.%',
        'passkey.%',
        'account.totp_reset',
        'account.passkeys_cleared',
        'console.superadmin_%',
    ];

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->administersInstance(), 403);

        $audits = SecurityAudit::query()
            ->with(['actor', 'target'])
            ->when($request->user()->apiToken() !== null, static function (Builder $query): void {
                foreach (self::SIGN_IN_METHOD_EVENTS as $pattern) {
                    $query->whereNotLike('event', $pattern);
                }
            })
            ->latest('created_at')
            ->paginate(50);

        return $this->success([
            'items' => SecurityAuditResource::collection($audits->items()),
            'pagination' => [
                'current_page' => $audits->currentPage(),
                'last_page' => $audits->lastPage(),
                'per_page' => $audits->perPage(),
                'total' => $audits->total(),
            ],
        ]);
    }
}
