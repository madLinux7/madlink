# Backlog: Security

Deferred items from the security and privacy review of 2026-12-01 (step 20). The complete findings are in `docs/plans/archive/v0.1-release.md`, section "Schritt 20 — Befunde". Reviewed revision: `ba67975`, which predates the squashed history and exists only on the `forgejo` remote.

IDs such as S07 or L09 refer to `docs/plans/archive/CHECKLIST__BEFORE_RELEASE.md`. File and line references were last checked on 2026-12-08.

Severity ratings apply only to confirmed findings. "Validation pending" means: the source code proves the path, but a decisive fact lies outside the repository.

## B10 — A deactivated owner does not lock out their employees; owners lift locks set by the superadmin

**Severity:** low (S01, S02). **Status:** deferred on 2026-12-01. The behavior is acceptable for now; the feature may become relevant later.

- `EnsureAuthenticationVersion` checks only the caller's `is_active` (`app/Http/Middleware/EnsureAuthenticationVersion.php:23`, `:41`). After `PUT /accounts/{owner} {is_active:false}` that owner's employees keep working.
- `PUT /employees/{employee}` accepts `is_active:true` from the owner (`app/Http/Requests/EmployeeUpdateRequest.php:25`), even when the superadmin has locked the employee.
- Approach: also check the owner's status in `EnsureAuthenticationVersion`; for the second half, a separate state "locked by the superadmin".

## B15 — Invitations reveal across accounts whether an address is taken

**Severity:** low (S01). **Status:** deferred on 2026-12-01; currently not critical.

- `InvitationService::assertAddressAvailable` answers distinguishably with "already registered" and "already has a pending invitation" (`app/Services/InvitationService.php:249-262`).
- Consequence: An owner learns whether an address is registered or invited anywhere on the instance. Their pending invitation blocks the address for seven days for all other accounts and can be extended by sending it again; the superadmin can revoke it.
- Related: The step 20 fixes closed the same disclosure at login (B11). The invitation remains the only way to check an address; it requires an owner account.

## B18 — Dashboard cookies and dashboard browser storage are not described anywhere

**Severity:** open product decision (L09). **Status:** deferred on 2026-12-01; not relevant at first for self-hosted operation.

- The generated privacy policy explicitly applies only to the public page.
- The dashboard sets the cookies `madlink-session` and `XSRF-TOKEN` when `/dashboard/login` is opened, and stores preview mode, preview device and appearance in localStorage (`dashboard/src/components/layout/GlobalLayout.vue:53-112`, `dashboard/src/composables/useAppearance.ts:25-70`).
- L09 requires a correct description of the dashboard session and CSRF. Where this description should live is open (related: L01, L10, step 22).
- Becomes relevant as soon as an instance offers accounts to third parties.

## B19 — Login limits do not count atomically on the file cache

**Severity:** validation pending (S02). **Status:** deferred on 2026-12-01.

- `.env.production.example` sets `CACHE_STORE=file`. `FileStore::increment` reads and writes without a lock (`vendor/laravel/framework/src/Illuminate/Cache/FileStore.php:187-194`).
- Concurrent requests can therefore get more TOTP or password attempts per minute through than configured.
- Open: measurement on the production image. How many attempts get through depends on the number of workers.
- Approach: use a cache store with an atomic counter for the limits (for example `database`).

## B20 — Headless Chromium runs without a sandbox in the application container

**Severity:** validation pending (S03). **Status:** deferred on 2026-12-01.

- `'noSandbox' => true` (`app/Services/Scraper/HeadlessFetcher.php:51`). The browser runs as the application user and, given a renderer vulnerability, would have the same access to the database, `APP_KEY` and storage as PHP.
- Reachable through `POST /links/scrape` with write permission for links, for `linktr.ee` and `beacons.ai` addresses.
- Open: whether the container permits the Chromium sandbox.
- Chromium is in the image only when it was built with `FEATURE_SCRAPER=true`. Without the switch the browser is missing and `POST /links/scrape` answers with 404.
- In addition, `LinkImportController::scrape` returns the raw exception message to the client (`app/Http/Controllers/Api/V1/LinkImportController.php:45`).

## B21 — Uploads have no upper limit for image dimensions

**Severity:** validation pending (S03, S07). **Status:** deferred on 2026-12-01.

- `MediaValidationService` only checks that width and height are at least 1 (`app/Services/MediaValidationService.php:31-39`).
- A heavily compressed PNG with extreme dimensions keeps image processing busy until the timeout of 60 s per request; the direct upload routes have no rate limit (`routes/api.php:160`, `:169`, `:171`, `:188`); only the favicon and remote-import routes are throttled.
- Open: measurement of the actual memory and time required.
- Approach: upper limit for width, height and pixel count before decoding.
