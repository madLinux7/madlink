<?php

declare(strict_types=1);

use App\Enums\GlobalSetting;
use App\Enums\PageAccessLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('bio')->nullable();
            $table->string('image_path')->nullable();
            $table->string('theme')->default('aviditas');
            $table->json('theme_config')->nullable();
            $table->text('custom_css')->nullable();
            $table->json('social_links')->nullable();
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->string('og_image_path')->nullable();
            $table->boolean('is_published')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->string('custom_domain')->nullable();
            $table->json('support_links')->nullable();
            $table->boolean('forward_utms')->default(false);
            $table->string('background_path')->nullable();
            $table->unsignedBigInteger('profile_revision')->default(0);
            $table->unsignedBigInteger('design_revision')->default(0);
            $table->unsignedBigInteger('support_revision')->default(0);
            $table->unsignedBigInteger('links_revision')->default(0);
            $table->unsignedBigInteger('legal_revision')->default(0);
            $table->foreignUlid('owner_user_id')->index();
            if (DB::getDriverName() === 'sqlite') {
                $table->foreign('owner_user_id')->references('id')->on('users')->restrictOnDelete();
            }
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('name');
            $table->string('locale', 2)->default('en');
            $table->string('oauth_provider')->nullable();
            $table->string('oauth_id')->nullable();
            $table->rememberToken();
            $table->foreignUlid('last_visited_page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->unsignedBigInteger('two_factor_last_used_timestep')->nullable();
            $table->string('role')->default('owner')->index();
            $table->foreignUlid('account_owner_id')->nullable()->index();
            if (DB::getDriverName() === 'sqlite') {
                $table->foreign('account_owner_id')->references('id')->on('users')->restrictOnDelete();
            }
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('authentication_version')->default(1);
            $table->json('quota_overrides')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamps();
        });

        // PostgreSQL requires the referenced tables and primary keys to exist.
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreign('account_owner_id')->references('id')->on('users')->restrictOnDelete();
            });
            Schema::table('pages', function (Blueprint $table): void {
                $table->foreign('owner_user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }

        DB::statement("CREATE UNIQUE INDEX users_single_superadmin ON users (role) WHERE role = 'superadmin'");
        $expression = DB::getDriverName() === 'sqlite'
            ? 'madlink_normalize_email(email)'
            : "LOWER(BTRIM(email, E' \t\n\r\v'))";
        DB::statement('CREATE UNIQUE INDEX users_normalized_email_unique ON users ('.$expression.')');

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignUlid('user_id')->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('links', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('url');
            $table->string('thumbnail_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->string('favicon_position')->default('top-left');
            $table->boolean('is_top')->default(false);
            $table->text('custom_css')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->string('title_position')->default('center');
            $table->string('thumbnail_position')->nullable();
            $table->string('thumbnail_type')->nullable();
            $table->json('design_presets')->nullable();
            $table->timestamp('schedule_start')->nullable();
            $table->timestamp('schedule_end')->nullable();
            $table->timestamps();
            $table->boolean('hide_title')->default(false);
        });

        Schema::create('page_views', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->string('referrer')->nullable();
            $table->string('country', 2)->nullable();
            $this->utmColumns($table);
            $table->timestamp('visited_at');
        });

        Schema::create('link_clicks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('link_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $this->utmColumns($table);
            $table->timestamp('clicked_at');
        });

        Schema::create('page_view_daily', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->string('referrer')->nullable();
            $table->string('country', 2)->nullable();
            $table->unsignedInteger('count')->default(0);
            $this->utmColumns($table);
            $table->date('date');

            $table->unique(['page_id', 'date', 'referrer', 'country', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'], 'pvd_unique');
            $table->index(['page_id', 'date'], 'pvd_page_date');
        });

        Schema::create('link_click_daily', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('link_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('count')->default(0);
            $this->utmColumns($table);
            $table->date('date');

            $table->unique(['link_id', 'page_id', 'date', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'], 'lcd_unique');
            $table->index(['page_id', 'date'], 'lcd_page_date');
            $table->index(['link_id', 'date'], 'lcd_link_date');
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->ulidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('legals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('company', 255)->nullable();
            $table->text('contact_persons')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('vat_id', 50)->nullable();
            $table->text('additional_info')->nullable();
            $table->boolean('dispute_resolution_participating')->default(false);
            $table->string('dispute_resolution_name', 255)->nullable();
            $table->string('dispute_resolution_address', 500)->nullable();
            $table->string('dispute_resolution_url', 500)->nullable();
            $table->string('type')->default('imprint');
            $table->string('external_url')->nullable();
            $table->json('privacy_config')->nullable();
            $table->text('content_markdown')->nullable();
            $table->text('content_html')->nullable();
            $table->string('name')->default('');
            $table->longText('content_html_en')->nullable();
            $table->unsignedBigInteger('generated_revision')->nullable();
            $table->unsignedBigInteger('reviewed_infrastructure_revision')->nullable();
            $table->string('generated_signature', 64)->nullable();
            $table->text('operator_type')->nullable();
            $table->text('legal_form')->nullable();
            $table->text('representative')->nullable();
            $table->text('register_type')->nullable();
            $table->text('register_court')->nullable();
            $table->text('register_number')->nullable();
            $table->text('supervisory_authority')->nullable();
            $table->text('professional_chamber')->nullable();
            $table->text('professional_title')->nullable();
            $table->text('professional_country')->nullable();
            $table->text('professional_rules')->nullable();
            $table->text('professional_rules_url')->nullable();
            $table->boolean('register_required')->nullable();
            $table->boolean('supervision_required')->nullable();
            $table->boolean('regulated_profession')->nullable();
            $table->timestamps();
        });

        Schema::create('page_legal_map', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('legal_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['page_id', 'legal_id']);
        });

        Schema::create('passkeys', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('security_audits', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event')->index();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('page_user_permissions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->string('profile')->default(PageAccessLevel::None->value);
            $table->string('design')->default(PageAccessLevel::None->value);
            $table->string('links')->default(PageAccessLevel::None->value);
            $table->string('support')->default(PageAccessLevel::None->value);
            $table->string('analytics')->default(PageAccessLevel::None->value);
            $table->string('media')->default(PageAccessLevel::None->value);
            $table->boolean('can_change_slug')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'page_id']);
            $table->index(['page_id', 'user_id']);
        });

        Schema::create('global_user_permissions', function (Blueprint $table): void {
            $table->foreignUlid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->boolean('legal_create')->default(false);
            $table->boolean('legal_edit')->default(false);
            $table->boolean('legal_delete')->default(false);
            $table->boolean('theme_install')->default(false);
            $table->boolean('theme_uninstall')->default(false);
            $table->boolean('infrastructure_edit')->default(false);
        });

        Schema::create('page_content_save_operations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('request_hash', 64);
            $table->json('response');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('email');
            $table->string('open_email')->nullable()->unique();
            $table->string('role');
            $table->foreignUlid('account_owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 2);
            $table->json('page_access');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['account_owner_id', 'accepted_at', 'revoked_at', 'expires_at']);
        });

        Schema::create('global_settings', function (Blueprint $table): void {
            $table->text('key')->primary();
            $table->text('value');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('recovery_enrollments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('authentication_version');
            $table->timestamp('expires_at')->index();
        });

        Schema::create('media', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('uploader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('display_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('public_access_id')->nullable()->unique();
            $table->timestamp('pending_deletion_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['disk', 'path']);
            $table->index('account_owner_id');
        });

        Schema::create('media_usages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('media_id')->constrained('media')->restrictOnDelete();
            $table->foreignUlid('page_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('link_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('slot')->unique();
            $table->timestamps();
        });

        Schema::create('temporary_assets', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind')->index();
            $table->string('disk');
            $table->string('path');
            $table->string('key');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->boolean('is_public')->default(false);

            $table->foreignUlid('account_owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('reserved_bytes')->default(0);
            $table->foreignUlid('media_id')->nullable()->constrained('media')->restrictOnDelete();
            $table->string('original_name')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['kind', 'key']);
            $table->index('account_owner_id');
        });

        Schema::create('legal_infrastructure', function (Blueprint $table): void {
            $table->string('scope')->primary();
            $table->json('config');
            $table->timestamps();
        });

        Schema::create('page_view_eu_attribution_receipts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('page_id')->constrained(indexName: 'page_view_attribution_receipts_page_id_foreign')->cascadeOnDelete();
            $table->foreignUlid('page_view_id')->nullable()->constrained(indexName: 'page_view_attribution_receipts_page_view_id_foreign')->cascadeOnDelete();
            $table->foreignUlid('page_view_daily_id')->nullable()->constrained('page_view_daily', indexName: 'page_view_attribution_receipts_page_view_daily_id_foreign')->cascadeOnDelete();
            $table->char('utm_hmac', 64);
            $table->timestamp('created_at')->index('eu_receipts_created_at_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER INDEX page_view_eu_attribution_receipts_pkey RENAME TO page_view_attribution_receipts_pkey');
        }

        foreach (GlobalSetting::cases() as $setting) {
            DB::table('global_settings')->insert(['key' => $setting->value, 'value' => 'false']);
        }
        DB::table('global_settings')->insert(['key' => 'legal_infrastructure_revision', 'value' => '0']);

        foreach (['backups', 'database', 'hosting', 'mail', 'monitoring', 'proxy', 'storage'] as $scope) {
            DB::table('legal_infrastructure')->insert([
                'scope' => $scope,
                'config' => json_encode(['status' => 'not_used', 'services' => []]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_view_eu_attribution_receipts');
        Schema::dropIfExists('legal_infrastructure');
        Schema::dropIfExists('temporary_assets');
        Schema::dropIfExists('media_usages');
        Schema::dropIfExists('media');
        Schema::dropIfExists('recovery_enrollments');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('global_settings');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('page_content_save_operations');
        Schema::dropIfExists('global_user_permissions');
        Schema::dropIfExists('page_user_permissions');
        Schema::dropIfExists('security_audits');
        Schema::dropIfExists('passkeys');
        Schema::dropIfExists('page_legal_map');
        Schema::dropIfExists('legals');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('link_click_daily');
        Schema::dropIfExists('page_view_daily');
        Schema::dropIfExists('link_clicks');
        Schema::dropIfExists('page_views');
        Schema::dropIfExists('links');
        Schema::dropIfExists('sessions');

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropForeign(['owner_user_id']);
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::table('users')->whereNotNull('account_owner_id')->update(['account_owner_id' => null]);
        }

        Schema::dropIfExists('users');
        Schema::dropIfExists('pages');
    }

    private function utmColumns(Blueprint $table): void
    {
        $table->string('utm_source')->nullable();
        $table->string('utm_medium')->nullable();
        $table->string('utm_campaign')->nullable();
        $table->string('utm_term')->nullable();
        $table->string('utm_content')->nullable();
    }
};
