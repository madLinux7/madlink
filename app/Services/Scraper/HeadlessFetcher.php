<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use App\Enums\ScrapePlatform;
use App\Services\RestrictedHttpFetcher;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Message;
use HeadlessChromium\Exception\BrowserConnectionFailed;
use HeadlessChromium\Page;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Fetches fully-rendered HTML via headless Chromium using chrome-php/chrome (CDP).
 *
 * Used as fallback when static HTTP gets blocked by Cloudflare / JS challenges.
 * Patches navigator.webdriver and disables automation signals to reduce detection.
 */
class HeadlessFetcher
{
    private const int NAVIGATION_TIMEOUT_MS = 15_000;

    private const int PAGE_SETTLE_DELAY_MS = 2_000;

    public function __construct(
        private readonly RestrictedHttpFetcher $remote,
    ) {}

    /**
     * Fetch the fully-rendered HTML of a URL using headless Chromium.
     *
     * @throws RuntimeException When Chromium is unavailable or navigation fails
     */
    public function fetch(string $url): string
    {
        if (ScrapePlatform::fromUrl($url) === null) {
            throw new RuntimeException('Headless scraping requires a supported platform URL.');
        }

        $chromePath = config('scraper.chromium_path', 'chromium-browser');

        try {
            $browserFactory = new BrowserFactory($chromePath);

            $browser = $browserFactory->createBrowser([
                'headless' => true,
                'noSandbox' => true,
                'windowSize' => [1920, 1080],
                'proxyServer' => 'http://madlink-egress.invalid:9',
                'proxyBypassList' => '<-loopback>',
                'customFlags' => [
                    '--disable-blink-features=AutomationControlled',
                    '--disable-dev-shm-usage',
                    '--disable-gpu',
                    '--no-first-run',
                    '--disable-extensions',
                    '--disable-default-apps',
                    '--disable-infobars',
                    '--host-resolver-rules=MAP * ~NOTFOUND',
                    '--disable-background-networking',
                    '--disable-quic',
                    '--force-webrtc-ip-handling-policy=disable_non_proxied_udp',
                ],
                'userAgent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Safari/537.36',
            ]);
        } catch (BrowserConnectionFailed $e) {
            throw new RuntimeException(
                'Headless Chromium is not available. Ensure chromium-browser is installed. '.$e->getMessage(),
            );
        }

        try {
            $page = $browser->createPage();
            $this->restrictRequests($page);

            // Patch navigator.webdriver before any page loads
            $page->evaluate(<<<'JS'
                    Object.defineProperty(navigator, 'webdriver', { get: () => undefined });
                    Object.defineProperty(navigator, 'languages', { get: () => ['en-US', 'en'] });
                    Object.defineProperty(navigator, 'plugins', { get: () => [1, 2, 3, 4, 5] });
                    window.chrome = { runtime: {} };
                JS);

            $page->navigate($url)->waitForNavigation('networkIdle', self::NAVIGATION_TIMEOUT_MS);

            // Let JS-rendered content settle (Cloudflare challenge, SPA hydration)
            usleep(self::PAGE_SETTLE_DELAY_MS * 1000);

            $html = $page->getHtml();

            if (\strlen($html) > RestrictedHttpFetcher::HTML_MAX_BYTES) {
                throw new RuntimeException('Rendered HTML exceeds the download limit.');
            }

            if (empty($html)) {
                throw new RuntimeException('Headless browser returned empty HTML.');
            }

            return $html;
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Headless fetch failed');

            throw new RuntimeException('Headless browser failed to fetch the profile safely.', 0, $e);
        } finally {
            $browser->close();
        }
    }

    /**
     * Chromium has no direct HTTP, WebSocket, QUIC or non-proxied WebRTC egress.
     * Only intercepted HTTP requests are fulfilled through the pinned PHP transport.
     * Other targets (workers/popups) remain behind the unreachable proxy.
     */
    private function restrictRequests(Page $page): void
    {
        $session = $page->getSession();
        $remainingBytes = 20 * 1024 * 1024;
        $remainingRequests = 100;
        $deadline = microtime(true) + (self::NAVIGATION_TIMEOUT_MS / 1000);
        $session->on('method:Fetch.requestPaused', function (array $event) use (
            $session,
            &$remainingBytes,
            &$remainingRequests,
            $deadline,
        ): void {
            $requestId = $event['requestId'];
            try {
                if (
                    ! \in_array($event['request']['method'], ['GET', 'HEAD', 'POST', 'OPTIONS'], true)
                    || --$remainingRequests < 0
                    || $remainingBytes <= 0
                    || microtime(true) > $deadline
                ) {
                    throw new RuntimeException('Browser request exceeds the scraping limits.');
                }

                $headers = array_filter(
                    $event['request']['headers'],
                    fn (string $name): bool => \in_array(
                        strtolower($name),
                        [
                            'accept',
                            'accept-language',
                            'user-agent',
                            'content-type',
                            'cookie',
                            'origin',
                            'referer',
                            'access-control-request-method',
                            'access-control-request-headers',
                        ],
                        true,
                    ),
                    ARRAY_FILTER_USE_KEY,
                );
                $response = $this->remote->request(
                    $event['request']['method'],
                    $event['request']['url'],
                    min($remainingBytes, RestrictedHttpFetcher::HTML_MAX_BYTES),
                    $headers,
                    $event['request']['postData'] ?? '',
                    followRedirects: false,
                );
                $body = $response->body();
                $remainingBytes -= \strlen($body);
                $responseHeaders = [];
                foreach ($response->headers() as $name => $values) {
                    if (\in_array(
                        strtolower($name),
                        ['content-encoding', 'content-length', 'transfer-encoding', 'connection', 'alt-svc'],
                        true,
                    )) {
                        continue;
                    }
                    foreach ($values as $value) {
                        $responseHeaders[] = ['name' => $name, 'value' => $value];
                    }
                }
                $session->sendMessage(new Message('Fetch.fulfillRequest', [
                    'requestId' => $requestId,
                    'responseCode' => $response->status(),
                    'responseHeaders' => $responseHeaders,
                    'body' => base64_encode($body),
                ]));
            } catch (Throwable) {
                $session->sendMessage(new Message('Fetch.failRequest', [
                    'requestId' => $requestId,
                    'errorReason' => 'BlockedByClient',
                ]));
            }
        });
        $session->sendMessageSync(new Message('Network.setBypassServiceWorker', ['bypass' => true]));
        $session->sendMessageSync(new Message('Fetch.enable', [
            'patterns' => [['urlPattern' => '*', 'requestStage' => 'Request']],
        ]));
    }

    /**
     * Check whether link import is enabled and headless Chromium is installed.
     */
    public function isAvailable(): bool
    {
        if (! config('scraper.enabled')) {
            return false;
        }

        $chromePath = config('scraper.chromium_path', 'chromium-browser');
        $result = @exec('which '.escapeshellarg($chromePath).' 2>/dev/null', $output, $exitCode);

        return $exitCode === 0 && ! empty($result);
    }
}
