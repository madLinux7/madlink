<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\Passkey;
use App\Models\User;
use App\Services\SqliteConnector;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Passkeys\Passkeys;
use Laravel\Sanctum\Sanctum;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Override;
use SensitiveParameter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    #[Override]
    public function register(): void
    {
        if (($dashboardError = config('dashboard.error')) !== null) {
            throw new InvalidArgumentException("(.env) Invalid DASHBOARD_URL - {$dashboardError}");
        }

        if (config('dashboard.host') !== null) {
            config(['cors.paths' => array_values(array_diff(config('cors.paths'), ['api/*', 'sanctum/csrf-cookie']))]);
        }

        $this->app->bind('db.connector.sqlite', SqliteConnector::class);

        config(['passkeys.allowed_origins' => config('fortify.passkeys.allowed_origins')]);

        // Safe markdown converter for legal document content. Raw HTML is escaped
        // (no XSS), GFM features (tables, strikethrough, autolinks) enabled.
        // Image nodes are replaced by their alt text so no legal text makes a browser load an image.
        $this->app->singleton(GithubFlavoredMarkdownConverter::class, function (): GithubFlavoredMarkdownConverter {
            $converter = new GithubFlavoredMarkdownConverter([
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 10,
            ]);
            $converter->getEnvironment()->addEventListener(DocumentParsedEvent::class, static function (DocumentParsedEvent $event): void {
                $images = [];
                $walker = $event->getDocument()->walker();
                while ($walk = $walker->next()) {
                    if ($walk->isEntering() && $walk->getNode() instanceof Image) {
                        $images[] = $walk->getNode();
                    }
                }
                foreach ($images as $image) {
                    while ($child = $image->firstChild()) {
                        $image->insertBefore($child);
                    }
                    $image->detach();
                }
            });

            return $converter;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        ResetPassword::createUrlUsing(
            static fn (User $user, #[SensitiveParameter] string $token): string => (
                rtrim((string) (config('dashboard.origin') ?? config('app.url')), '/')
                .config('dashboard.path').'/reset-password?'
                .http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()])
            ),
        );

        Sanctum::usePersonalAccessTokenModel(ApiToken::class);
        RateLimiter::for('mcp', static fn (Request $request): Limit => Limit::perMinute(120)
            ->by('mcp:'.$request->user()->currentAccessToken()->getKey()));

        Passkeys::usePasskeyModel(Passkey::class);
        Passkeys::authorizeLoginUsing(
            static fn ($request, User $user): bool => $user->hasActiveAccount(),
        );
    }
}
