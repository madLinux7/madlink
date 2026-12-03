---
title: Optional Scraper Feature - Plan
type: feat
date: 2026-12-03
artifact_contract: ce-unified-plan/v1
product_contract_source: ce-plan-bootstrap
execution: code
---

# Optional Scraper Feature - Plan

## Goal Capsule

- **Objective:** An operator who does not use link import runs madlink without a browser in the image, and the dashboard offers link import only on instances where it can work.
- **Means:** One `.env` switch, `FEATURE_SCRAPER`, decides at build time whether Chromium is installed and at runtime whether link import is offered (KTD1, KTD2).
- **Authority:** Product Contract, then Planning Contract, then unit text. The project rules in `CLAUDE.md` apply throughout.
- **Execution profile:** Standard depth, one pull request, four units.
- **Stop conditions:** Stop and ask when the theme checker image cannot run its browser checks with Chromium installed in its own stage, or when a change seems to require deleting an existing test.
- **Who finishes:** The implementer lands and verifies the change locally. The user rebuilds and deploys instances.

---

## Product Contract

### Summary

Link import from Linktree and Beacons becomes an opt-in feature. `FEATURE_SCRAPER=true` builds Chromium into the image and enables the import. Without it the image has no browser, the dashboard hides the import entry points, and the scrape endpoint refuses.

### Problem Frame

The production image always installs Chromium with `nss`, `freetype`, `harfbuzz` and `ttf-freefont`. At runtime only the link import uses the browser, through `app/Services/Scraper/HeadlessFetcher.php`. Every instance pays the image size and carries a browser that runs without a sandbox (backlog B20), including instances that never import a profile.

The browser has a second consumer outside the running app: the theme checker image, which is built from the same Dockerfile and renders theme packages for `themes:check-package`.

### Key Decisions

- **Without the scraper the dashboard hides link import.** (session-settled: user-directed — chosen over leaving the import dialog visible: on a server the import fails without a browser, so a visible dialog would fail almost every time.) Governs R4, R8.
- **`FEATURE_SCRAPER` under `# Extra Features` is the operator-facing switch.** The request names the variable and its section. No existing feature-switch naming in the env templates conflicts with it. Governs R1.

### Requirements

**Operator switch**

- R1. `.env` carries `FEATURE_SCRAPER` in a section `# Extra Features`. The value is `false` in the production template and counts as `false` when the variable is unset.
- R2. A production image built with `FEATURE_SCRAPER` unset or `false` contains neither Chromium nor the packages installed only for it.
- R3. An instance built and run with `FEATURE_SCRAPER=true` scrapes Linktree and Beacons profiles as it does today.

**Availability**

- R4. Link import is available only when the switch is on at runtime and the browser binary exists in the running container.
- R5. An authenticated API client can read whether link import is available. An anonymous client cannot.
- R6. `POST /api/v1/pages/{page}/links/scrape` refuses with the standard error envelope when link import is unavailable, before it sends any outbound request.
- R7. `POST /api/v1/pages/{page}/links/import` and `POST /api/v1/pages/{page}/setup-import` keep working without the scraper.

**Dashboard**

- R8. The dashboard shows the import entry on the Links page and the setup-assistant entries on the Profile page only when link import is available.

**Tooling that needs a browser**

- R9. The theme checker image always contains Chromium, whatever the switch says.
- R10. The development container and the seeded screenshot container keep link import enabled.

**Operator documentation**

- R11. The deployment docs explain the switch, state that changing it needs a rebuild, and say what to check when import stays hidden.

### Scope Boundaries

- A separate browser container is out of scope (see KTD1).
- The Chromium sandbox question in backlog B20 stays open. This plan only reduces where the browser exists.
- `SCRAPER_CHROMIUM_PATH` keeps its current behavior. The theme checker reads the same config value.
- Considered and not built: a startup warning when the switch is on but the binary is missing. The operator sees the import missing and the troubleshooting entry from R11 names the cause. Reports of operators getting stuck there would change this call.
- Considered and not built: accepting spellings such as `1` or `yes` at build time. A mismatch leaves the import hidden, which is the safe result, and R11 documents the exact value.

#### Deferred to Follow-Up Work

- Audit the env keys the app reads that no template documents. Project-specific ones today: `SCRAPER_CHROMIUM_PATH`, `THEME_PRESENTATION_MEDIA_MAX_BYTES`, `MAIL_RUNTIME_STATUS_PATH`. Nineteen further keys appear only in `.env.dev.example`, among them `AUDIT_RETENTION_DAYS`, the `MADLINK_DEFAULT_*` quotas and the `THEME_UPDATE_*` settings.

---

## Planning Contract

### Key Technical Decisions

- KTD1. **Build argument instead of a Compose profile.** (session-settled: user-directed — chosen over a separate Chromium container behind a Compose profile: a profile switches services, not image contents, and the separate container would need `HeadlessFetcher` rewritten for a remote browser.) Implements R2, R3.
- KTD2. **One variable for build and runtime.** Compose reads `FEATURE_SCRAPER` from the project `.env` and passes it as a build argument. The same file reaches the container as environment, where `config/scraper.php` exposes it as `scraper.enabled`. This key replaces `scraper.headless_fallback` and `SCRAPER_HEADLESS_FALLBACK`, following the project's pre-release rule of one current format.
- KTD3. **`HeadlessFetcher::isAvailable()` is the single availability source.** It returns true only when `scraper.enabled` is true and the configured binary is found. The user resource, the scrape controller and the scraper fallback all ask this method (R4).
- KTD4. **Availability is exposed on `GET /api/v1/me` as `link_import_available`.** The public `GET /api/v1/auth/features` stays unchanged, so an anonymous visitor cannot learn whether the instance runs a browser (R5). `tests/Feature/GlobalSettingsTest.php` already pins that payload as minimal.
- KTD5. **The scrape refusal is HTTP 404 with a message that names the cause.** A 5xx status would make monitoring flag a deliberate configuration (R6).
- KTD6. **The `theme-checker` stage installs Chromium itself.** It extends `runtime`, which no longer has the browser by default. `docker/theme-checker/build.sh` stays unchanged (R9).
- KTD7. **The development image is always built with Chromium; the local `.env` controls the runtime switch.** A developer sees both dashboard states by flipping `.env` and reloading Octane, with no rebuild (R10).
- KTD8. **The dashboard uses a plain `v-if`.** The project's collapse-transition rule covers elements that toggle while the page is open. This value is fixed for the session.
- KTD9. **Tests depend on neither an installed browser nor the developer's `.env`.** `phpunit.xml` forces `FEATURE_SCRAPER=false`. A test that needs the feature enables it through config and mocks `isAvailable()`.
- KTD10. **`ENV CHROME_PATH` is removed from the Dockerfile.** Nothing reads it; the code always passes `config('scraper.chromium_path')`.

### High-Level Technical Design

The build argument and the runtime variable come from the same file but are read at different times, so four states exist. R4 owns the rule; the table shows its outcomes.

| Image built with | Runtime `FEATURE_SCRAPER` | Chromium in image | `link_import_available` | Dashboard import | Scrape endpoint |
| --- | --- | --- | --- | --- | --- |
| `true` | `true` | yes | `true` | shown | scrapes |
| `true` | `false` or unset | yes | `false` | hidden | 404 |
| `false` or unset | `true` | no | `false` | hidden | 404 |
| `false` or unset | `false` or unset | no | `false` | hidden | 404 |

The third row occurs when an operator sets the variable and recreates the container without `--build`.

### Risks and Dependencies

- **Existing instances lose link import on their next rebuild** unless their `.env` sets `FEATURE_SCRAPER=true`. This includes the user's live instance. U4 states it in the upgrade docs.
- **Recreating without a rebuild** produces the third table row. The import stays hidden, nothing fails, and U4 adds a troubleshooting entry.
- **Compose reads the build argument only from the `.env` next to `docker-compose.yml` or from the shell environment.** An instance that points `MADLINK_ENV_FILE` at another file passes the runtime value but not the build value. The result is again the third row.
- **A local `.env` created before this change lacks the key**, so link import disappears in development until the line is added. U4 covers it.
- **The theme checker image changes its layers.** The checker is built per core revision from a git archive, so the first checker build after this change must confirm that its browser checks still pass.

### Sources and Research

- `docker/Dockerfile`: stage `runtime` installs the browser packages; stage `theme-checker` extends `runtime`; stage `production` is the Compose default.
- `docker-compose.yml`: `env_file` uses `${MADLINK_ENV_FILE:-.env}`; `PORTS` is already interpolated from the project `.env`, the same mechanism the build argument uses.
- `app/Services/Scraper/AbstractScraper.php`: `fetchWithHeadless()` already checks `scraper.headless_fallback` and `isAvailable()` and throws when either fails.
- `app/Theming/Review/IsolatedBrowserReview.php`: reads `config('scraper.chromium_path')` directly and does not call `isAvailable()`, so `scraper.enabled` does not affect the theme checker.
- `tests/seed-container.sh`: builds `--target runtime` and writes its own container env file. `tests/seed-container-screenshots.mjs` clicks `.setup-section button` and `.import-section button`.
- `dashboard/`: there is no component test runner; `package.json` only defines `test:config`.
- `docs/solutions/` holds no learning on Docker build arguments, feature switches or the scraper.

---

## Implementation Units

### U1. Build switch for Chromium

- **Goal:** Chromium enters the app image only when the build asks for it, and every tool that needs a browser still gets one.
- **Requirements:** R2, R3, R9, R10; KTD1, KTD2, KTD6, KTD7, KTD10.
- **Dependencies:** none.
- **Files:**
  - `docker/Dockerfile`
  - `docker-compose.yml`
  - `docker-compose.dev.yml`
  - `tests/seed-container.sh`
- **Approach:**
  1. In stage `runtime`, declare the build argument `FEATURE_SCRAPER` with default `false`. Keep `sqlite` and `su-exec` unconditional and install the five browser packages only when the argument is `true`.
  2. Remove `ENV CHROME_PATH`.
  3. In stage `theme-checker`, add the five browser packages to the existing package install.
  4. In `docker-compose.yml`, pass `FEATURE_SCRAPER` from the project `.env` as a build argument of service `app`, defaulting to `false`.
  5. In `docker-compose.dev.yml`, set the build argument to `true`.
  6. In `tests/seed-container.sh`, pass the build argument as `true` and add `FEATURE_SCRAPER=true` to the container env file the script writes.
- **Execution note:** This is packaging. Prove it with image builds and a look inside each image, not with unit tests.
- **Patterns to follow:** the existing `ARG` handling for `MAXMIND_LICENSE_KEY` and `CORE_COMMIT` in `docker/Dockerfile`; the `${PORTS:-8081}` interpolation in `docker-compose.yml`.
- **Test scenarios:** Test expectation: none -- build configuration without application logic.
- **Verification:**
  - A `production` image built without the argument has no `chromium-browser` on its path.
  - A `production` image built with `FEATURE_SCRAPER=true` has it.
  - A `theme-checker` image built without the argument has it.
  - `docker compose config` shows the build argument following the value in `.env`.

### U2. Runtime availability and API

- **Goal:** The backend knows whether link import can work, reports it to signed-in clients, and refuses to scrape when it cannot.
- **Requirements:** R1, R3, R4, R5, R6, R7; KTD2, KTD3, KTD4, KTD5, KTD9.
- **Dependencies:** none. The binary check works with or without U1.
- **Files:**
  - `config/scraper.php`
  - `app/Services/Scraper/HeadlessFetcher.php`
  - `app/Services/Scraper/AbstractScraper.php`
  - `app/Http/Resources/UserResource.php`
  - `app/Http/Controllers/Api/V1/LinkImportController.php`
  - `phpunit.xml`
  - `tests/Unit/Services/Scraper/HeadlessFetcherTest.php`
  - `tests/Unit/Services/Scraper/LinktreeScraperTest.php`
  - `tests/Unit/Services/Scraper/BeaconsScraperTest.php`
  - `tests/Feature/LinkImportTest.php`
  - `tests/Feature/Auth/AuthControllerTest.php`
- **Approach:**
  1. Replace the `headless_fallback` key in `config/scraper.php` with `enabled`, read from `FEATURE_SCRAPER` with default `false`, and rewrite the file's comments for the new meaning.
  2. Make `isAvailable()` require `scraper.enabled` in addition to the binary (KTD3).
  3. Point the existing guard in `AbstractScraper::fetchWithHeadless()` at the new key. It stays as the scraper's own protection when called outside the controller.
  4. Add `link_import_available` to `UserResource` (KTD4).
  5. Return the refusal from `LinkImportController::scrape` before resolving a scraper (KTD5). Form request authorization still runs first.
  6. Force `FEATURE_SCRAPER=false` in `phpunit.xml` (KTD9).
- **Patterns to follow:** `ApiResponse::error()` for the envelope; the capability fields already on `UserResource`; `'checker' => env('MADLINK_THEME_CHECKER', false)` in `config/theming.php` for the boolean config read.
- **Test scenarios:**
  - `isAvailable()` returns false when `scraper.enabled` is false and `scraper.chromium_path` names an executable that exists, such as `sh`.
  - `isAvailable()` returns false when `scraper.enabled` is true and the path is `/not/a/browser`.
  - `isAvailable()` returns true when `scraper.enabled` is true and the path names an existing executable.
  - `GET /api/v1/me` as a signed-in user returns `data.link_import_available` true when `isAvailable()` is mocked true, and false when it is mocked false.
  - `GET /api/v1/auth/features` still returns exactly the four existing flags.
  - Scrape with availability mocked true and the profile HTTP response faked returns the scraped data, as the existing success test expects.
  - Scrape with link import unavailable returns 404 with the error envelope, and no HTTP request was sent.
  - Scrape by a user without links write permission returns 403 whether or not link import is available.
  - The existing `/links/import` tests pass under the forced-off baseline, which proves R7 for that endpoint.
  - The existing `/setup-import` tests pass under the forced-off baseline.
  - The scraper unit tests that expect a headless fallback enable `scraper.enabled` first. The three tests that expect a refusal when the fallback is disabled use the new key.
  - The real-browser regression in `HeadlessFetcherTest` enables `scraper.enabled` before its availability check, so it is skipped only when the binary is missing.
- **Verification:** The scraper unit tests, `LinkImportTest`, `AuthControllerTest` and `GlobalSettingsTest` pass in the dev container. No test file was deleted.

### U3. Dashboard gating

- **Goal:** The dashboard offers link import and the setup assistant only when the API reports link import as available.
- **Requirements:** R8; KTD4, KTD8.
- **Dependencies:** U2.
- **Files:**
  - `dashboard/src/types/index.ts`
  - `dashboard/src/components/links/LinkList.vue`
  - `dashboard/src/components/profile/ProfileEditor.vue`
- **Approach:**
  1. Add `link_import_available` to the user type.
  2. In `LinkList.vue`, render `.import-section` and `ImportDialog` only when the signed-in user from `dashboard/src/stores/auth.ts` reports availability.
  3. In `ProfileEditor.vue`, apply the same condition to both `.setup-section` blocks and to `SetupDialog`.
  4. Remove no translation keys. Every import text stays in use when the feature is on.
- **Patterns to follow:** components that already read the signed-in user's capability fields from the auth store.
- **Test scenarios:** The dashboard has no component test runner. A rendered check in the browser is the proof for this unit; the API tests in U2 cover the flag itself.
  - Available: the Links page shows the import section, and its button opens the import dialog.
  - Available: the Profile page shows the setup-assistant entry, and its button opens the setup dialog.
  - Unavailable: the Links page has no import section, and the spacing below the link list matches the neighboring cards at desktop width and at 390 px.
  - Unavailable: the Profile page has neither setup entry, in the empty-profile state and in the filled state, at both widths.
- **Verification:** Typecheck and lint pass. Both states were inspected in the running dashboard through chrome-devtools. The unavailable state is reached by setting `FEATURE_SCRAPER=false` in the local `.env` and reloading Octane, then restored.

### U4. Env templates and operator docs

- **Goal:** An operator finds the switch, knows it needs a rebuild, and can diagnose a hidden import.
- **Requirements:** R1, R10, R11.
- **Dependencies:** U1, U2.
- **Files:**
  - `.env.production.example`
  - `.env.dev.example`
  - `docs/deployment/README.md`
  - `docs/deployment/operations.md`
  - `docs/backlog/security.md`
  - `resources/licenses/README.md`
- **Approach:**
  1. `.env.production.example` already carries `# Extra Features` and `FEATURE_SCRAPER=false` as an uncommitted edit by the user. Keep both lines and add one comment line that names the feature and the rebuild.
  2. Add the same section to `.env.dev.example` with `FEATURE_SCRAPER=true`.
  3. Add an entry under "Optional values" in `docs/deployment/README.md`: what the switch enables, that the image then contains Chromium, the exact value `true`, and that the `.env` must sit next to `docker-compose.yml` for the build to read it.
  4. In `docs/deployment/operations.md`, add a troubleshooting row for an import that stays hidden after the switch was set, pointing to `docker compose up -d --build`. Add a sentence to "Upgrade" that existing instances must set the switch to keep link import.
  5. In `docs/backlog/security.md` entry B20, note in German, the language of that file, that Chromium is only present when the switch is on.
  6. In `resources/licenses/README.md`, mark Chromium and its fonts as optional image components.
  7. Add `FEATURE_SCRAPER=true` to the developer's untracked local `.env` when the key is missing, and say so in the completion report.
- **Test scenarios:** Test expectation: none -- templates and documentation.
- **Verification:** A reader of `docs/deployment/README.md` and `docs/deployment/operations.md` can enable the feature and resolve the third row of the state table without reading code.

---

## Verification Contract

| Gate | Command | Applies to |
| --- | --- | --- |
| Backend tests | `dex php artisan test --compact tests/Unit/Services/Scraper tests/Feature/LinkImportTest.php tests/Feature/Auth/AuthControllerTest.php tests/Feature/GlobalSettingsTest.php` | U2 |
| PHP formatting | `vendor/bin/pint --dirty --format agent` | U2 |
| Static analysis | `mago lint && mago analyze` | U2 |
| Dashboard types | `pnpm --dir dashboard run typecheck` | U3 |
| Dashboard lint | `pnpm --dir dashboard run lint` | U3 |
| Image contents | Three builds of `docker/Dockerfile` under throwaway tags: `production` without the argument, `production` with `FEATURE_SCRAPER=true`, `theme-checker` | U1 |
| Rendered dashboard | chrome-devtools on `http://localhost:5174/dashboard/`, Links and Profile pages, desktop and 390 px, both availability states | U3 |

The full suite (`dex php artisan test --compact`) runs once at the end, after the user agrees to it, as the project rules require.

---

## Definition of Done

- R1 through R11 hold, and each state in the High-Level Technical Design table behaves as listed.
- Every gate in the Verification Contract passed, or its blocker is reported with the exact reason.
- No existing test was deleted. Tests that changed still assert the behavior they asserted before, under the new config key.
- `scraper.headless_fallback`, `SCRAPER_HEADLESS_FALLBACK` and `CHROME_PATH` no longer appear in the repository outside this plan.
- The throwaway image tags from the build checks are removed.
- The local `.env` carries `FEATURE_SCRAPER=true` again after the dashboard check.
- No code from an abandoned approach remains in the diff.
