<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PageAccessLevel;
use App\Models\ApiToken;
use App\Models\ApiTokenPageAccess;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ApiTokenPageAccess>
 */
class ApiTokenPageAccessFactory extends Factory
{
    protected $model = ApiTokenPageAccess::class;

    #[Override]
    public function definition(): array
    {
        return [
            'api_token_id' => ApiToken::factory(),
            'page_id' => Page::factory(),
            'profile' => PageAccessLevel::Read,
        ];
    }
}
