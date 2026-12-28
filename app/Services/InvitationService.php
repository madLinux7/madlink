<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountRole;
use App\Enums\GlobalSetting;
use App\Enums\QuotaType;
use App\Models\Invitation;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Theming\ValidThemeScope;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class InvitationService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly AccountService $accounts,
        private readonly SecurityAuditService $audit,
        private readonly RightsDelegationService $delegation,
    ) {}

    public function authorize(User $actor, ?Invitation $invitation = null): void
    {
        abort_unless(
            $invitation === null
                ? $actor->administersInstance() || $actor->can('manageEmployees', User::class)
                : $this->mayInvite($actor, $invitation->role, $invitation->account_owner_id),
            403,
        );
    }

    private function mayInvite(User $actor, AccountRole $role, ?string $accountOwnerId): bool
    {
        if ($role !== AccountRole::Employee) {
            return $actor->administersInstance();
        }

        return $actor->can('manageEmployees', User::class)
            && ($accountOwnerId === $actor->id || $actor->administersInstance());
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Invitation
    {
        $this->authorize($actor);
        $this->requireMailFeature();
        abort_unless($this->mayInvite($actor, AccountRole::from($data['role']), $data['account_owner_id'] ?? null), 403);

        return $this->transaction($data['account_owner_id'] ?? $actor->id, function (User $owner) use (
            $actor,
            $data,
        ): Invitation {
            $email = EmailAddress::normalize($data['email']);
            Invitation::query()
                ->where('open_email', $email)
                ->where('expires_at', '<=', now())
                ->update(['open_email' => null]);
            $this->assertAddressAvailable($email);
            $this->validateTarget($data['role'], $owner, $data['page_access'] ?? []);
            $this->delegation->pageAccess($actor, $data['page_access'] ?? []);
            if ($data['role'] === 'employee') {
                $this->quotas->assertGrowth($owner, QuotaType::Employees, 1);
            }
            $token = bin2hex(random_bytes(32));
            $invitation = Invitation::create([
                'email' => $email,
                'open_email' => $email,
                'role' => $data['role'],
                'account_owner_id' => $data['account_owner_id'] ?? null,
                'invited_by' => $actor->id,
                'locale' => $data['locale'],
                'page_access' => $data['page_access'] ?? [],
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
            $this->send($invitation, $token);
            $this->audit->record('invitation.created', $actor, null, ['invitation_id' => $invitation->id]);

            return $invitation;
        });
    }

    public function resend(User $actor, Invitation $invitation): Invitation
    {
        $this->authorize($actor, $invitation);
        $this->requireMailFeature();

        return $this->transaction($invitation->account_owner_id ?? $actor->id, function (User $owner) use (
            $actor,
            $invitation,
        ): Invitation {
            $fresh = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);
            $this->authorize($actor, $fresh);
            if ($fresh->accepted_at !== null) {
                $this->invalid();
            }
            Invitation::query()
                ->where('open_email', $fresh->email)
                ->where('expires_at', '<=', now())
                ->update(['open_email' => null]);
            $this->assertAddressAvailable($fresh->email, $fresh->id);
            $this->validateTarget($fresh->role->value, $owner, $fresh->page_access);
            $this->delegation->pageAccess($actor, $fresh->page_access);
            if ($fresh->role === AccountRole::Employee && $fresh->status() !== 'pending') {
                $this->quotas->assertGrowth($owner, QuotaType::Employees, 1);
            }
            $token = bin2hex(random_bytes(32));
            $fresh->update([
                'open_email' => $fresh->email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
                'revoked_at' => null,
            ]);
            $this->send($fresh, $token);
            $this->audit->record('invitation.resent', $actor, null, ['invitation_id' => $fresh->id]);

            return $fresh;
        });
    }

    public function revoke(User $actor, Invitation $invitation): Invitation
    {
        $this->authorize($actor, $invitation);

        return $this->transaction($invitation->account_owner_id ?? $actor->id, function () use (
            $actor,
            $invitation,
        ): Invitation {
            $fresh = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);
            if ($fresh->accepted_at !== null) {
                $this->invalid();
            }
            $fresh->update(['open_email' => null, 'revoked_at' => now()]);
            $this->audit->record('invitation.revoked', $actor, null, ['invitation_id' => $fresh->id]);

            return $fresh;
        });
    }

    public function inspect(#[SensitiveParameter] string $token): Invitation
    {
        $invitation = Invitation::query()->pending()->where('token_hash', hash('sha256', $token))->first();
        if ($invitation === null) {
            $this->invalid();
        }

        return $invitation;
    }

    /** @param array{name: string, password: string} $data */
    public function accept(#[SensitiveParameter] string $token, array $data): User
    {
        $invitation = $this->inspect($token);
        $mutex = $invitation->account_owner_id ?? $invitation->invited_by;
        if ($mutex === null) {
            $this->invalid();
        }
        try {
            $user = $this->quotas->transaction($mutex, function (User $owner) use ($invitation, $token, $data): ?User {
                $fresh = Invitation::query()->lockForUpdate()->find($invitation->id);
                if (
                    $fresh === null
                    || $fresh->status() !== 'pending'
                    || ! hash_equals($fresh->token_hash, hash('sha256', $token))
                ) {
                    $this->invalid();
                }
                if (User::query()->where('email', $fresh->email)->exists()) {
                    $fresh->update(['revoked_at' => now(), 'open_email' => null]);

                    return null;
                }
                $this->validateTarget($fresh->role->value, $owner, $fresh->page_access);
                $user = User::create([
                    'name' => $data['name'],
                    'password' => $data['password'],
                    'email' => $fresh->email,
                    'email_verified_at' => now(),
                    'locale' => $fresh->locale,
                    'role' => $fresh->role,
                    'account_owner_id' => $fresh->account_owner_id,
                    'is_active' => true,
                    'authentication_version' => 1,
                ]);
                foreach ($fresh->page_access as $grant) {
                    if ($this->accounts->accessIsEmpty($grant)) {
                        continue;
                    }

                    PageAccess::create([...$grant, 'user_id' => $user->id]);
                }
                $this->audit->record('invitation.accepted', $user, $user, ['invitation_id' => $fresh->id]);
                $fresh->delete();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            $this->quotas->transaction($mutex, function () use ($invitation): void {
                $fresh = Invitation::query()->lockForUpdate()->find($invitation->id);
                if ($fresh !== null && User::query()->where('email', $fresh->email)->exists()) {
                    $fresh->update(['revoked_at' => now(), 'open_email' => null]);
                }
            });
            $this->invalid();
        }
        if ($user === null) {
            $this->invalid();
        }

        return $user;
    }

    /** @param list<array<string, mixed>> $grants */
    private function validateTarget(string $role, User $owner, array $grants): void
    {
        if ($role === 'owner') {
            if ($grants !== []) {
                throw ValidationException::withMessages(['page_access' => [
                    'Owner invitations cannot assign existing pages.',
                ]]);
            }

            return;
        }
        if (! $owner->isAccountOwner() || ! $owner->is_active) {
            throw ValidationException::withMessages(['account_owner_id' => ['The target account is unavailable.']]);
        }
        $effective = false;
        foreach ($grants as $grant) {
            if (! Page::withoutGlobalScope(ValidThemeScope::class)->whereKey($grant['page_id'])->where(
                'owner_user_id',
                $owner->id,
            )->exists()) {
                throw ValidationException::withMessages(['page_access' => [
                    'Page access belongs to another account or is unavailable.',
                ]]);
            }
            $effective = $effective || ! $this->accounts->accessIsEmpty($grant);
        }
        if (! $effective) {
            throw ValidationException::withMessages(['page_access' => [
                'At least one effective page permission is required.',
            ]]);
        }
    }

    private function assertAddressAvailable(string $email, ?string $ignore = null): void
    {
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => ['This email address is already registered.']]);
        }
        if (Invitation::query()
            ->pending()
            ->where('email', $email)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore))
            ->exists()) {
            throw ValidationException::withMessages(['email' => [
                'This email address already has a pending invitation.',
            ]]);
        }
    }

    private function send(Invitation $invitation, #[SensitiveParameter] string $token): void
    {
        Notification::route('mail', $invitation->email)->notify(new InvitationNotification(
            $invitation->id,
            $token,
        )->locale($invitation->locale));
    }

    private function requireMailFeature(): void
    {
        abort_unless(
            app(GlobalSettingsService::class)->enabled(GlobalSetting::EmailInvites),
            409,
            'Email invitations are unavailable.',
        );
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['token' => ['This invitation is unavailable.']]);
    }

    /** @template T @param Closure(User): T $operation @return T */
    private function transaction(string $ownerId, Closure $operation): mixed
    {
        try {
            return $this->quotas->transaction($ownerId, $operation);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => [
                'This email address is already registered or invited.',
            ]]);
        }
    }
}
