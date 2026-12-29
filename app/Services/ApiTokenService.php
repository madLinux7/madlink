<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PageAccessLevel;
use App\Enums\TokenAbility;
use App\Models\ApiToken;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

class ApiTokenService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    /** The address comes from the configuration, because a request could carry a forged host. */
    public function mcpUrl(): string
    {
        return rtrim(config('dashboard.origin') ?? config('app.url'), '/').route('mcp', absolute: false);
    }

    /** Whether the user holds this right and may therefore put it on a token. */
    public function canGrant(User $user, TokenAbility $ability): bool
    {
        return match ($ability) {
            TokenAbility::LegalCreate => $user->effectiveGlobalLegalCapabilities()['create'],
            TokenAbility::LegalEdit => $user->effectiveGlobalLegalCapabilities()['edit'],
            TokenAbility::LegalDelete => $user->effectiveGlobalLegalCapabilities()['delete'],
            TokenAbility::InfrastructureEdit => $user->effectiveGlobalInfrastructureCapabilities()['edit'],
            TokenAbility::InstanceWideLegalsEdit => $user->effectiveGlobalInstanceWideLegalsCapabilities()['edit'],
            TokenAbility::ThemeInstall => $user->canInstallThemes(),
            TokenAbility::ThemeUninstall => $user->canUninstallThemes(),
            TokenAbility::CreatePages, TokenAbility::DeletePages, TokenAbility::ManageEmployees => $user->isAccountOwner(),
            TokenAbility::ManageInstance => $user->isSuperadmin(),
        };
    }

    /** @param array<string, mixed> $data */
    public function create(User $user, array $data): NewAccessToken
    {
        return DB::transaction(function () use ($user, $data): NewAccessToken {
            $expiresAt = $data['expires_at'] === null
                ? null
                : CarbonImmutable::parse($data['expires_at'])->setTimezone(config('app.timezone'));
            $created = $user->createToken($data['name'], [], $expiresAt);
            $this->savePermissions($created->accessToken, $data);
            $this->audit->record('api_token.created', $user, $user, $this->auditData($created->accessToken));

            return $created;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, ApiToken $token, array $data): ApiToken
    {
        return DB::transaction(function () use ($user, $token, $data): ApiToken {
            $before = clone $token->load('pageAccesses');
            $this->savePermissions($token->fill(['name' => $data['name']]), $data);
            if ($token->exceeds($before)) {
                $this->audit->record('api_token.permissions_extended', $user, $user, $this->auditData($token));
            }

            return $token;
        });
    }

    public function revoke(User $user, ApiToken $token): void
    {
        DB::transaction(function () use ($user, $token): void {
            $token->delete();
            $this->audit->record('api_token.revoked', $user, $user, $this->auditData($token));
        });
    }

    /** @param array<string, mixed> $data */
    private function savePermissions(ApiToken $token, array $data): void
    {
        $token->fill([
            'mirrors_global_permissions' => $data['mirrors_global_permissions'],
            'mirrors_page_access' => $data['mirrors_page_access'],
            'abilities' => TokenAbility::withImplied($data['abilities']),
        ])->save();

        $token->pageAccesses()->delete();
        if (! $token->mirrors_page_access) {
            $token->pageAccesses()->createMany(array_filter($data['page_access'], $this->grantsSomething(...)));
        }

        $token->load('pageAccesses');
    }

    /** @param array<string, mixed> $access */
    private function grantsSomething(array $access): bool
    {
        return $access['can_change_slug']
            || $access['can_upload_images']
            || array_diff(array_intersect_key($access, array_flip(PageAccess::AREAS)), [PageAccessLevel::None->value]) !== [];
    }

    /** @return array{api_token_id: int, name: string} */
    private function auditData(ApiToken $token): array
    {
        return ['api_token_id' => $token->id, 'name' => $token->name];
    }

    /** Call after access to pages was withdrawn, so a later grant does not bring them back onto the tokens. */
    public function removeLostPages(User $user): void
    {
        $this->removeUnreachablePages(ApiToken::query()->whereMorphedTo('tokenable', $user));
    }

    /** Call after the page went to another account. */
    public function removeTransferredPage(Page $page): void
    {
        $this->removeUnreachablePages(
            ApiToken::query()->whereHas('pageAccesses', fn (Builder $grants) => $grants->whereBelongsTo($page)),
        );
    }

    /** @param Builder<ApiToken> $tokens */
    private function removeUnreachablePages(Builder $tokens): void
    {
        foreach ($tokens->where('mirrors_page_access', false)->with('tokenable')->get() as $token) {
            $reachable = (clone $token->tokenable)->withAccessToken($token)->visiblePages()->select('id');
            $token->pageAccesses()->whereNotIn('page_id', $reachable)->delete();
        }
    }
}
