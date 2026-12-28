<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\GradientPreset;
use App\Mcp\ToolRight;
use App\Services\FontService;
use App\Theming\Manifest\DesignConfigRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('update_page_design')]
#[Description('Changes theme, colors, background, fonts, avatar, buttons, QR code and CSS of a page. Only the values you send change. A value with a switch has no effect until its switch is on. For a background file use set_page_image or create_image_upload.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class UpdatePageDesignTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'theme' => $schema->string()->description('Slug of an installed theme from list_themes'),
            'reset_to_theme_defaults' => $schema->boolean()
                ->description('First sets everything to the standard look of the theme, then applies the other values'),
            'theme_config' => $this->configSchema($schema),
            'custom_css' => $schema->string()->max(10000)->nullable()->description('Stylesheet for the page'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteDesign;
    }

    #[Override]
    protected function run(array $input): array
    {
        [$revisions, $page] = $this->save($input, 'design', array_diff_key($input, ['page' => 0, 'revisions' => 0]));

        return ['theme' => $page['theme'], 'theme_config' => $page['theme_config'], 'revisions' => $revisions];
    }

    private function configSchema(JsonSchema $schema): Type
    {
        $font = fn (): Type => $schema->object([
            'family' => $schema->string()->enum(FontService::keys()),
            'weight' => $schema->integer()->min(100)->max(900)->multipleOf(100),
        ])->withoutAdditionalProperties();
        $color = fn (string $switch): Type => $schema->string()->nullable()->description("CSS color, needs {$switch}");
        $switch = fn (): Type => $schema->boolean();

        return $schema->object([
            'background' => $schema->string()->enum(DesignConfigRules::BACKGROUNDS)
                ->description('profile_pic uses the profile image, custom the background file'),
            'gradient' => $schema->string()->enum([...array_column(GradientPreset::cases(), 'value'), 'custom']),
            'custom_gradient' => $schema->string()->nullable()->description('CSS gradient, for gradient "custom"'),
            'accent_color' => $schema->string()->nullable()->description('#RRGGBB, needs accent_color_active'),
            'accent_color_active' => $switch(),
            'qr_code' => $schema->string()->enum(DesignConfigRules::QR_CODES),
            'font' => $schema->object(['custom' => $switch(), 'head' => $font(), 'body' => $font()])
                ->withoutAdditionalProperties()->description('head and body need custom'),
            'avatar' => $schema->object([
                'custom' => $switch(),
                'border-radius' => $schema->string()->description('0% to 50%'),
            ])->withoutAdditionalProperties()->description('border-radius needs custom'),
            'link_button' => $schema->object([
                'form' => $schema->string()->enum(DesignConfigRules::LINK_BUTTON_FORMS),
                'type' => $schema->string()->enum(DesignConfigRules::LINK_BUTTON_TYPES),
                'gap_x_custom' => $switch(),
                'gap_x' => $schema->integer()->min(0)->max(228)->description('Needs gap_x_custom'),
                'gap_y_custom' => $switch(),
                'gap_y' => $schema->integer()->min(8)->max(72)->description('Needs gap_y_custom'),
                'shadow_custom' => $switch(),
                'shadow_type' => $schema->string()->enum(DesignConfigRules::SHADOW_TYPES)->description('Needs shadow_custom'),
                'shadow_color_custom' => $switch(),
                'shadow_color' => $color('shadow_color_custom'),
                'color_custom' => $switch(),
                'default_color' => $color('color_custom'),
                'text_color_custom' => $switch(),
                'default_text_color' => $color('text_color_custom'),
            ])->withoutAdditionalProperties(),
        ])->withoutAdditionalProperties();
    }
}
