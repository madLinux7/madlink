<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasskeyRenameRequest;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponse;
use App\Models\Passkey;
use App\Models\User;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use App\Services\UserSecurityLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;

final class PasskeyController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AuthenticationStateService $authenticationState,
        private readonly SecurityAuditService $audit,
    ) {}

    public function loginOptions(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $this->requireStatefulSession($request);
        $options = $generate();
        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        $browserOptions = WebAuthn::toBrowserArray($options);

        return response()->json([
            'options' => $browserOptions,
            'data' => ['options' => $browserOptions],
            'message' => 'Success',
            'errors' => null,
        ]);
    }

    public function login(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $this->requireStatefulSession($request);
        $candidate = $verify->getPasskey($request->credential());

        return app(UserSecurityLock::class)->run($candidate->user_id, function (User $user) use (
            $request,
            $verify,
        ): JsonResponse {
            $passkey = $verify($request->credential(), $request->verificationOptions(), $user);

            if (! $user->hasActiveAccount()) {
                return $this->error('Unable to sign in with this account.', 422);
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $request->session()->put([
                'authentication_version' => $user->authentication_version,
                'authentication.last_activity_at' => now()->getTimestamp(),
            ]);
            $this->audit->record('login.succeeded', $user, $user, ['method' => 'passkey']);

            return $this->success(['user' => new UserResource($user)], 'Authenticated.');
        });
    }

    public function registrationOptions(
        Request $request,
        GenerateRegistrationOptions $generate,
    ): JsonResponse {
        $this->requireStatefulSession($request);
        $options = $generate($request->user());
        $request->session()->put([
            'passkey.registration_options' => WebAuthn::toJson($options),
            'passkey.registration_version' => $request->user()->authentication_version,
        ]);

        $browserOptions = WebAuthn::toBrowserArray($options);

        return response()->json([
            'options' => $browserOptions,
            'data' => ['options' => $browserOptions],
            'message' => 'Success',
            'errors' => null,
        ]);
    }

    public function store(
        PasskeyRegistrationRequest $request,
        StorePasskey $storePasskey,
    ): JsonResponse {
        $this->requireStatefulSession($request);
        $user = $request->user();
        abort_unless(
            $request->session()->pull('passkey.registration_version') === $user->authentication_version,
            422,
            'Passkey registration session expired.',
        );
        $passkey = DB::transaction(function () use ($request, $storePasskey, $user): Passkey {
            /** @var Passkey $passkey */
            $passkey = $storePasskey(
                $user,
                $request->string('name')->toString(),
                $request->credential(),
                $request->registrationOptions(),
            );
            $this->authenticationState->rotate($user, $request);

            return $passkey;
        });

        $this->audit->record('passkey.registered', $user, $user, ['passkey_id' => $passkey->id]);

        $data = $passkey->only(['id', 'name', 'created_at', 'last_used_at']);

        return response()->json([
            'id' => $passkey->id,
            'name' => $passkey->name,
            'data' => $data,
            'message' => 'Created',
            'errors' => null,
        ], 201);
    }

    public function rename(PasskeyRenameRequest $request, Passkey $passkey): JsonResponse
    {
        $this->requireStatefulSession($request);
        $user = $request->user();
        $passkey->update(['name' => $request->validated('name')]);
        $this->authenticationState->rotate($user, $request, keepTokens: true);
        $this->audit->record('passkey.renamed', $user, $user, ['passkey_id' => $passkey->id]);

        return $this->success($passkey->only(['id', 'name', 'created_at', 'last_used_at']));
    }

    public function destroy(
        Request $request,
        Passkey $passkey,
        DeletePasskey $deletePasskey,
    ): JsonResponse {
        $this->requireStatefulSession($request);
        $user = $request->user();
        abort_unless($passkey->user_id === $user->id, 403);
        $deletePasskey($user, $passkey);
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('passkey.removed', $user, $user, ['passkey_id' => $passkey->id]);

        return $this->success(null, 'Passkey removed.');
    }

    private function requireStatefulSession(Request $request): void
    {
        abort_unless($request->hasSession(), 419, 'A stateful dashboard session is required.');
    }
}
