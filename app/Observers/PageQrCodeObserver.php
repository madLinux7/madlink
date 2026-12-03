<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Page;
use App\Services\PageQrCodeService;

class PageQrCodeObserver
{
    public function __construct(
        private readonly PageQrCodeService $pageQrCodeService,
    ) {}

    public function created(Page $page): void
    {
        $this->pageQrCodeService->generate($page);
    }

    public function updated(Page $page): void
    {
        if ($page->wasChanged('slug')) {
            $this->pageQrCodeService->generate($page);
        }
    }

    public function deleted(Page $page): void
    {
        $this->pageQrCodeService->delete($page);
    }
}
