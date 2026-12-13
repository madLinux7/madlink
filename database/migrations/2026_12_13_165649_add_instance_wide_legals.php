<?php

declare(strict_types=1);

use App\Enums\LegalType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conflictingSlugs = DB::table('pages')
            ->whereIn(DB::raw('LOWER(slug)'), LegalType::publicPaths())
            ->pluck('slug');
        if ($conflictingSlugs->isNotEmpty()) {
            throw new RuntimeException(
                'Instance legal pages need the paths of these page addresses. Rename the pages before updating: '
                .$conflictingSlugs->implode(', '),
            );
        }

        Schema::table('legals', function (Blueprint $table): void {
            $table->boolean('instance_wide')->default(false);
        });
        Schema::table('global_user_permissions', function (Blueprint $table): void {
            $table->boolean('instance_wide_legals_edit')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('legals', function (Blueprint $table): void {
            $table->dropColumn('instance_wide');
        });
        Schema::table('global_user_permissions', function (Blueprint $table): void {
            $table->dropColumn('instance_wide_legals_edit');
        });
    }
};
