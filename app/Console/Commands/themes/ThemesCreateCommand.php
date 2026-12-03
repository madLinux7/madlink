<?php

declare(strict_types=1);

namespace App\Console\Commands\themes;

use App\Enums\LinkType;
use App\Theming\ThemeGenerator;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class ThemesCreateCommand extends Command
{
    protected $signature = 'themes:create
        {--slug= : Unique theme slug}
        {--name= : Display name}
        {--link-type= : link_button or link_tile}
        {--avatar-customizable= : true or false}';

    protected $description = 'Create a validated local theme from a built-in template';

    public function handle(ThemeGenerator $generator): int
    {
        if (! app()->environment('local')) {
            $this->error('Theme generation requires APP_ENV=local.');

            return self::FAILURE;
        }
        try {
            $values = [];
            foreach (['slug', 'name', 'link-type', 'avatar-customizable'] as $key) {
                $value = $this->option($key);
                if ($value === null) {
                    if (! $this->input->isInteractive()) {
                        throw new RuntimeException('Missing required option --'.$key.'.');
                    }
                    $value = $this->ask($key);
                }
                if (! is_string($value) || trim($value) === '') {
                    throw new RuntimeException('Missing required value for --'.$key.'.');
                }
                $values[$key] = $value;
            }
            if (! in_array($values['avatar-customizable'], ['true', 'false'], true)) {
                throw new RuntimeException('avatar-customizable must be exactly true or false.');
            }
            $linkType = LinkType::tryFrom($values['link-type']) ?? throw new RuntimeException(
                'link-type must be link_button or link_tile.',
            );
            $this->trap([SIGINT, SIGTERM], static function (): void {
                throw new RuntimeException('Theme generation aborted.');
            });
            $path = $generator->create(
                $values['slug'],
                $values['name'],
                $linkType,
                $values['avatar-customizable'] === 'true',
            );
            $this->info('Theme created: '.$path);
            $this->info(
                'Validation passed. Select the theme in the dashboard or existing themes API; local changes are detected automatically.',
            );
            $this->line(
                'Next: edit the generated files. Add your author and repository_url before a future catalog submission.',
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
