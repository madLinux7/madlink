<?php

declare(strict_types=1);

namespace App\Console\Commands\page;

use App\Models\Page;
use App\Services\PageQrCodeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('page:qrcodes:generate')]
#[Description('Generate QR code SVGs for existing pages')]
class GeneratePageQrCodes extends Command
{
    public function __construct(
        private readonly PageQrCodeService $pageQrCodeService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $failed = Page::withoutGlobalScopes()
            ->lazyById()
            ->reject(fn (Page $page): bool => $this->pageQrCodeService->generate($page))
            ->count();

        if ($failed > 0) {
            $this->error("{$failed} QR code SVGs could not be written.");

            return self::FAILURE;
        }

        $this->info('QR code SVGs generated.');

        return self::SUCCESS;
    }
}
