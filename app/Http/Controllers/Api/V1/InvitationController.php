<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InvitationAcceptRequest;
use App\Http\Requests\InvitationStoreRequest;
use App\Http\Requests\InvitationTokenRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponse;
use App\Models\Invitation;
use App\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class InvitationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly InvitationService $invitations,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->invitations->authorize($request->user());
        $query = Invitation::query()->latest();
        if (! $request->user()->administersInstance()) {
            $query->where('account_owner_id', $request->user()->id)->where('role', 'employee');
        }

        return $this->success(InvitationResource::collection($query->get()));
    }

    public function store(InvitationStoreRequest $request): JsonResponse
    {
        return $this->created(new InvitationResource($this->invitations->create(
            $request->user(),
            $request->validated(),
        )));
    }

    public function resend(Request $request, Invitation $invitation): JsonResponse
    {
        return $this->success(new InvitationResource($this->invitations->resend($request->user(), $invitation)));
    }

    public function destroy(Request $request, Invitation $invitation): JsonResponse
    {
        return $this->success(new InvitationResource($this->invitations->revoke($request->user(), $invitation)));
    }

    public function inspect(InvitationTokenRequest $request): JsonResponse
    {
        return $this->success(new InvitationResource($this->invitations->inspect($request->validated('token'))));
    }

    public function accept(InvitationAcceptRequest $request): JsonResponse
    {
        if (Auth::guard('web')->check() || $request->user('sanctum') !== null) {
            return $this->error('Sign out before accepting an invitation.', 409);
        }
        $user = $this->invitations->accept($request->validated('token'), $request->safe()->only(['name', 'password']));
        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->put([
            'authentication_version' => $user->authentication_version,
            'authentication.last_activity_at' => now()->getTimestamp(),
        ]);

        return $this->success(['user' => new UserResource($user)], 'Invitation accepted.');
    }
}
