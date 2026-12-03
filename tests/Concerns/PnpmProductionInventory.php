<?php

declare(strict_types=1);

namespace Tests\Concerns;

use LogicException;
use Symfony\Component\Yaml\Yaml;

final class PnpmProductionInventory
{
    /** @return list<array{id: string, name: string, version: string, integrity: string}> */
    public static function fromDirectory(string $directory): array
    {
        $manifest = json_decode(file_get_contents($directory.'/package.json'), true, 512, JSON_THROW_ON_ERROR);

        return self::packages($manifest, Yaml::parseFile($directory.'/pnpm-lock.yaml'));
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, mixed>  $lock
     * @return list<array{id: string, name: string, version: string, integrity: string}>
     */
    public static function packages(array $manifest, array $lock): array
    {
        if ((string) ($lock['lockfileVersion'] ?? '') !== '9.0') {
            throw new LogicException('License inventory requires pnpm lockfile version 9.0.');
        }

        $roots = [];
        foreach (['dependencies', 'optionalDependencies'] as $section) {
            $declared = $manifest[$section] ?? [];
            $locked = $lock['importers']['.'][$section] ?? [];
            $declaredNames = array_keys($declared);
            $lockedNames = array_keys($locked);
            sort($declaredNames);
            sort($lockedNames);
            if ($declaredNames !== $lockedNames) {
                throw new LogicException('Production manifest and lockfile dependency names differ.');
            }
            foreach ($declared as $name => $specifier) {
                if ($locked[$name]['specifier'] !== $specifier) {
                    throw new LogicException('Production manifest and lockfile specifiers differ: '.$name);
                }
                $roots[] = self::snapshotKey($name, $locked[$name]['version']);
            }
        }

        $visited = [];
        $packages = [];
        while ($roots !== []) {
            $snapshotKey = array_pop($roots);
            if (isset($visited[$snapshotKey])) {
                continue;
            }
            $visited[$snapshotKey] = true;
            $identity = explode('(', $snapshotKey, 2)[0];
            $metadata = $lock['packages'][$identity] ?? null;
            $snapshot = $lock['snapshots'][$snapshotKey] ?? null;
            if ($metadata === null || $snapshot === null || ! isset($metadata['resolution']['integrity'])) {
                throw new LogicException('Missing registry package evidence: '.$snapshotKey);
            }
            $separator = strrpos($identity, '@');
            if ($separator === false || $separator === 0) {
                throw new LogicException('Invalid registry package identity: '.$identity);
            }
            $packages[$identity] = [
                'id' => 'npm:'.$identity,
                'name' => substr($identity, 0, $separator),
                'version' => substr($identity, $separator + 1),
                'integrity' => $metadata['resolution']['integrity'],
            ];
            foreach (['dependencies', 'optionalDependencies'] as $section) {
                foreach ($snapshot[$section] ?? [] as $name => $version) {
                    if (
                        $section === 'optionalDependencies'
                        && ($metadata['peerDependenciesMeta'][$name]['optional'] ?? false)
                    ) {
                        continue;
                    }
                    $roots[] = self::snapshotKey($name, $version);
                }
            }
        }
        ksort($packages, SORT_STRING);

        return array_values($packages);
    }

    /** @param list<array{id: string, name: string, version: string, integrity: string}> $packages */
    public static function fingerprint(array $packages): string
    {
        return hash('sha256', json_encode($packages, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function snapshotKey(string $name, string $version): string
    {
        return str_starts_with($version, 'npm:') ? substr($version, 4) : $name.'@'.$version;
    }
}
