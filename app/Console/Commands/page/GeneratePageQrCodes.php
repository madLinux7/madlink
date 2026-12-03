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
        Page::withoutGlobalScopes()
            ->lazyById()
            ->each(fn (Page $page) => $this->pageQrCodeService->generate($page));

        $this->info('QR code SVGs generated.');

        return self::SUCCESS;
    }
}
