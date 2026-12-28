<?php

declare(strict_types=1);

use App\Enums\LegalType;
use App\Http\Controllers\Api\V1\AboutAndLicenseController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountMediaController;
use App\Http\Controllers\Api\V1\AccountQuotaController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\ApiTokenController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\GlobalSettingsController;
use App\Http\Controllers\Api\V1\ImageUploadController;
use App\Http\Controllers\Api\V1\InstanceLegalController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\LegalController;
use App\Http\Controllers\Api\V1\LegalInfrastructureController;
use App\Http\Controllers\Api\V1\LicenseTextController;
use App\Http\Controllers\Api\V1\LinkController;
use App\Http\Controllers\Api\V1\LinkImportController;
use App\Http\Controllers\Api\V1\LinkMetadataController;
use App\Http\Controllers\Api\V1\MediaCatalogController;
use App\Http\Controllers\Api\V1\OwnershipTransferController;
use App\Http\Controllers\Api\V1\PageAccessController;
use App\Http\Controllers\Api\V1\PageContentController;
use App\Http\Controllers\Api\V1\PageController;
use App\Http\Controllers\Api\V1\PageImageController;
use App\Http\Controllers\Api\V1\PagePreviewRenderController;
use App\Http\Controllers\Api\V1\PageSetupController;
use App\Http\Controllers\Api\V1\PasskeyController;
use App\Http\Controllers\Api\V1\PasswordRecoveryController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SettingValuesController;
use App\Http\Controllers\Api\V1\SetupController;
use App\Http\Controllers\Api\V1\TemporaryFaviconController;
use App\Http\Controllers\Api\V1\TemporaryMediaController;
use App\Http\Controllers\Api\V1\ThemeController;
use App\Http\Controllers\Api\V1\ThemeUpdateController;
use App\Http\Controllers\Api\V1\UserSecurityController;
use App\Http\Controllers\MediaFileController;
use App\Http\Middleware\AuthenticateImageUpload;
use App\Http\Middleware\LockAccountSecurity;
use App\Http\Middleware\LockOwnershipContext;
use App\Http\Middleware\LockUserSecurity;
use App\Http\Middleware\RecoveryEnrollmentContext;
use App\Http\Middleware\RefuseApiTokens;
use App\Http\Middleware\RequireStatefulSession;
use App\Services\InstanceLegalService;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::domain(config('dashboard.host'))->prefix('v1')->group(function () {
    Route::get('/license-texts/{id}.txt', LicenseTextController::class)
        ->where('id', 'text-[a-f0-9]{20}')->name('api.license-text');
    Route::get('/about-and-license', AboutAndLicenseController::class)->name('api.about-and-license');

    // First-run setup (public — 409s once a user exists)
    Route::get('/setup/status', [SetupController::class, 'status']);
    Route::post('/setup/complete', [SetupController::class, 'complete'])->middleware([RequireStatefulSession::class, 'throttle:10,1']);

    Route::post('/invitations/inspect', [InvitationController::class, 'inspect'])->middleware('throttle:20,1');
    Route::post('/invitations/accept', [InvitationController::class, 'accept'])->middleware([RequireStatefulSession::class, 'throttle:10,1']);

    Route::get('/auth/features', [GlobalSettingsController::class, 'features']);
    Route::get('/instance-legals', [InstanceLegalController::class, 'index']);

    Route::middleware([RequireStatefulSession::class, 'throttle:password-recovery'])->group(function (): void {
        Route::post('/auth/forgot-password', [PasswordRecoveryController::class, 'forgot']);
        Route::post('/auth/reset-password', [PasswordRecoveryController::class, 'reset']);
    });
    Route::prefix('auth/recovery')->middleware([RequireStatefulSession::class, 'throttle:recovery-enrollment', RecoveryEnrollmentContext::class])->group(function (): void {
        Route::get('/security', [UserSecurityController::class, 'show'])->middleware(LockUserSecurity::class);
        Route::post('/totp', [UserSecurityController::class, 'beginTotp']);
        Route::post('/totp/confirm', [UserSecurityController::class, 'confirmTotp']);
        Route::get('/passkeys/options', [PasskeyController::class, 'registrationOptions']);
        Route::post('/passkeys', [PasskeyController::class, 'store']);
        Route::post('/finish', [PasswordRecoveryController::class, 'finish']);
    });

    // Auth (login is public)
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware([RequireStatefulSession::class, 'throttle:login']);
    Route::post('/auth/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])
        ->middleware([RequireStatefulSession::class, 'throttle:two-factor']);
    Route::get('/auth/passkeys/options', [PasskeyController::class, 'loginOptions'])
        ->middleware([RequireStatefulSession::class, 'throttle:passkeys']);
    Route::post('/auth/passkeys', [PasskeyController::class, 'login'])
        ->middleware([RequireStatefulSession::class, 'throttle:passkeys']);

    // The signed address stands for the API token it was created with. The page is named by its ID, so a new slug does not break it.
    Route::post('/image-uploads/{page}/{slot}', [ImageUploadController::class, 'store'])
        ->middleware([AuthenticateImageUpload::class, 'auth.version', LockOwnershipContext::class])
        ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
        ->name('api.image-uploads.store');

    // Authenticated routes
    Route::middleware(['auth:sanctum', 'auth.version', RefuseApiTokens::class, LockOwnershipContext::class])->group(function () {
        // Closed to API tokens. A route added here stays closed until it moves into the group below.
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/security', [UserSecurityController::class, 'show'])->middleware(LockUserSecurity::class);
        Route::put('/security/identity', [UserSecurityController::class, 'updateIdentity'])->middleware(LockUserSecurity::class);
        Route::put('/security/password', [UserSecurityController::class, 'updatePassword'])->middleware(LockUserSecurity::class);
        Route::post('/security/totp', [UserSecurityController::class, 'beginTotp'])->middleware(LockUserSecurity::class);
        Route::post('/security/totp/confirm', [UserSecurityController::class, 'confirmTotp'])->middleware(LockUserSecurity::class);
        Route::post('/security/totp/recovery-codes', [UserSecurityController::class, 'regenerateRecoveryCodes'])->middleware(LockUserSecurity::class);
        Route::delete('/security/totp', [UserSecurityController::class, 'disableTotp'])->middleware(LockUserSecurity::class);
        Route::get('/security/passkeys/options', [PasskeyController::class, 'registrationOptions'])->middleware(LockUserSecurity::class)
            ->middleware([RequireStatefulSession::class, 'throttle:passkeys']);
        Route::post('/security/passkeys', [PasskeyController::class, 'store'])->middleware(LockUserSecurity::class)
            ->middleware([RequireStatefulSession::class, 'throttle:passkeys']);
        Route::put('/security/passkeys/{passkey}', [PasskeyController::class, 'rename'])->middleware(LockUserSecurity::class);
        Route::delete('/security/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->middleware(LockUserSecurity::class);
        Route::get('/api-tokens', [ApiTokenController::class, 'index']);
        Route::post('/api-tokens', [ApiTokenController::class, 'store']);
        Route::put('/api-tokens/{apiToken}', [ApiTokenController::class, 'update']);
        Route::delete('/api-tokens/{apiToken}', [ApiTokenController::class, 'destroy']);
        Route::post('/accounts', [AccountController::class, 'store']);
        Route::delete('/accounts/{account}/totp', [AccountController::class, 'resetTotp'])->middleware(LockAccountSecurity::class);
        Route::delete('/accounts/{account}/passkeys', [AccountController::class, 'clearPasskeys'])->middleware(LockAccountSecurity::class);
        Route::post('/legals/preview/privacy', [LegalController::class, 'preview']);
        Route::post('/legals/preview/imprint', [LegalController::class, 'previewImprint']);
        Route::post('/legals/{legal}/infrastructure-review', [LegalController::class, 'confirmInfrastructureReview']);

        Route::prefix('pages/{page:slug}')->group(function () {
            Route::post('/media-reservations', [MediaCatalogController::class, 'store']);
            Route::patch('/media-reservations/{temporaryAsset:key}', [MediaCatalogController::class, 'renew']);
            Route::delete('/media-reservations/{temporaryAsset:key}', [MediaCatalogController::class, 'destroy']);
            Route::post('/preview/render', [PagePreviewRenderController::class, 'store']);
            Route::post('/temporary-assets/favicon', [TemporaryFaviconController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/temporary-assets/{kind}', [TemporaryMediaController::class, 'store'])
                ->whereIn('kind', ['profile-image', 'og-image', 'background', 'link-thumbnail', 'image-source']);
            Route::post('/temporary-assets/{kind}/remote', [TemporaryMediaController::class, 'storeRemote'])
                ->whereIn('kind', ['profile-image', 'link-thumbnail'])
                ->middleware('throttle:20,1');
            Route::get('/temporary-assets/{temporaryAsset:key}', [TemporaryMediaController::class, 'show'])
                ->name('api.page-temporary-assets.show');
            Route::post('/links/scrape', [LinkImportController::class, 'scrape'])->middleware('throttle:5,1');
            Route::post('/links/import', [LinkImportController::class, 'import']);
            Route::post('/setup-import', [PageSetupController::class, 'import']);
        });

        // Open to API tokens: these routes check what the token allows.
        Route::withoutMiddleware(RefuseApiTokens::class)->group(function () {
            Route::get('/invitations', [InvitationController::class, 'index']);
            Route::post('/invitations', [InvitationController::class, 'store']);
            Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend']);
            Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy']);
            Route::get('/settings/global', [GlobalSettingsController::class, 'show']);
            Route::get('/settings/global/legal-management-impact', [GlobalSettingsController::class, 'legalManagementImpact']);
            Route::put('/settings/global', [GlobalSettingsController::class, 'update']);
            // Profile
            Route::get('/me', [ProfileController::class, 'me']);

            Route::get('/account/quota', [AccountQuotaController::class, 'show']);
            Route::get('/account/media', [AccountMediaController::class, 'index']);
            Route::post('/account/media/deletion-preview', [AccountMediaController::class, 'deletionPreview']);
            Route::post('/account/media/unused-preview', [AccountMediaController::class, 'unusedPreview']);
            Route::delete('/account/media', [AccountMediaController::class, 'deleteMedia']);
            Route::get('/account/media/summary', [AccountMediaController::class, 'summary']);
            Route::get('/account/media/{media}/file', [AccountMediaController::class, 'file'])->name('api.account.media.file');
            Route::get('/account/media/{media}', [AccountMediaController::class, 'show']);
            Route::get('/accounts/{account}/limits', [AccountQuotaController::class, 'limits']);
            Route::put('/accounts/{account}/limits', [AccountQuotaController::class, 'update'])->middleware(LockAccountSecurity::class);
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::put('/employees/{employee}', [EmployeeController::class, 'update']);
            Route::put('/employees/{employee}/permissions', [EmployeeController::class, 'permissions']);
            Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy']);
            Route::post('/page-assignments/{page}/preview', [OwnershipTransferController::class, 'preview']);
            Route::put('/page-assignments/{page}', [OwnershipTransferController::class, 'transfer']);
            Route::put('/accounts/{account}/membership', [OwnershipTransferController::class, 'membership']);
            Route::get('/accounts/{account}/deletion-preview', [OwnershipTransferController::class, 'deletionPreview']);
            Route::get('/accounts', [AccountController::class, 'index']);
            Route::get('/accounts/{account}', [AccountController::class, 'show']);
            Route::put('/accounts/{account}', [AccountController::class, 'update'])->middleware(LockAccountSecurity::class);
            Route::put('/accounts/{account}/permissions', [AccountController::class, 'updatePermissions']);
            Route::delete('/accounts/{account}', [AccountController::class, 'destroy']);
            Route::put('/accounts/{account}/pages/{page}/access', [PageAccessController::class, 'update'])->middleware(LockAccountSecurity::class);
            Route::get('/audits', [AuditController::class, 'index']);

            // Pages
            Route::get('/pages', [PageController::class, 'index']);
            // Precognition (`Precognition-Validate-Only: slug`) checks a slug against the store rules without creating a page.
            Route::post('/pages', [PageController::class, 'store'])->middleware(HandlePrecognitiveRequests::class);
            Route::delete('/pages/{page:slug}', [PageController::class, 'destroy']);

            // Resources under a specific page
            Route::prefix('pages/{page:slug}')->group(function () {
                Route::post('/media/deletion-preview', [MediaCatalogController::class, 'deletionPreview']);
                Route::delete('/media', [MediaCatalogController::class, 'deleteMedia']);
                Route::get('/media', [MediaCatalogController::class, 'index']);
                Route::get('/media/{media}/file', [MediaFileController::class, 'privateFile'])->name('api.media.file');
                Route::get('/media/{media}', [MediaCatalogController::class, 'show']);
                // Page details
                Route::get('/', [PageController::class, 'show']);
                Route::put('/', [PageController::class, 'update']);
                Route::patch('/content', [PageContentController::class, 'update']);
                Route::post('/theme/reset', [PageController::class, 'resetTheme']);
                Route::put('/support', [PageController::class, 'updateSupport']);
                Route::post('/images/{slot}', [PageImageController::class, 'store']);
                Route::delete('/images/{slot}', [PageImageController::class, 'destroy']);
                Route::post('/image-uploads/{slot}', [ImageUploadController::class, 'create']);
                Route::get('/legal', [LegalController::class, 'pageAssignment']);
                Route::get('/legal-options', [LegalController::class, 'pageOptions']);

                // Links
                Route::get('/links', [LinkController::class, 'index']);
                Route::post('/links', [LinkController::class, 'store']);
                Route::post('/links/bulk', [LinkController::class, 'bulk']);
                Route::post('/links/reorder', [LinkController::class, 'reorder']);
                Route::post('/links/metadata', [LinkMetadataController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/links/{link}', [LinkController::class, 'show']);
                Route::put('/links/{link}', [LinkController::class, 'update']);
                Route::delete('/links/{link}', [LinkController::class, 'destroy']);
                Route::post('/links/{link}/thumbnail', [LinkController::class, 'uploadThumbnail']);
                Route::delete('/links/{link}/thumbnail', [LinkController::class, 'deleteThumbnail']);

                // Analytics
                Route::get('/analytics/overview', [AnalyticsController::class, 'overview']);
                Route::get('/analytics/clicks', [AnalyticsController::class, 'clicks']);
                Route::get('/analytics/referrers', [AnalyticsController::class, 'referrers']);
                Route::get('/analytics/countries', [AnalyticsController::class, 'countries']);
                Route::get('/analytics/utms', [AnalyticsController::class, 'utms']);

                // Legal assignments
                Route::post('/legals/sync', [LegalController::class, 'syncLegals']);
                Route::post('/legals/{legal}/assign', [LegalController::class, 'assignToPage']);
                Route::delete('/legals/{legal}/assign', [LegalController::class, 'unassignFromPage']);
            });

            Route::get('/themes/updates', [ThemeUpdateController::class, 'index']);
            Route::post('/themes/updates/search', [ThemeUpdateController::class, 'search'])->middleware('throttle:6,1');
            Route::post('/themes/updates/apply', [ThemeUpdateController::class, 'apply'])->middleware('throttle:6,1');
            Route::post('/themes/updates/{slug}/apply', [ThemeUpdateController::class, 'apply'])->middleware('throttle:6,1');
            // Themes
            Route::get('/themes/marketplace', [ThemeController::class, 'marketplace']);
            Route::get('/themes/marketplace/{slug}/presentation', [ThemeController::class, 'presentation']);
            Route::get('/themes/marketplace/{slug}', [ThemeController::class, 'marketplaceDetail']);
            Route::post('/themes/install', [ThemeController::class, 'install'])->middleware('throttle:6,1');
            Route::get('/themes/{slug}/usage', [ThemeController::class, 'usage']);
            Route::delete('/themes/{slug}', [ThemeController::class, 'uninstall'])->middleware('throttle:6,1');
            Route::get('/themes/catalog', [ThemeController::class, 'catalog']);
            Route::post('/themes/catalog/refresh', [ThemeController::class, 'refreshCatalog'])->middleware('throttle:6,1');
            Route::get('/themes', [ThemeController::class, 'themes']);
            Route::get('/themes/diagnostics', [ThemeController::class, 'diagnostics']);
            Route::get('/gradients', [ThemeController::class, 'gradients']);
            Route::get('/setting-values', SettingValuesController::class);

            // Legal configs (belong to User, not tied to a specific page initially)
            Route::get('/legal-infrastructure', [LegalInfrastructureController::class, 'show']);
            Route::put('/legal-infrastructure', [LegalInfrastructureController::class, 'update']);

            Route::get('/legals', [LegalController::class, 'index']);
            Route::post('/legals', [LegalController::class, 'store']);
            Route::get('/legals/{legal}', [LegalController::class, 'show']);
            Route::put('/legals/{legal}', [LegalController::class, 'update']);
            Route::delete('/legals/{legal}', [LegalController::class, 'destroy']);
            Route::put('/instance-legals/{type}', [InstanceLegalController::class, 'update'])
                ->whereIn('type', array_map(fn (LegalType $type): string => $type->value, InstanceLegalService::TYPES));
        });
    });
});
