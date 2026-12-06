<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Storage;

class PageQrCodeService
{
    private const string DIRECTORY = 'uploads/qr-codes';

    public function generate(Page $page): bool
    {
        $stored = Storage::disk('public')->put(
            $this->path($page),
            Builder::create()
                ->writer(new SvgWriter)
                ->data($page->publicUrl())
                ->encoding(new Encoding('UTF-8'))
                ->errorCorrectionLevel(ErrorCorrectionLevel::Medium)
                ->size(160)
                ->margin(0)
                ->roundBlockSizeMode(RoundBlockSizeMode::Enlarge)
                ->backgroundColor(new Color(255, 255, 255, 127))
                ->build()
                ->getString(),
        );
        if (! $stored) {
            // A failed write leaves an empty or short file that url() would serve.
            $this->delete($page);
        }

        return $stored;
    }

    public function url(Page $page): ?string
    {
        $path = $this->path($page);

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        $version = substr(hash('sha256', $page->publicUrl()), 0, 12);

        return Storage::disk('public')->url($path).'?v='.$version;
    }

    public function delete(Page $page): void
    {
        Storage::disk('public')->delete($this->path($page));
    }

    private function path(Page $page): string
    {
        return self::DIRECTORY.'/'.$page->id.'.svg';
    }
}
