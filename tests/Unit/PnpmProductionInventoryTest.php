<?php

declare(strict_types=1);

namespace Tests\Unit;

use LogicException;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\PnpmProductionInventory;

final class PnpmProductionInventoryTest extends TestCase
{
    private function manifest(): array
    {
        return ['dependencies' => ['app' => '^1.0.0'], 'devDependencies' => ['linter' => '^1.0.0']];
    }

    private function lock(): array
    {
        return [
            'lockfileVersion' => '9.0',
            'importers' => [
                '.' => [
                    'dependencies' => ['app' => ['specifier' => '^1.0.0', 'version' => '1.0.0']],
                    'devDependencies' => ['linter' => ['specifier' => '^1.0.0', 'version' => '1.0.0']],
                ],
            ],
            'packages' => [
                'app@1.0.0' => ['resolution' => ['integrity' => 'sha512-app']],
                '@scope/shared@2.0.0' => ['resolution' => ['integrity' => 'sha512-shared']],
                'optional@3.0.0' => ['resolution' => ['integrity' => 'sha512-optional']],
                'linter@1.0.0' => ['resolution' => ['integrity' => 'sha512-linter']],
            ],
            'snapshots' => [
                'app@1.0.0' => [
                    'dependencies' => ['@scope/shared' => '2.0.0'],
                    'optionalDependencies' => ['optional' => '3.0.0'],
                ],
                '@scope/shared@2.0.0' => ['dependencies' => ['app' => '1.0.0']],
                'optional@3.0.0' => [],
                'linter@1.0.0' => [],
            ],
        ];
    }

    public function test_inventory_covers_scoped_transitive_optional_packages_and_cycles(): void
    {
        $packages = PnpmProductionInventory::packages($this->manifest(), $this->lock());
        $this->assertSame(
            ['npm:@scope/shared@2.0.0', 'npm:app@1.0.0', 'npm:optional@3.0.0'],
            array_column($packages, 'id'),
        );
    }

    public function test_development_changes_and_lockfile_order_do_not_change_fingerprint(): void
    {
        $manifest = $this->manifest();
        $lock = $this->lock();
        $before = PnpmProductionInventory::fingerprint(PnpmProductionInventory::packages($manifest, $lock));
        $manifest['devDependencies']['formatter'] = '^4.0.0';
        $lock['importers']['.']['devDependencies']['formatter'] = ['specifier' => '^4.0.0', 'version' => '4.0.0'];
        $lock['packages']['formatter@4.0.0'] = ['resolution' => ['integrity' => 'sha512-formatter']];
        $lock['snapshots']['formatter@4.0.0'] = [];
        $lock['packages'] = array_reverse($lock['packages'], true);
        $this->assertSame(
            $before,
            PnpmProductionInventory::fingerprint(PnpmProductionInventory::packages($manifest, $lock)),
        );
    }

    public function test_transitive_version_and_integrity_changes_change_fingerprint(): void
    {
        $lock = $this->lock();
        $before = PnpmProductionInventory::fingerprint(PnpmProductionInventory::packages($this->manifest(), $lock));
        $lock['packages']['@scope/shared@2.0.0']['resolution']['integrity'] = 'sha512-changed';
        $this->assertNotSame(
            $before,
            PnpmProductionInventory::fingerprint(PnpmProductionInventory::packages($this->manifest(), $lock)),
        );
        $lock = $this->lock();
        $lock['snapshots']['app@1.0.0']['dependencies']['@scope/shared'] = '2.1.0';
        $lock['packages']['@scope/shared@2.1.0'] = ['resolution' => ['integrity' => 'sha512-new-version']];
        $lock['snapshots']['@scope/shared@2.1.0'] = [];
        $this->assertNotSame(
            $before,
            PnpmProductionInventory::fingerprint(PnpmProductionInventory::packages($this->manifest(), $lock)),
        );
    }

    public function test_optional_peer_added_by_dev_tool_does_not_change_inventory_but_explicit_production_root_does(): void
    {
        $lock = $this->lock();
        $before = PnpmProductionInventory::packages($this->manifest(), $lock);
        $lock['packages']['app@1.0.0']['peerDependenciesMeta']['linter'] = ['optional' => true];
        $lock['snapshots']['app@1.0.0']['optionalDependencies']['linter'] = '1.0.0';
        $lock['importers']['.']['dependencies']['app']['version'] = '1.0.0(linter@1.0.0)';
        $lock['snapshots']['app@1.0.0(linter@1.0.0)'] = $lock['snapshots']['app@1.0.0'];
        unset($lock['snapshots']['app@1.0.0']);
        $lock['snapshots']['@scope/shared@2.0.0']['dependencies']['app'] = '1.0.0(linter@1.0.0)';
        $this->assertSame($before, PnpmProductionInventory::packages($this->manifest(), $lock));
        $manifest = $this->manifest();
        $manifest['dependencies']['linter'] = '^1.0.0';
        $lock['importers']['.']['dependencies']['linter'] = ['specifier' => '^1.0.0', 'version' => '1.0.0'];
        $this->assertContains('npm:linter@1.0.0', array_column(
            PnpmProductionInventory::packages($manifest, $lock),
            'id',
        ));
    }

    public function test_nonoptional_dependency_is_kept_even_when_also_marked_optional_peer(): void
    {
        $lock = $this->lock();
        $lock['packages']['app@1.0.0']['peerDependenciesMeta']['linter'] = ['optional' => true];
        $lock['snapshots']['app@1.0.0']['dependencies']['linter'] = '1.0.0';
        $this->assertContains('npm:linter@1.0.0', array_column(
            PnpmProductionInventory::packages($this->manifest(), $lock),
            'id',
        ));
    }

    public function test_required_peer_and_alias_are_included(): void
    {
        $lock = $this->lock();
        $lock['packages']['app@1.0.0']['peerDependencies']['linter'] = '*';
        $lock['snapshots']['app@1.0.0']['dependencies']['linter'] = '1.0.0';
        $lock['snapshots']['app@1.0.0']['dependencies']['alias'] = 'npm:@scope/shared@2.0.0';
        $this->assertContains('npm:linter@1.0.0', array_column(
            PnpmProductionInventory::packages($this->manifest(), $lock),
            'id',
        ));
    }

    public function test_missing_transitive_evidence_fails_closed(): void
    {
        $lock = $this->lock();
        unset($lock['snapshots']['optional@3.0.0']);
        $this->expectException(LogicException::class);
        PnpmProductionInventory::packages($this->manifest(), $lock);
    }

    public function test_manifest_drift_fails_closed(): void
    {
        $manifest = $this->manifest();
        $manifest['dependencies']['app'] = '^2.0.0';
        $this->expectException(LogicException::class);
        PnpmProductionInventory::packages($manifest, $this->lock());
    }
}
