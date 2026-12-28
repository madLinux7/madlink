<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthenticationStateService
{
    /**
     * Ends every other session and raises the version that permission saves compare.
     * API tokens survive only a change that touches neither sign-in data nor the user's active state.
     */
    public function rotate(User $user, ?Request $currentRequest = null, bool $keepTokens = false): void
    {
        $currentSessionId = $currentRequest?->hasSession()
            ? $currentRequest->session()->getId()
            : null;

        $user->forceFill([
            'authentication_version' => $user->authentication_version + 1,
        ])->save();

        if (! $keepTokens) {
            $user->tokens()->delete();
        }

        $sessions = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id);

        if ($currentSessionId !== null) {
            $sessions->where('id', '!=', $currentSessionId);
        }

        $sessions->delete();

        if ($currentRequest?->hasSession()) {
            $currentRequest->session()->regenerate();
            $currentRequest->session()->put([
                'authentication_version' => $user->authentication_version,
                'authentication.last_activity_at' => now()->getTimestamp(),
            ]);
        }
    }
}
