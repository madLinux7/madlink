<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\EmailAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;
use Override;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    #[Override]
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('password-recovery', fn (Request $request): array => [
            Limit::perMinute(5)->by('recovery:'.$request->path().':'.$this->opaqueSegment($request->ip())),
        ]);
        RateLimiter::for('recovery-enrollment', fn (Request $request): array => [
            Limit::perMinute(20)->by('recovery-enrollment:'.$this->opaqueSegment($request->session()->getId())),
        ]);

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input(Fortify::username());

            return [
                Limit::perMinute(30)->by('login:client:'.$this->opaqueSegment($request->ip())),
                Limit::perMinute(5)->by('login:address:'.$this->opaqueSegment(
                    EmailAddress::normalize(\is_string($email) ? $email : ''),
                )),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request): array {
            $challenge = $request->session()->get('login.id');

            return array_values(array_filter([
                Limit::perMinute(30)->by('two-factor:client:'.$this->opaqueSegment($request->ip())),
                \is_string($challenge)
                    ? Limit::perMinute(5)->by('two-factor:challenge:'.$this->opaqueSegment($challenge))
                    : null,
            ]));
        });

        RateLimiter::for('passkeys', function (Request $request): array {
            $sessionId = $request->session()->getId();

            return [
                Limit::perMinute(60)->by('passkeys:client:'.$this->opaqueSegment($request->ip())),
                Limit::perMinute(10)->by('passkeys:challenge:'.$this->opaqueSegment($sessionId)),
            ];
        });
    }

    private function opaqueSegment(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
