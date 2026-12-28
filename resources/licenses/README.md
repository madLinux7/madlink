# madlink license evidence catalog

Dependency inventory and tracked asset fingerprints checked on 2026-10-28 for application version 0.1.0.

`catalog.json` contains public component notices and references to byte-preserved
original texts in `texts/`. The core AGPL text is the full official GNU text,
including the appendix missing from the previous root LICENSE. `evidence.json` contains repository-relative file
fingerprints, the Composer lockfile fingerprint and normalized pnpm production inventories
for review and drift detection. Evidence
paths and fingerprints are not returned by the public API. The overview only
returns text IDs, public origins and URLs. `?lang=de` or `?lang=en` selects
localized explanation, source notice, notices and component notes as strings;
omitting `lang` defaults to English, unsupported values return HTTP 422. Original bytes are retrieved separately
from `/api/v1/license-texts/{id}.txt` when a text accordion is opened; content IDs
are immutable and responses can be cached for one year. `.gitattributes`
preserves original license bytes, including upstream CRLF and trailing spaces. All files are copied
into the production image through the existing `COPY resources` stage.

The catalog covers Composer's locked production packages, and the recursive
production dependency declarations of the root and dashboard npm packages.
The pnpm inventory starts at production and optional dependencies declared in each
package.json, follows locked dependencies, optional dependencies and required peers,
and records package name, exact version and registry integrity. Optional peers are
excluded only from optional snapshot edges; nonoptional edges and independently
reachable production roots still include them. Installing
development tools must not add their optional peer bindings to the license inventory.
Peer context suffixes and lockfile formatting are normalized. Package specifiers must
match the lockfile. Missing snapshots, missing integrity or unsupported lockfile
versions fail the check. Each inventoried npm package must have an exact-version
entry in the public catalog. The PHPUnit helper is `Tests\Concerns\PnpmProductionInventory`;
`evidence.json` schema 2 stores the sorted package lists and their SHA-256 hashes.

This is a conservative inventory: compiler, development helpers, Node-only code
and type declarations reachable through these declarations may be removed from
the browser bundle. It is not a claim that every listed package runs in the
browser. npm entry identities include the version to distinguish multiple
versions of the same dependency; asset identities remain stable across reviews.

Published package license files are copied from the installed locked packages.
Missing package texts are explicitly unresolved or supplied as upstream evidence
with the exact association still pending. Font texts are copied from official
upstream repositories (Google Fonts, Vercel, rsms, Microsoft and JetBrains), or
the existing Abel and Quantico notices. SHA-256 records preserve the reviewed
snapshot even where an upstream URL points to a moving branch. Font versions
are OpenType `fontRevision`, read with Fontconfig; they are not upstream release
tags. Exact binary provenance and possible subsetting/modifications remain open.
`SariaVF.woff2` identifies itself as Saira; the discrepancy is recorded rather
than silently changing the selectable font catalog.

The Verified badge was created by Linus Grolmes (GitHub/madLinux7), confirmed
by the author on 2026-10-03. It is included under the confirmed project license,
AGPL-3.0-or-later. Logo/favicons were also confirmed as his own artwork using the Quantico m glyph.
OFL FAQ 1.1/1.1.1 permits artwork from font outlines without imposing OFL on
the artwork (https://openfontlicense.org/ofl-faq/). The catalog retains both the
AGPL artwork license and the Quantico font notice.

DB-IP Lite and GeoLite2 are alternative, operator-dependent data sources. This
catalog does not inspect a deployment's data provider or assert an installed
database version. DB-IP's official license is CC-BY-4.0, with attribution; MaxMind
uses CC-BY-SA-4.0 for copyrightable GeoLite data, subject to its additional
GeoLite EULA (reviewed February 12, 2026 version) and redistribution conditions. See the official URLs
in the catalog. Visible attribution and version-exact Corresponding Source for
public network users remain release acceptance work in G01/G02.

Remaining review includes exact package associations for existing upstream notices, precise font binary
provenance, runtime/base-image components (FrankenPHP/Caddy/PHP, Alpine packages,
optional Chromium and its fonts, present only in images built with
`FEATURE_SCRAPER=true`, such as the published `-scraper` image, and in the theme checker image), and operator-supplied data/media or externally copied
templates. No repository-shipped photo/demo-media files were found under public,
dashboard/public or resources during this review. This does not audit private
uploads, external theme installations, or remote media.

When changing shipped packages/assets, review official upstream notices, retain
original bytes, update the relevant catalog records and evidence fingerprints,
and run `./dex php artisan test --compact tests/Feature/AboutAndLicenseTest.php`.
madlink's own brand files (`madlink-brand`) are listed without a fingerprint, so a logo change needs no evidence update.
Never resolve a pending entry merely from its filename or an assumed license.

On 2026-10-05, normalized inventories were compared with the original reviewed
2026-10-03 commit: all 3 root and 156 dashboard production package records were
unchanged. Prettier/ESLint changed only development tooling and optional peer
bindings outside this inventory. DashboardBrand.vue was reformatted without changing
its SVG geometry or attributes; its byte fingerprint was renewed after inspection.

On 2026-10-28, the license checks confirmed that the catalog matches the locked
production dependencies and tracked asset fingerprints, including Phosphor Icons
2.2.1 and both Verified badge SVGs. Phosphor retains its original MIT package
license. The published `@vue/devtools-api` 6.6.4 package omits its license file;
its MIT text was copied byte-for-byte from the v6.6.4 source tag, commit
`dd2ab5d4275187cbd81952a2a3d53c335643c1f4`, whose `packages/api/package.json`
identifies version 6.6.4. The catalog records the immutable source URL and hash.
This check does not close the remaining font, runtime, or operator-asset reviews.

On 2026-12-06, the Composer inventory was regenerated for the lock refresh of the
PHP 8.6 upgrade: 95 production packages changed version; `paragonie/random_compat`,
`php-ds/php-ds`, `symfony/polyfill-uuid` and `thecodingmachine/safe` left the lock;
`spomky-labs/aes-key-wrap`, `symfony/polyfill-deepclone`, `symfony/polyfill-php81`,
`symfony/polyfill-php82` and `symfony/polyfill-time` (all MIT per their lock entry)
entered it. License texts were copied byte-for-byte from the installed packages.
Three upstream texts changed only in their copyright line
(`graham-campbell/result-type`, `phpseclib/phpseclib`, `ramsey/uuid`). The npm
inventories and asset fingerprints were not touched.

On 2026-12-15, `svg-hush` 0.9.7 entered the container image as a program compiled in
a build stage of `docker/Dockerfile`. The catalog lists it and the 27 crates linked
into it under `cargo:` identities, taken from `cargo tree --edges normal` on the
crate's own lock file for the amd64 and arm64 musl targets (the same list for both).
Procedural-macro crates and their dependencies run only at build time and are not
listed. License texts were copied byte-for-byte from the crates.io packages. The
published `svg-hush` crate declares `Apache-2.0 OR MIT` and contains the MIT text
only. The Rust standard library and musl, which the linker also puts into the
binary, belong to the open review of runtime and base-image components above.

On 2026-12-28, `laravel/mcp` v1.3.0 and `symfony/yaml` v8.2.0 (both MIT per their
lock entry) moved from the development to the production packages of `composer.lock`,
because madLink now serves an MCP endpoint. Their license texts are byte-for-byte
the installed files. No other package changed.
