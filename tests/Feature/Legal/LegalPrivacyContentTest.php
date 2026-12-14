<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Models\User;
use App\Services\LegalInfrastructureSnapshot;
use App\Services\LegalService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalPrivacyContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_languages_render_shared_facts_and_escape_content(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->whereKey('hosting')->update(['config' => ['status' => 'configured', 'services' => [['provider' => '<script>provider</script>', 'evidence_notes' => 'PRIVATE-NOTE']]]]);
        foreach (['de', 'en'] as $lang) {
            $html = app(LegalService::class)->renderPrivacyPreview(['dsb_status' => 'appointed', 'dsb_contact' => 'officer@example.com'], $lang);
            $this->assertStringContainsString('&lt;script&gt;provider&lt;/script&gt;', $html);
            $this->assertStringContainsString('officer@example.com', $html);
            $this->assertStringContainsString('Google', $html);
            $this->assertStringNotContainsString('PRIVATE-NOTE', $html);
            $this->assertStringNotContainsString('navigator.sendBeacon', $html);
            $this->assertStringNotContainsString('localStorage', $html);
        }
    }

    public function test_addresses_preserve_line_breaks_and_escape_html_in_both_languages(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->whereKey('hosting')->update(['config' => [
            'status' => 'configured',
            'services' => [['address' => "Provider Street 1\r\n<script>provider</script>\r\nBerlin"]],
        ]]);

        foreach (['de', 'en'] as $lang) {
            $html = app(LegalService::class)->renderPrivacyPreview([
                'address' => "Operator Street 2\n<script>operator</script>\nHamburg",
            ], $lang);

            $this->assertStringContainsString("Operator Street 2<br />\n&lt;script&gt;operator&lt;/script&gt;<br />\nHamburg", $html);
            $this->assertStringContainsString("Provider Street 1<br />\r\n&lt;script&gt;provider&lt;/script&gt;<br />\r\nBerlin", $html);
            $this->assertStringNotContainsString('<script>operator</script>', $html);
            $this->assertStringNotContainsString('<script>provider</script>', $html);
        }
    }

    #[TestWith(['de', 'Datenschutzbeauftragter'])]
    #[TestWith(['en', 'Data protection officer'])]
    public function test_partial_details_preserve_supplied_information_without_empty_entries_or_assumed_transfer_status(string $lang, string $officerHeading): void
    {
        $snapshot = new LegalInfrastructureSnapshot(true, 1, [
            'hosting' => ['status' => 'configured', 'services' => [
                [
                    'provider' => '',
                    'address' => "Example Street 1\nBerlin",
                    'countries' => [],
                    'purpose' => ' ',
                    'third_country_status' => 'unknown',
                    'target_country' => 'Operator-supplied country',
                ],
                [],
            ]],
        ], null);
        $html = app(LegalService::class)->renderPrivacyPreview([
            'dsb_status' => 'appointed', 'dsb_contact' => '',
        ], $lang, snapshot: $snapshot);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        $this->assertCount(1, $xpath->query('//section[@class="privacy-service"]'));
        $this->assertCount(0, $xpath->query('//h5'));
        $this->assertCount(2, $xpath->query('//dl/dt'));
        $this->assertCount(2, $xpath->query('//dl/dd'));
        $this->assertCount(0, $xpath->query('//dt[not(normalize-space())] | //dd[not(normalize-space())]'));
        $this->assertStringContainsString("Example Street 1<br />\nBerlin", $html);
        $this->assertStringContainsString('Operator-supplied country', $html);
        $this->assertStringNotContainsString('Drittlandstatus', $html);
        $this->assertStringNotContainsString($officerHeading, $html);
        preg_match_all('/<h3[^>]*>(\d+)\. /', $html, $headings);
        $this->assertSame(range(1, \count($headings[1])), array_map('intval', $headings[1]));
    }

    #[TestWith(['de', 'erfolgt keine Übermittlung außerhalb des EWR', 'kontakt@example.test anfordern'])]
    #[TestWith(['en', 'does not transfer data outside the EEA', 'you can request a copy by emailing'])]
    public function test_transfer_information_and_copy_request_are_scoped_to_the_service(string $lang, string $noTransfer, string $copyRequest): void
    {
        foreach (['yes', 'no', 'unknown'] as $status) {
            $snapshot = new LegalInfrastructureSnapshot(true, 1, [
                'hosting' => ['status' => 'configured', 'services' => [[
                    'provider' => 'Beispieldienst',
                    'third_country_status' => $status,
                    'target_country' => 'Beispielland',
                    'transfer_mechanism' => 'Vertragsklauseln, einsehbar im Vertragsportal',
                ]]],
            ], null);
            $html = app(LegalService::class)->renderPrivacyPreview(['email' => 'kontakt@example.test'], $lang, snapshot: $snapshot);
            $this->assertSame($status !== 'no', str_contains($html, 'Beispielland'));
            $this->assertSame($status !== 'no', str_contains($html, 'einsehbar im Vertragsportal'));
            $this->assertSame($status === 'no', str_contains($html, $noTransfer));
            $this->assertSame($status === 'yes', str_contains($html, $copyRequest));
        }
    }

    public function test_each_infrastructure_provider_has_its_own_heading_and_description_list(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->whereKey('hosting')->update(['config' => [
            'status' => 'configured',
            'services' => [
                ['provider' => '<script>First Provider</script>', 'address' => 'First Street 1', 'evidence_notes' => 'PRIVATE-FIRST'],
                ['provider' => 'Second Provider', 'address' => 'Second Street 2', 'evidence_notes' => 'PRIVATE-SECOND'],
            ],
        ]]);

        foreach (['de', 'en'] as $lang) {
            $html = app(LegalService::class)->renderPrivacyPreview([], $lang);
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $providers = $xpath->query('//section[h5]');

            $this->assertCount(2, $providers);
            foreach (['<script>First Provider</script>', 'Second Provider'] as $index => $provider) {
                $section = $providers->item($index);
                $this->assertSame($provider, trim($xpath->query('./h5', $section)->item(0)->textContent));
                $this->assertCount(1, $xpath->query('./dl', $section));
                $this->assertSame($index === 0 ? 'First Street 1' : 'Second Street 2', trim($xpath->query('./dl/dd', $section)->item(0)->textContent));
                $this->assertSame($xpath->query('./dl/dt', $section)->length, $xpath->query('./dl/dd', $section)->length);
            }
            $this->assertCount(0, $xpath->query('//script'));
            $this->assertStringNotContainsString('PRIVATE-FIRST', $html);
            $this->assertStringNotContainsString('PRIVATE-SECOND', $html);
        }
    }

    public function test_retained_services_are_not_rendered_when_category_is_not_configured(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);

        foreach (['not_used'] as $status) {
            LegalInfrastructure::query()->whereKey('hosting')->update(['config' => [
                'status' => $status,
                'services' => [['provider' => 'Retained Hosting Provider']],
            ]]);

            foreach (['de', 'en'] as $lang) {
                $html = app(LegalService::class)->renderPrivacyPreview([], $lang);
                $this->assertStringNotContainsString('Retained Hosting Provider', $html);
            }
        }
    }

    public function test_optional_sections_are_omitted_and_headings_are_consecutive_in_both_languages(): void
    {
        foreach ([false, true] as $enabled) {
            DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => $enabled ? 'true' : 'false']);
            foreach ([false, true] as $configured) {
                LegalInfrastructure::query()->update(['config' => ['status' => 'not_used', 'services' => []]]);
                LegalInfrastructure::query()->whereKey('hosting')->update(['config' => [
                    'status' => $configured ? 'configured' : 'not_used',
                    'services' => [['provider' => 'Visible Provider']],
                ]]);
                foreach (['not_appointed', 'appointed'] as $officer) {
                    foreach (['', 'Extra processing'] as $extra) {
                        foreach (['de', 'en'] as $lang) {
                            $config = [
                                'dsb_status' => $officer, 'dsb_contact' => 'officer@example.test',
                                'additional_processing' => $extra,
                            ];
                            $service = app(LegalService::class);
                            $snapshot = $service->infrastructureSnapshot();
                            $html = $service->renderPrivacyPreview($config, $lang, snapshot: $snapshot);
                            $legal = new Legal(['type' => LegalType::PrivacyPolicy, 'privacy_config' => $config]);
                            $this->assertSame($html, $service->resolvedContent($legal, $lang, snapshot: $snapshot));
                            $this->assertSame($html, $lang === 'de' ? $legal->content_html : $legal->content_html_en);
                            preg_match_all('/<h3[^>]*>(\d+)\. ([^<]+)<\/h3>/', $html, $headings);
                            $count = 5 + ($officer === 'appointed' ? 1 : 0) + ($enabled && $configured ? 1 : 0) + ($extra !== '' ? 1 : 0);
                            $this->assertSame(range(1, $count), array_map('intval', $headings[1]));
                            $this->assertSame($officer === 'appointed', str_contains($html, 'officer@example.test'));
                            $this->assertSame($enabled && $configured, str_contains($html, 'Visible Provider'));
                            $titles = implode(' ', $headings[2]);
                            $this->assertSame($enabled && $configured, str_contains($titles, $lang === 'de' ? 'Infrastruktur' : 'Infrastructure'));
                            $this->assertSame($officer === 'appointed', str_contains($titles, $lang === 'de' ? 'Datenschutzbeauftragter' : 'Data protection officer'));
                            $this->assertSame($extra !== '', str_contains($titles, $lang === 'de' ? 'Ergänzende Datenschutzhinweise' : 'Supplementary data protection notices'));
                            $this->assertStringNotContainsString($lang === 'de' ? 'Nicht verwendet.' : 'Not used.', $html);
                            if (! $enabled || ! $configured) {
                                $this->assertStringNotContainsString($lang === 'de' ? 'Anbieterfristen und Backupregeln' : 'Provider retention and backup rules', $html);
                            }
                        }
                    }
                }
            }
        }
    }

    public function test_german_contact_section_requires_an_address_and_objection_has_its_own_paragraph(): void
    {
        $service = app(LegalService::class);
        foreach ([null, 'betreiber@example.test'] as $email) {
            $html = $service->renderPrivacyPreview(['email' => $email], 'de');
            $this->assertSame($email !== null, str_contains($html, '<h4>Kontakt per E-Mail</h4>'));
            if ($email !== null) {
                $this->assertStringContainsString('Wenn Sie an betreiber@example.test schreiben', $html);
            }
            $this->assertMatchesRegularExpression('~<h4>Ihr Widerspruchsrecht nach Art\. 21 DSGVO</h4>\s*<p>[^<]+widersprechen~u', $html);
        }
    }

    public function test_retention_text_reflects_the_configured_periods_in_both_languages(): void
    {
        config(['madlink.favicon_cache_days' => 12]);
        foreach ([1, 90, null] as $days) {
            config(['madlink.analytics_retention_days' => $days]);
            $html = app(LegalService::class)->renderPrivacyPreview([], 'de');
            $text = preg_replace('/\s+/u', ' ', strip_tags($html));

            $english = app(LegalService::class)->renderPrivacyPreview([], 'en');
            $englishText = preg_replace('/\s+/u', ' ', strip_tags($english));
            $this->assertStringContainsString('interval in days is 12', $englishText);
            $this->assertSame($days !== null, str_contains($englishText, 'Every Sunday at 04:00'));
            $this->assertStringContainsString(match ($days) {
                1 => 'more than 1 day ago',
                90 => 'more than 90 days ago',
                null => 'not automatically deleted based on their age',
            }, $englishText);

            $this->assertStringContainsString('mindestens 12 Tage alt', $text);
            $this->assertStringContainsString('Täglich um 03:00 Uhr', $text);
            $this->assertSame($days !== null, str_contains($text, 'Jeden Sonntag um 04:00 Uhr'));
            $this->assertStringContainsString(match ($days) {
                1 => 'mehr als 1 Tag zurückliegt',
                90 => 'mehr als 90 Tage zurückliegt',
                null => 'keine automatische Löschung nach Alter',
            }, $text);
        }
    }

    public function test_forwarding_depends_on_current_page_and_does_not_leak_to_other_page(): void
    {
        $enabled = new Page(['forward_utms' => true]);
        $disabled = new Page(['forward_utms' => false]);
        $service = app(LegalService::class);
        $this->assertStringContainsString('This page forwards incoming UTM', $service->renderPrivacyPreview([], 'en', null, $enabled));
        $this->assertStringNotContainsString('This page forwards incoming UTM', $service->renderPrivacyPreview([], 'en', null, $disabled));
        $this->assertStringNotContainsString('Forwarding campaign parameters', $service->renderPrivacyPreview([], 'en'));
        config(['madlink.analytics_retention_days' => null]);
        $this->assertStringContainsString('Daily totals are not automatically deleted', $service->renderPrivacyPreview([], 'en'));
    }

    public function test_foreign_page_preview_is_rejected(): void
    {
        $user = User::factory()->withGlobalPermissions(['legal_edit' => true])->create();
        $page = Page::factory()->create();
        $this->actingAs($user)->postJson('/api/v1/legals/preview/privacy', ['privacy_config' => ['company' => 'Operator'], 'page_slug' => $page->slug])->assertForbidden();
    }

    public function test_notice_matches_consent_mode_and_page_forwarding_in_both_languages(): void
    {
        foreach ([false, true] as $strict) {
            DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => $strict ? 'true' : 'false']);

            foreach ([false, true] as $forwarding) {
                $page = new Page(['forward_utms' => $forwarding]);
                $html = app(LegalService::class)->renderPrivacyPreview([], 'de', page: $page);

                $english = app(LegalService::class)->renderPrivacyPreview([], 'en', page: $page);
                $this->assertStringContainsString('Basic statistics without campaign parameters', $english);
                $this->assertSame($strict, str_contains($english, 'Marketing preferences'));
                $this->assertSame($strict, str_contains($english, 'localStorage'));
                $this->assertSame($strict, str_contains($english, 'daily cleanup at 03:00'));
                $this->assertSame($strict, str_contains($english, 'Article 6(1)(a) GDPR'));
                $this->assertSame(! $strict, str_contains($english, 'analyses the supplied campaign values'));
                $this->assertSame(! $strict, str_contains($english, 'legitimate interest is to evaluate campaigns'));
                $this->assertSame($forwarding, str_contains($english, '<h4>Forwarding campaign parameters</h4>'));
                $this->assertSame($strict && $forwarding, str_contains($english, 'separate consent'));

                $this->assertStringContainsString('Basisstatistik ohne Kampagnenparameter', $html);
                $this->assertStringContainsString('Art. 6 Abs. 1 lit. f DSGVO', $html);
                $this->assertSame($strict, str_contains($html, 'localStorage'));
                $this->assertSame($strict, str_contains($html, 'Zuordnung nach Ihrer Einwilligung'));
                $this->assertSame($strict, str_contains($html, 'täglicher Bereinigungslauf um 03:00 Uhr'));
                $this->assertStringNotContainsString('ohne feste Frist bestehen bleiben', $html);
                $this->assertSame($strict, str_contains($html, 'Marketing Präferenzen'));
                $this->assertSame($strict, str_contains($html, 'Art. 6 Abs. 1 lit. a DSGVO'));
                $this->assertSame(! $strict, str_contains($html, 'berechtigte Interesse besteht darin, Kampagnen auszuwerten'));
                $this->assertStringNotContainsString('TDDDG', $html);
                $this->assertStringNotContainsString('TDDDG', $english);
                $this->assertSame($forwarding, str_contains($html, '<h4>Weitergabe von Kampagnenparametern</h4>'));
                $this->assertSame($strict && $forwarding, str_contains($html, 'gesonderten Einwilligung'));
            }
        }
    }

    public function test_instance_variant_replaces_page_statistics_with_the_dashboard_section_in_both_languages(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->update(['config' => ['status' => 'not_used', 'services' => []]]);
        LegalInfrastructure::query()->whereKey('hosting')->update(['config' => ['status' => 'configured', 'services' => [['provider' => 'Visible Provider']]]]);
        config(['session.cookie' => 'custom-session', 'session.lifetime' => 90, 'madlink.audit_retention_days' => null]);
        $config = [
            'company' => 'Operator GmbH', 'email' => 'operator@example.test',
            'dsb_status' => 'appointed', 'dsb_contact' => 'officer@example.test',
            'additional_processing' => 'Extra processing',
        ];
        $expected = [
            'de' => [
                'titles' => ['Verantwortlicher und Geltungsbereich', 'Datenschutzbeauftragter', 'Auslieferung', 'Konto und Dashboard', 'Infrastruktur', 'Ergänzende Datenschutzhinweise', 'Rechte und Kontakt'],
                'absent' => ['Seitenaufrufe und Linkklicks', 'Website-Symbole und Medien', 'gilt für den Besuch dieser öffentlichen Seite', 'Seitenbetreiber'],
                'present' => ['IP-Adresse', '90 Minuten', 'Für das Sicherheitsprotokoll ist keine automatische Löschung'],
            ],
            'en' => [
                'titles' => ['Controller and scope', 'Data protection officer', 'Delivery', 'Account and dashboard', 'Infrastructure', 'Supplementary data protection notices', 'Rights and contact'],
                'absent' => ['Page views and link clicks', 'Website icons and media', 'applies when you visit this public page', 'page operator'],
                'present' => ['IP address', '90 minutes'],
            ],
        ];

        foreach ($expected as $lang => $facts) {
            $html = app(LegalService::class)->renderPrivacyPreview($config, $lang, instance: true);
            preg_match_all('/<h3[^>]*>(\d+)\. ([^<]+)<\/h3>/', $html, $headings);
            $this->assertSame(range(1, \count($facts['titles'])), array_map('intval', $headings[1]));
            $this->assertSame($facts['titles'], array_map('trim', $headings[2]));
            foreach (['Operator GmbH', 'officer@example.test', 'Visible Provider', 'Extra processing', 'operator@example.test', 'custom-session', 'XSRF-TOKEN', ...$facts['present']] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            foreach ($facts['absent'] as $text) {
                $this->assertStringNotContainsString($text, $html);
            }
            $this->assertStringNotContainsString('TDDDG', $html);
        }
    }

    public function test_instance_variant_follows_session_and_audit_settings(): void
    {
        config(['session.lifetime' => 2880, 'madlink.audit_retention_days' => 1]);

        $german = app(LegalService::class)->renderPrivacyPreview([], 'de', instance: true);
        $this->assertStringContainsString('2 Tage (2880 Minuten)', $german);
        $this->assertStringContainsString('älter als 1', $german);
        $this->assertStringNotContainsString('keine automatische Löschung nach Alter', $german);

        config(['session.expire_on_close' => true]);
        $this->assertStringContainsString('kein Ablaufdatum', app(LegalService::class)->renderPrivacyPreview([], 'de', instance: true));
        $this->assertStringContainsString('2 days (2880 minutes)', app(LegalService::class)->renderPrivacyPreview([], 'en', instance: true));
    }

    public function test_instance_rendering_does_not_change_the_stored_text(): void
    {
        $service = app(LegalService::class);
        $legal = $service->createLegal(['type' => LegalType::PrivacyPolicy->value, 'privacy_config' => ['company' => 'Operator GmbH']]);
        $stored = $legal->fresh()->only(['content_html', 'content_html_en', 'generated_revision', 'generated_signature', 'updated_at']);

        foreach (['de', 'en'] as $lang) {
            $html = $service->resolvedContent($legal, $lang, instance: true);
            $this->assertStringContainsString($lang === 'de' ? 'Konto und Dashboard' : 'Account and dashboard', $html);
            $this->assertNotSame($lang === 'de' ? $stored['content_html'] : $stored['content_html_en'], $html);
        }

        $this->assertEquals($stored, $legal->fresh()->only(array_keys($stored)));
        $this->assertStringContainsString('Seitenaufrufe und Linkklicks', $legal->fresh()->content_html);

        $external = $service->createLegal(['type' => LegalType::PrivacyPolicy->value, 'external_url' => 'https://example.com/privacy']);
        $this->assertNull($service->resolvedContent($external, 'de', instance: true));
    }
}
