# Backlog: Efficiency

Deferred items from the security and privacy review of 2026-12-01 (step 20). The complete findings are in `docs/plans/archive/v0.1-release.md`, section "Schritt 20 — Befunde". Reviewed revision: `ba67975`, which predates the squashed history and exists only on the `forgejo` remote.

IDs such as S07 or L09 refer to `docs/plans/archive/CHECKLIST__BEFORE_RELEASE.md`. File and line references were last checked on 2026-12-08.

## B03 — Every public page view holds an instance-wide exclusive lock

**Severity:** medium (S07). **Status:** deferred on 2026-12-01.

**Facts**

- `PageViewController::show` (`app/Http/Controllers/PageViewController.php:31`) and `PageViewDataService` (`:47`) render inside `ThemeStorage::locked`.
- The lock is an `flock(LOCK_EX)` on a single file, with a 1 ms polling interval and a 120 s wait (`app/Theming/Distribution/ThemeStorage.php:47-84`). `LOCK_SH` does not occur in the code.
- Theme assets, preview and theme management take the same lock. The instance therefore renders only one public page at a time, whatever the number of workers.
- Inside the lock, the CSS of the page and of every link is parsed again on every request (`app/Services/PageViewDataService.php:171`, `app/Theming/Rendering/DisplayDataFactory.php:97`).
- Measured in the development container: 100 links with 9,990 characters of valid CSS each cost 1.88 s of parser time per request.

**Consequence**

An author prepares such a page; after that, one anonymous caller is enough. A few requests per second to this page make the public pages and previews of all accounts wait. Each waiting request occupies a worker and polls the lock a thousand times per second.

**Approach**

- Store the sanitized CSS on save instead of parsing it on every request.
- Use a shared lock (`LOCK_SH`) for readers; only theme installation, update and uninstallation lock exclusively.

**Open before implementation**

- Load measurement on the production image. KTD4 in the planning for step 17 (same file) requires a measurement of the wait times; no result is documented.
- The step 20 fixes changed `CssSanitizer` (B01). If sanitized CSS is later stored on save, the stored data must be sanitized again after every tightening of the sanitizer.
