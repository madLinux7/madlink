<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\InfrastructureCategory;
use App\Enums\LegalType;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Link;
use App\Rules\SocialLinkUrl;
use App\Rules\SupportLinkValue;
use App\Services\FontService;
use App\Services\ThemeService;
use App\Theming\Manifest\DesignConfigRules;
use Illuminate\Http\JsonResponse;

/** The values that page, link and legal settings accept, from the same constants as the validation. */
final class SettingValuesController extends Controller
{
    use ApiResponse;

    public function __invoke(ThemeService $themes): JsonResponse
    {
        return $this->success([
            'fonts' => FontService::options(),
            'gradients' => $themes->listGradients(),
            'backgrounds' => DesignConfigRules::BACKGROUNDS,
            'qr_codes' => DesignConfigRules::QR_CODES,
            'link_button' => [
                'form' => DesignConfigRules::LINK_BUTTON_FORMS,
                'type' => DesignConfigRules::LINK_BUTTON_TYPES,
                'shadow_type' => DesignConfigRules::SHADOW_TYPES,
            ],
            'avatar' => ['border_radius' => ['min' => '0%', 'max' => '50%']],
            'link' => [
                'favicon_position' => Link::FAVICON_POSITIONS,
                'title_position' => Link::TITLE_POSITIONS,
                'thumbnail_position' => Link::THUMBNAIL_POSITIONS,
                'thumbnail_type' => Link::THUMBNAIL_TYPES,
            ],
            'social_platforms' => array_map(static fn (string $platform): array => [
                'value' => $platform,
                'hosts' => SocialLinkUrl::PLATFORM_HOSTS[$platform] ?? [],
            ], SocialLinkUrl::PLATFORMS),
            'support_platforms' => [
                'donation' => SupportLinkValue::DONATION_PLATFORMS,
                'crypto' => SupportLinkValue::CRYPTO_PLATFORMS,
            ],
            'legal_types' => array_column(LegalType::cases(), 'value'),
            'infrastructure_categories' => array_column(InfrastructureCategory::cases(), 'value'),
        ]);
    }
}
