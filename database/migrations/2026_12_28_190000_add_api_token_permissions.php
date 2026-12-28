<?php

declare(strict_types=1);

use App\Enums\PageAccessLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->boolean('mirrors_global_permissions')->default(true);
            $table->boolean('mirrors_page_access')->default(true);
        });

        Schema::create('api_token_page_access', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('api_token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->string('profile')->default(PageAccessLevel::None->value);
            $table->string('design')->default(PageAccessLevel::None->value);
            $table->string('links')->default(PageAccessLevel::None->value);
            $table->string('support')->default(PageAccessLevel::None->value);
            $table->string('analytics')->default(PageAccessLevel::None->value);
            $table->string('media')->default(PageAccessLevel::None->value);
            $table->boolean('can_change_slug')->default(false);
            $table->boolean('can_upload_images')->default(false);
            $table->timestamps();

            $table->unique(['api_token_id', 'page_id']);
            $table->index('page_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_token_page_access');

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn(['mirrors_global_permissions', 'mirrors_page_access']);
        });
    }
};
