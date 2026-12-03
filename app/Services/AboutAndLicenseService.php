<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;

final class AboutAndLicenseService
{
    /** @return array<string, mixed> */
    public function information(string $language = 'en'): array
    {
        $catalog = json_decode(File::get(resource_path('licenses/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        $texts = array_map(static fn (array $text): array => [
            'id' => $text['id'],
            'origin' => $text['origin'],
            'url' => route('api.license-text', ['id' => $text['id']], false),
        ], $catalog['license_texts']);
        $licenseText = collect($texts)->firstWhere('id', $catalog['application_license_text_id']);

        $information = [
            'application' => [
                'name' => config('madlink.name'),
                'version' => config('madlink.version'),
                'project_url' => 'https://madl.ink',
                'copyright' => 'Copyright (C) 2026 Linus Grolmes (https://madl.ink)',
            ],
            'license' => [
                'spdx' => 'AGPL-3.0-or-later',
                'license_text_id' => $licenseText['id'],
                'explanation' => [
                    'de' => 'madlink, die Built-in-Themes und daraus abgeleitete Theme-Vorlagen stehen unter der GNU Affero General Public License, Version 3 oder später. Fremde Komponenten behalten ihre eigenen Lizenzen. Maßgeblich ist der Original-Lizenztext.',
                    'en' => 'madlink, its built-in themes and derived theme templates are licensed under the GNU Affero General Public License, version 3 or later. Third-party components retain their own licenses. The original license text governs.',
                ],
            ],
            'source' => [
                'repository_url' => 'https://github.com/madLinux7/madlink',
                'notice' => [
                    'de' => 'Das Projekt-Repository enthält den madlink-Quellcode. Es ist kein Nachweis des exakten Quellcodes dieser Installation. Betreiber müssen bei Weitergabe und bei modifizierten Netzwerkversionen den entsprechenden Quellcode gemäß AGPL anbieten, einschließlich eigener Änderungen und erforderlicher Build-Dateien.',
                    'en' => 'The project repository contains madlink source code. It does not establish the exact source of this installation. Operators must provide Corresponding Source as required by the AGPL when distributing the software or running modified network versions, including their changes and required build files.',
                ],
            ],
            'notices' => [
                [
                    'id' => 'license-rights',
                    'text' => [
                        'de' => 'Die AGPL erlaubt Nutzung, Untersuchung, Änderung und Weitergabe unter ihren Bedingungen. Lizenz- und Urheberrechtshinweise sind zu erhalten; Weitergabepflichten und Abschnitt 13 für modifizierte Netzwerkversionen beachten.',
                        'en' => 'The AGPL permits use, study, modification and redistribution under its terms. Preserve license and copyright notices and comply with redistribution requirements and section 13 for modified network versions.',
                    ],
                ],
                [
                    'id' => 'warranty',
                    'text' => [
                        'de' => 'Die Software wird ohne Gewährleistung bereitgestellt, soweit gesetzlich zulässig. Es gelten insbesondere Abschnitte 15–17 der AGPL; zwingende gesetzliche Rechte bleiben unberührt.',
                        'en' => 'The software is provided without warranty to the extent permitted by law. See AGPL sections 15–17; mandatory statutory rights remain unaffected.',
                    ],
                ],
                [
                    'id' => 'responsibilities',
                    'text' => [
                        'de' => 'Betreiber verantworten ihre Inhalte, Datenschutzinformationen, eingesetzte Erweiterungen und die Einhaltung der jeweiligen Lizenzen. Themes sind Anwendungscode; eine Kennzeichnung ersetzt keine Rechteprüfung und garantiert keine Sicherheit.',
                        'en' => 'Operators are responsible for their content, privacy notices, extensions and compliance with applicable licenses. Themes are application code; a badge does not replace rights verification or guarantee security.',
                    ],
                ],
            ],
            'third_party' => $catalog['third_party'],
            'license_texts' => $texts,
        ];
        $information['license']['explanation'] = $information['license']['explanation'][$language];
        $information['source']['notice'] = $information['source']['notice'][$language];
        foreach ($information['notices'] as &$notice) {
            $notice['text'] = $notice['text'][$language];
        }
        unset($notice);
        foreach ($information['third_party'] as &$entry) {
            $entry['notes'] = $entry['notes'][$language];
        }
        unset($entry);

        return $information;
    }

    public function textPath(string $id): string
    {
        $catalog = json_decode(File::get(resource_path('licenses/catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        $text = collect($catalog['license_texts'])->firstWhere('id', $id);
        abort_if($text === null, 404);

        return resource_path('licenses/texts/'.$text['file']);
    }
}
