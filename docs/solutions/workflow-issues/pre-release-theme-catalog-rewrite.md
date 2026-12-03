---
title: Coordinate history, cached catalog, and installed themes during a pre-release reset
date: 2026-10-31
last_updated: 2026-11-02
category: workflow-issues
module: Theme distribution
problem_type: workflow_issue
component: development_workflow
severity: high
applies_when:
  - An explicitly authorized pre-release reset replaces theme commits while retaining their integer versions
  - A manifest format change makes existing core theme packages invalid
tags: [themes, toml, catalog, immutable-versions, git-history, bootstrap, artifact-provenance, data-preservation]
---

# Coordinate history, cached catalog, and installed themes during a pre-release reset

## Context

The TOML manifest cutover retained version 1 for Aviditas, Humilis, and Aura by explicit owner decision: the platform was unpublished and the affected installations were controlled. Replacing their commits also changed their file inventories. Updating the catalog tip alone would leave conflicting version assignments in Git history and in the instance's cached catalog; existing JSON packages would still remain on disk.

The earlier investigation considered incrementing the version because history rejected reassignment. The owner instead authorized the exceptional same-version rewrite and fresh installation of the replacement packages (session history). The later contract reset exposed two further dependencies: normal startup runs theme bootstrap before the application server, and candidate approval is tied to exact package and checker inputs. A later package edit requires renewed evidence even when rendering looks unchanged.

This was an exceptional reset. Normal published updates require a new integer version and preserve earlier assignments. This record does not authorize another history rewrite or local package replacement.

## Guidance

Treat the cutover as a coordinated change across four independent states:

| State | Guard that survives a change elsewhere |
| --- | --- |
| Catalog Git history | The checker compares each candidate slug/version against every TOML catalog state on the trusted base's first-parent history. Changing only the tip leaves earlier assignments in force. See [catalog.py](../../../docker/theme-checker/catalog.py#L59). |
| Instance catalog cache | Refresh compares incoming entries with the last successful local catalog. Reassigning a still-listed version throws `Published catalog version is immutable.` That validation failure leaves the old catalog intact. See [CatalogSchema](../../../app/Theming/Catalog/CatalogSchema.php#L116) and [ThemeCatalog](../../../app/Theming/Catalog/ThemeCatalog.php#L75). |
| Installed package files | Bootstrap validates existing core themes and preserves them. It installs only missing themes; an invalid existing package aborts instead of being replaced. See [CoreThemeBootstrap](../../../app/Theming/Distribution/CoreThemeBootstrap.php#L21). |
| Checker provenance | [build.sh](../../../docker/theme-checker/build.sh#L4) builds from `git archive` of the supplied Core commit. A working-tree fix cannot enter that image. Its published digest and tested package inventories must belong to the same approved candidate. |

For an owner-authorized reset confined to controlled, unpublished installations:

1. Record the authorized repositories, remote refs, local replacement targets, and backup decision. Inspect worktrees, tags, branch protection, registry permissions, and expected remote heads before publication. A reset authorization does not implicitly authorize other Git operations, database rebuilding, or additional cleanup.
2. Finalize theme commits and exact-archive fixtures. Validate and commit the required Core changes, then build and test that committed checker against those exact archives, including the package security checks. Record full file inventories and hashes, rather than relying on screenshots or a manifest-only diff.
3. Publish the checker and verify its actual digest through an independent pull. Publish the approved theme refs with explicit leases against the inspected remote heads. Download the published exact-commit archives again and compare their complete inventories with the candidates; run rendering and package checks against the pinned checker. Only then publish and read back the validated catalog that binds those commits and that digest. Rewrite every conflicting assignment in the catalog's retained first-parent history. If a lease fails or publication partly succeeds, inspect remote truth before resuming; never weaken the lease or blindly repeat the whole sequence.
4. Stop local writers, including scheduler and Octane, before replacing local state. Capture an immutable comparison baseline of database schema and table contents, identities, access rights, page design values, media references and bytes, filesystem ownership/modes, unrelated theme state, and existing lock identities. Store hashes/counts without exporting content or credentials. Follow the explicit backup decision: if backups were authorized, retain them through acceptance; if they were expressly excluded, do not create them. A comparison receipt proves preservation but cannot restore lost data.
5. Use a separate command container with the normal entrypoint overridden and the same application configuration, data volumes, and runtime identity. [The entrypoint](../../../docker/entrypoint.sh#L49) runs catalog refresh and core bootstrap before migrations and Octane; starting it with invalid old packages can fail before repair commands are available. Point the existing `dex` mechanism at the command container. Remove or move only the approved package directories, their matching installation records, and obsolete `catalog.json` / `catalog-attempt.json`. Preserve the enclosing `.madlink` directory, locks, generation marker, permissions, and unrelated records. [ThemeStorage](../../../app/Theming/Distribution/ThemeStorage.php#L24) uses that directory for more than catalog metadata.
6. Refresh the catalog, reinstall missing core themes through bootstrap, and scan strictly in that command container:

   ```bash
   dex php artisan themes:refresh-catalog --no-interaction
   dex php artisan themes:ensure-core --no-interaction
   dex php artisan themes:scan --strict --no-interaction
   ```

7. Before normal startup, compare installed files with the final commit inventories and compare protected state against the original baseline. Check API verification: an Official origin label alone does not prove integrity; [ThemeVerification](../../../app/Theming/Catalog/ThemeVerification.php#L40) calculates Verified from the catalog match and full file inventory. Start normal workers only after these checks pass, then inspect existing public pages, authenticated preview, and the affected dashboard flow. Browser visits can change operational analytics; distinguish those expected writes from protected user, page, access, design, and media data.
8. If registry cleanup was authorized, perform it after online and local acceptance. Enumerate obsolete version IDs explicitly, protect the final digest and any associated OCI manifests and attestations, and avoid blanket deletion of untagged versions. Repeat the independent pull and published catalog readback afterward.

## Why This Matters

A successful remote rewrite cannot clear an instance's old catalog comparison. A successful refresh cannot replace an existing invalid package. A passing local test cannot put uncommitted code into a checker built from a commit. Each requires its own evidence before the cutover is complete.

The evidence forms a dependency chain: approved package commits and inventories, committed checker inputs, published image digest, downloaded public archives, catalog pins, and installed inventories. If an approved package changes, preserve the unexpected working-tree edits, obtain a decision on their inclusion, then regenerate the affected fixtures and downstream checks before republishing. Keep the original pre-reset data baseline across any repetition; taking a new baseline after the first reset could hide a loss introduced there.

A later Core commit does not by itself invalidate a checker built from an earlier commit. Determine whether the changed files enter the checker build or execution path. When they do, rebuild and repeat dependent checks. When they do not, retain the checker's truthful source revision and evidence; never relabel an existing image as a newer commit.

## When to Apply

Use this sequence only for an explicitly approved pre-release reset where every affected installation can be coordinated. For distributed releases, retain immutable version assignments and deliver changed packages under new versions. Never clear caches merely to defeat an ordinary immutability failure.

## Examples

During the 2026-10-31 cutover, both existing catalog mainline commits received the new version-1 pins. The controlled local instance retained backups, refreshed its catalog, and downloaded all three core themes afresh. Exact inventories, strict validation, Verified status, public rendering, and dashboard preview passed; the SQLite file hash was unchanged. These checks established the local cutover outcome, not a general upgrade path for other installations.

The 2026-11-02 contract reset explicitly excluded backups. Before normal startup, schema/table hashes, media bytes, unrelated theme state, lock identities, and permissions matched the original baseline. The preserved data included four users, eight pages, 57 links, and 22 media records. All three reinstalled version-1 packages matched the final published inventories and reported Official and Verified. A subsequently approved summary/tag revision repeated the dependent package/publication checks and local replacement against that same original baseline. This establishes the controlled local reset outcome; it does not establish a distributed upgrade path or a Core release.

## Related

- [Theme distribution and verification contract](../../theme-contract.md#distribution-and-verification-step-15)
- [Release sequencing and acceptance constraints](../../../PLANS/v0.1-release.md)
- [Shared theme vocabulary](../../../CONCEPTS.md#themes)
