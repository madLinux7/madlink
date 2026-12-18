<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Link;
use App\Models\Page;
use App\Services\CssSanitizer;
use Composer\InstalledVersions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

#[Signature('css:resanitize')]
#[Description('Sanitize stored page and link CSS again after the CSS sanitizer changed')]
class CssResanitizeCommand extends Command
{
    private const string MARKER_KEY = 'css_sanitizer_marker';

    public function handle(CssSanitizer $sanitizer): int
    {
        $marker = hash('sha256', File::get(app_path('Services/CssSanitizer.php'))
            .(string) InstalledVersions::getVersion('sabberworm/php-css-parser'));

        if (DB::table('global_settings')->where('key', self::MARKER_KEY)->value('value') === $marker) {
            $this->info('Stored CSS is current.');

            return self::SUCCESS;
        }

        // Both sanitizer methods turn every error into '', which would otherwise empty every row.
        if (
            $sanitizer->sanitizeStylesheet('.madlink-check {color: #123456;}') === ''
            || $sanitizer->sanitizeDeclarations('color: #123456') === ''
        ) {
            $this->error('The CSS sanitizer rejects valid CSS. Stored CSS was left unchanged.');

            return self::FAILURE;
        }

        $rewritten = 0;
        foreach ([Page::class, Link::class] as $modelClass) {
            $modelClass::withoutGlobalScopes()
                ->select(['id', 'custom_css'])
                ->whereNotNull('custom_css')
                ->lazyById()
                ->each(function (Model $row) use (&$rewritten): void {
                    // Reassigning runs the model's sanitizing mutator.
                    $row->setAttribute('custom_css', $row->getAttribute('custom_css'));
                    if ($row->isDirty('custom_css')) {
                        // A plain update keeps save() quota transactions, observers and timestamps out of a maintenance rewrite.
                        DB::table($row->getTable())->where('id', $row->getKey())->update([
                            'custom_css' => $row->getAttributes()['custom_css'],
                        ]);
                        $rewritten++;
                    }
                });
        }

        DB::table('global_settings')->updateOrInsert(['key' => self::MARKER_KEY], ['value' => $marker]);
        $this->info("Sanitized stored CSS again; {$rewritten} row(s) changed.");

        return self::SUCCESS;
    }
}
