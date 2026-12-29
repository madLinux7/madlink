<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\GlobalSetting;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiTokenStoreRequest;
use App\Http\Requests\ApiTokenUpdateRequest;
use App\Http\Resources\ApiTokenResource;
use App\Http\Traits\ApiResponse;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\GlobalSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Every user manages only their own tokens, so a token of someone else is not found. */
final class ApiTokenController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ApiTokenService $tokens,
    ) {}

    public function index(Request $request, GlobalSettingsService $settings): JsonResponse
    {
        return $this->success([
            'items' => ApiTokenResource::collection($request->user()->tokens()->with('pageAccesses')->latest('id')->get()),
            'mcp_url' => $settings->enabled(GlobalSetting::McpServer) ? $this->tokens->mcpUrl() : null,
        ]);
    }

    public function store(ApiTokenStoreRequest $request): JsonResponse
    {
        $created = $this->tokens->create($request->user(), $request->validated());

        return $this->created([
            'token' => new ApiTokenResource($created->accessToken),
            'plain_text_token' => $created->plainTextToken,
        ]);
    }

    public function update(ApiTokenUpdateRequest $request, string $apiToken): JsonResponse
    {
        $token = $this->ownToken($request->user(), $apiToken);

        return $this->success(new ApiTokenResource($this->tokens->update($request->user(), $token, $request->validated())));
    }

    public function destroy(Request $request, string $apiToken): JsonResponse
    {
        $this->tokens->revoke($request->user(), $this->ownToken($request->user(), $apiToken));

        return $this->success(null, 'API token revoked.');
    }

    private function ownToken(User $user, string $id): ApiToken
    {
        return $user->tokens()->findOrFail($id);
    }
}
