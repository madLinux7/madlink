<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\TokenAbility;
use App\Models\ApiToken;
use App\Models\User;
use Database\Factories\ApiTokenFactory;
use Illuminate\Support\Str;
use SensitiveParameter;

/** Creates stored tokens. `Sanctum::actingAs()` stands for a dashboard session, because its token has no row. */
trait IssuesApiTokens
{
    protected function tokenFor(User $user, TokenAbility ...$abilities): ApiTokenFactory
    {
        return ApiToken::factory()->ownedBy($user)->abilities(...$abilities);
    }

    protected function plainToken(#[SensitiveParameter] ApiTokenFactory $token): string
    {
        $secret = Str::random(40);

        return $token->withSecret($secret)->create()->id.'|'.$secret;
    }

    /** Sends the following requests with this token and without a session. */
    protected function usingToken(#[SensitiveParameter] ApiTokenFactory|string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(\is_string($token) ? $token : $this->plainToken($token));
    }
}
