<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Traits\ApiResponse;
use App\Services\PasswordRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PasswordRecoveryController extends Controller
{
    use ApiResponse;

    public function forgot(ForgotPasswordRequest $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $recovery->request($request->validated('email'));

        return $this->success(null, 'If recovery is available for this address, a link will be sent.');
    }

    public function reset(ResetPasswordRequest $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $recovery->reset($request->safe()->only(['email', 'token', 'password', 'password_confirmation']), $request);

        return $this->success(['enrollment_expires_in' => 900], 'Password reset.');
    }

    public function finish(Request $request): JsonResponse
    {
        DB::table('recovery_enrollments')->where('id', $request->session()->get('recovery_enrollment_id'))->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->success(null, 'Recovery completed. Sign in to continue.');
    }
}
