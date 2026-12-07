<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Assets\ThemePackage;
use App\Theming\Catalog\ThemeVerification;
use App\Theming\DesignConfigDefaults;
use App\Theming\Manifest\DesignConfigRules;
use App\Theming\Theme;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Shapes a {@see Theme} value object for the /themes API response.
 *
 * Exposes the slug (canonical id), display name, builtin flag, the preview
 * preset or CSS gradient and thumbnail mode used for the dashboard picker, and the raw default_config
 * block. reset_config is the theme's standard values as a patch: switches the
 * manifest supplies are on with its value, the avatar switch is always on with
 * the theme's avatar, every other switch is off without a value. Merge it over a page config for an explicit reset; consumers must not
 * apply it when refreshing theme metadata.
 */
final class ThemeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray($request): array
    {
        /** @var Theme $theme */
        $theme = $this->resource;

        $previewImageUrl = null;
        if ($theme->previewThumbnail) {
            foreach (new ThemePackage()->assetMap($theme) as $path => $url) {
                if (! ThemeAssetPolicy::isThumbnailPath($path)) {
                    continue;
                }

                $previewImageUrl = $url;
                break;
            }
        }

        return [
            ...app(ThemeVerification::class)->status($theme),
            'slug' => $theme->slug,
            'name' => $theme->name,
            'builtin' => $theme->builtin,
            'contract_version' => $theme->contractVersion,
            'theme_version' => $theme->themeVersion,
            'madlink_min_version' => $theme->madlinkMinVersion,
            'requires_alpine' => $theme->requiresAlpine,
            'static_accent' => $theme->staticAccent,
            'summary' => (object) $theme->summary,
            'tags' => $theme->tags,
            'screenshots' => $theme->screenshots,
            'author' => $theme->author,
            'license' => $theme->license,
            'repository_url' => $theme->repositoryUrl,
            'link_type' => $theme->linkType->value,
            'avatar_customizable' => $theme->avatarCustomizable,
            'avatar_breakpoint_class' => $theme->avatarBreakpointClass,
            'preview_gradient' => $theme->previewGradient,
            'preview_thumbnail' => $theme->previewThumbnail,
            'preview_image_url' => $previewImageUrl,
            'default_config' => DesignConfigRules::toObject($theme->defaultConfig ?? []),
            'reset_config' => DesignConfigRules::toObject(DesignConfigDefaults::standard($theme)),
        ];
    }
}
