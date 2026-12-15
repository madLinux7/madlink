<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Theming\Manifest\TomlManifest;
use Illuminate\Support\Facades\File;
use Tests\Concerns\PnpmProductionInventory;
use Tests\TestCase;

final class AboutAndLicenseTest extends TestCase
{
    public function test_anonymous_response_has_a_stable_public_contract_and_original_agpl(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $response = $this->getJson('/api/v1/about-and-license')->assertOk();
        $json = $response->json();
        $this->assertSame(['data', 'message', 'errors'], array_keys($json));
        $this->assertSame('Success', $json['message']);
        $this->assertNull($json['errors']);
        $this->assertSame(
            ['application', 'license', 'source', 'notices', 'third_party', 'license_texts'],
            array_keys($json['data']),
        );
        $this->assertSame('0.1.0', $json['data']['application']['version']);
        $this->assertSame('AGPL-3.0-or-later', $json['data']['license']['spdx']);
        $this->assertArrayNotHasKey('text', $json['data']['license']);
        $this->assertSame(
            ['license-rights', 'warranty', 'responsibilities'],
            array_column($json['data']['notices'], 'id'),
        );
        foreach ($json['data']['notices'] as $notice) {
            $this->assertIsString($notice['text']);
        }
    }

    public function test_language_selects_only_the_requested_translation_and_defaults_to_english(): void
    {
        $default = $this->getJson('/api/v1/about-and-license')->assertOk()->json('data');
        $english = $this->getJson('/api/v1/about-and-license?lang=en')->assertOk()->json('data');
        $german = $this->getJson('/api/v1/about-and-license?lang=de')->assertOk()->json('data');
        $this->assertSame($english, $default);
        $catalog = json_decode(File::get(resource_path('licenses/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach (['de' => $german, 'en' => $english] as $language => $data) {
            $this->assertIsString($data['license']['explanation']);
            $this->assertIsString($data['source']['notice']);
            foreach ($catalog['third_party'] as $index => $entry) {
                $this->assertSame($entry['notes'][$language], $data['third_party'][$index]['notes']);
            }
        }
        $this->assertNotSame($german['license']['explanation'], $english['license']['explanation']);
        $this->assertNotSame($german['source']['notice'], $english['source']['notice']);
        foreach ($german['notices'] as $index => $notice) {
            $this->assertIsString($notice['text']);
            $this->assertNotSame($notice['text'], $english['notices'][$index]['text']);
        }
        $this->assertSame($german['license_texts'], $english['license_texts']);
        foreach (['fr', '', 'DE', 'lang-array'] as $language) {
            $query = $language === 'lang-array' ? 'lang[]=de' : 'lang='.$language;
            $this
                ->getJson('/api/v1/about-and-license?'.$query)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('lang');
        }
    }

    public function test_version_comes_from_configuration_and_content_does_not_depend_on_role(): void
    {
        config(['madlink.version' => '9.8.7', 'madlink.private_secret' => 'never-publish-this']);
        $anonymous = $this->getJson('/api/v1/about-and-license')->assertOk()->json();
        $this->assertSame('9.8.7', $anonymous['data']['application']['version']);
        foreach (['owner', 'employee', 'superadmin'] as $role) {
            $user = User::factory()->make(['account_owner_id' => null]);
            $user->role = $role;
            $this->actingAs($user);
            $this->assertSame($anonymous, $this->getJson('/api/v1/about-and-license')->assertOk()->json());
        }
        $this->assertStringNotContainsString('never-publish-this', json_encode($anonymous));
    }

    public function test_catalog_has_valid_original_text_references_and_no_internal_evidence(): void
    {
        $data = $this->getJson('/api/v1/about-and-license')->assertOk()->json('data');
        $catalog = json_decode(File::get(resource_path('licenses/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        $ids = array_column($data['license_texts'], 'id');
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertContains($data['license']['license_text_id'], $ids);
        foreach ($catalog['license_texts'] as $text) {
            $bytes = File::get(resource_path('licenses/texts/'.$text['file']));
            $this->assertSame($text['sha256'], hash('sha256', $bytes));
            $reference = collect($data['license_texts'])->firstWhere('id', $text['id']);
            $response = $this->get($reference['url'])->assertOk();
            $this->assertSame($bytes, File::get($response->baseResponse->getFile()->getPathname()));
            $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
            $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        }
        $entryIds = array_column($data['third_party'], 'id');
        $this->assertSame($entryIds, array_values(array_unique($entryIds)));
        foreach ($data['third_party'] as $entry) {
            $this->assertSame(
                [
                    'id',
                    'category',
                    'name',
                    'versions',
                    'origin',
                    'spdx',
                    'attribution',
                    'license_text_ids',
                    'status',
                    'notes',
                ],
                array_keys($entry),
            );
            $this->assertStringStartsWith('https://', $entry['origin']);
            $this->assertContains($entry['category'], ['libraries', 'fonts', 'icons_logo', 'geoip']);
            foreach ($entry['license_text_ids'] as $id) {
                $this->assertContains($id, $ids);
            }
        }
        foreach ($data['license_texts'] as $text) {
            $this->assertSame(['id', 'origin', 'url'], array_keys($text));
        }
        $json = json_encode($data);
        foreach ([
            base_path(),
            '/data/geoip',
            'composer_lock_sha256',
            'frontend_lock_sha256',
            'frontend_production_dependencies',
            'MAXMIND_LICENSE_KEY',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $json);
        }
    }

    public function test_text_routes_reject_unknown_ids_and_paths(): void
    {
        $this->getJson('/api/v1/license-texts/text-00000000000000000000.txt')->assertNotFound();
        $this->getJson('/api/v1/license-texts/catalog.txt')->assertNotFound();
        $this->getJson('/api/v1/license-texts/..%2Fcatalog.json.txt')->assertNotFound();
    }

    public function test_evidence_covers_shipped_fonts_icons_and_locked_production_packages(): void
    {
        $catalog = json_decode(File::get(resource_path('licenses/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        $evidence = json_decode(File::get(resource_path('licenses/evidence.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(hash_file('sha256', base_path('composer.lock')), $evidence['composer_lock_sha256']);
        $this->assertSame(2, $evidence['schema_version']);
        $this->assertSame(
            ['pnpm-lock.yaml', 'dashboard/pnpm-lock.yaml'],
            array_keys($evidence['frontend_production_dependencies']),
        );
        foreach (['pnpm-lock.yaml' => '', 'dashboard/pnpm-lock.yaml' => 'dashboard'] as $path => $directory) {
            $packages = PnpmProductionInventory::fromDirectory(base_path($directory));
            $reviewed = $evidence['frontend_production_dependencies'][$path];
            $this->assertSame($reviewed['packages'], $packages, 'Production license inventory changed: '.$path);
            $this->assertSame($reviewed['sha256'], PnpmProductionInventory::fingerprint($packages), $path);
            foreach ($packages as $package) {
                $entry = collect($catalog['third_party'])->firstWhere('id', $package['id']);
                $this->assertNotNull($entry, 'Missing license catalog entry: '.$package['id']);
                $this->assertSame($package['name'], $entry['name']);
                $this->assertSame([$package['version']], $entry['versions']);
            }
        }
        $covered = [];
        foreach ($evidence['entries'] as $entry) {
            foreach ($entry['files'] as $file) {
                // madlink's own brand files carry no fingerprint: no third-party license to keep in step.
                if (isset($file['sha256'])) {
                    $this->assertSame($file['sha256'], hash_file('sha256', base_path($file['path'])), $file['path']);
                }
                $this->assertFileExists(base_path($file['path']));
                $covered[] = $file['path'];
            }
        }
        foreach (File::allFiles(public_path('fonts')) as $file) {
            if ($file->getExtension() !== 'woff2') {
                continue;
            }

            $this->assertContains('public/fonts/'.$file->getRelativePathname(), $covered);
        }
        $this->assertContains('public/assets/verified_badge_primary.svg', $covered);
        $this->assertContains('public/assets/verified_badge_flower.svg', $covered);
        $this->assertContains('public/favicon.svg', $covered);
        $this->assertContains('dashboard/public/favicon.svg', $covered);
        $entries = collect($catalog['third_party']);
        foreach (json_decode(File::get(base_path('composer.lock')), true)['packages'] as $package) {
            $this->assertSame(
                [$package['version']],
                $entries->firstWhere('id', 'composer:'.$package['name'])['versions'],
            );
        }
        foreach (['', 'dashboard/'] as $prefix) {
            $package = json_decode(File::get(base_path($prefix.'package.json')), true);
            foreach (array_keys($package['dependencies']) as $name) {
                $this->assertNotEmpty($entries->where('name', $name));
            }
        }
        // The image compiles svg-hush at the version the Dockerfile pins.
        preg_match('/^ARG SVG_HUSH_VERSION=(\S+)$/m', File::get(base_path('docker/Dockerfile')), $pinned);
        $svgHush = $entries->firstWhere('id', 'cargo:svg-hush');
        $this->assertSame([$pinned[1]], $svgHush['versions']);
        $this->assertSame('Apache-2.0 OR MIT', $svgHush['spdx']);
        $this->assertNotEmpty($svgHush['license_text_ids']);
        $badge = $entries->firstWhere('id', 'verified-badge');
        $this->assertSame('author_confirmed', $badge['status']);
        $this->assertSame('AGPL-3.0-or-later', $badge['spdx']);
        $brand = $entries->firstWhere('id', 'madlink-brand');
        $this->assertSame('author_confirmed', $brand['status']);
        $this->assertSame('AGPL-3.0-or-later', $brand['spdx']);
        $this->assertStringContainsString('Quantico', $brand['notes']['de']);
        foreach ($entries->firstWhere('id', 'font:quantico')['license_text_ids'] as $textId) {
            $this->assertContains($textId, $brand['license_text_ids']);
        }
        $geoLite = $entries->firstWhere('id', 'maxmind-geolite2');
        $this->assertSame('CC-BY-SA-4.0', $geoLite['spdx']);
        $this->assertSame('conditional', $geoLite['status']);
        $this->assertNotEmpty($geoLite['license_text_ids']);
        $this->assertStringContainsString('EULA', $geoLite['notes']['de']);
        $this->assertStringContainsString('EULA', $geoLite['notes']['en']);
        foreach (['aura', 'aviditas', 'humilis'] as $theme) {
            $folder = base_path('tests/Fixtures/official-themes/'.$theme);
            $this->assertSame(
                'AGPL-3.0-or-later',
                TomlManifest::toArray(TomlManifest::decode(File::get($folder.'/theme.toml')))['license'],
            );
            $this->assertSame(File::get(base_path('LICENSE')), File::get($folder.'/LICENSE'));
        }
        $this->assertFileDoesNotExist(base_path('LICENSE.busl.alt.md'));
    }
}
