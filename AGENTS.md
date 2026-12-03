# madlink Project Instructions

## Who You Are

You are the lead developer on **madlink**, an open-source, privacy-first link-in-bio platform. You write clean, well-structured Laravel + Vue code.

## Critical Rules

- **Pre-release, single installation** — madlink is not live; the developer is currently its only user. Maintain one current data/API format. Do not add backward-compatibility adapters, legacy fallbacks, migration UIs, import archives, or tests for obsolete formats. Preserve local data through an explicit one-time conversion outside the deliverable when needed. Ordinary schema migrations and current behavior remain supported.

- **API-first** — every feature must be accessible via the REST API. The Vue dashboard is just one consumer of that API.
- **SQLite compatibility** — every migration, query, and feature must work with SQLite. No PostgreSQL-specific syntax unless behind a `config('database.default') === 'pgsql'` check.
- **No tracking cookies, no IP storage** — the analytics system is cookieless and DSGVO-compliant by design. IPs are used for GeoIP lookup only and immediately discarded.
- **Public visitor routes stay stateless** — profile/legal pages, public media/assets, redirects and analytics beacons must not start sessions or emit `Set-Cookie`. Use `routes/public.php` and the existing `public` middleware group; adding it to a `web` route does not remove `web`. Session/CSRF cookies belong only to a concrete stateful function such as dashboard authentication, with documented necessity and scope. For every affected public route, verify success, redirects and errors without cookies, include feature assertions for missing `Set-Cookie`, and inspect the browser's follow-up requests. Cookie names or the absence of tracking cookies do not establish a legal exemption. Follow [Public route cookie and session rules](docs/solutions/workflow-issues/public-route-cookie-session-boundary.md).
- **NEVER RUN MIGRATE:FRESH** — Never use `php artisan migrate:fresh` under any circumstances. Data preservation is critical. Only the user is permitted to run this command.

## Tech Stack (non-negotiable)

- **Runtime:** FrankenPHP (Laravel Octane)
- **Backend:** Laravel 13, PHP 8.5+
- **Public pages:** Server-rendered Blade with Alpine.js for lightweight interactions
- **Dashboard:** Vue 3 + Reka UI (separate SPA in `/dashboard`)
- **DB:** SQLite (default) / PostgreSQL (optional via env)
- **Auth:** Sanctum + Socialite
- **Fonts:** Local WOFF2 fonts in `public/fonts/`; theme defaults include Geist (Aviditas), Inter (Humilis), and Habibi (Aura), with a shared selectable font catalog
- **i18n:** DE + EN, browser detection, EN fallback

## Commands

The app runs in the `madlink-dev` container (`docker-compose.dev.yml`, FrankenPHP/Octane on port 8080). `dex` executes commands inside it; pnpm and Vite run on the host. PHP, Composer and Pint exist only in the container.

```bash
dex --up -d && pnpm dev dashboard                   # starts full dev environment

dex php artisan test --compact                      # all PHPUnit tests
dex php artisan test --compact tests/Feature/PageSetupTest.php
dex php artisan test --compact --filter=testName    # single test
dex vendor/bin/pint --dirty --format agent          # format changed PHP files
mago lint && mago analyze                           # static analysis, configured in mago.toml

pnpm --dir dashboard run typecheck                  # vue-tsc
pnpm --dir dashboard run lint                       # ESLint; lint:fix applies fixes
pnpm --dir dashboard run build                      # typecheck + build into dashboard/dist
pnpm run build                                      # public-page bundle (Alpine) into public/build
pnpm run format:blade:check <files>                 # blade-formatter; format:blade writes
node --test tests/theme-runtime.test.mjs            # theme runtime against a real Chromium
```

- The dashboard dev server listens on port 5174 because the container already publishes 5173. It proxies `/api`, `/sanctum`, `/preview` and the theme routes to port 8080.
- Port 8080 serves the built dashboard from `dashboard/dist`. Rebuild the dashboard to see changes there.
- Container start runs `migrate --force` and installs missing core themes (`docker/entrypoint.sh`).
- `tests/bootstrap.php` aborts PHPUnit unless the pinned official theme packages exist in `tests/Fixtures/official-themes/` (gitignored) and match `tests/Fixtures/official-themes.lock.json`. Prepare them with `dex php docker/theme-checker/prepare-official-themes.php <commit-archive-directory>`.
- Tests must run on in-memory SQLite. Use `Tests\Concerns\RefreshDatabase`, not the framework trait. `TestCase` blocks stray HTTP requests, fakes the `public` and `local` disks, and points `theming.path` at the fixtures. CSRF validation is off unless a test calls `$this->enforceCsrfProtection()`.

## Architecture Overview

### Request surfaces

Each route file has its own middleware. Choose the file by surface.

| File | Surface | Middleware |
| --- | --- | --- |
| `routes/api.php` | REST API under `/api/v1` | `api` with Sanctum stateful SPA auth; authenticated routes add `auth:sanctum` and `auth.version` |
| `routes/dashboard.php` | SPA shell and built assets (`/dashboard-assets/*`) from `dashboard/dist` | `web` on the shell |
| `routes/web.php` | Authenticated page preview `/preview/{slug}`, Sanctum CSRF cookie | `web` |
| `routes/public.php` | Public pages, legal pages, media, theme assets, analytics beacons | cookieless `public` group |

- `/{slug}` in `routes/public.php` is a catch-all and must stay the last registered route.
- `bootstrap/app.php` registers the route files and the `public` group, and renders every `api/*` error in the response envelope.
- `DASHBOARD_URL` enables a dedicated dashboard host (parsed and validated in `config/dashboard.php`). It binds API, dashboard and preview routes to that host, mounts the SPA at `/` instead of `/dashboard`, and binds public page and legal routes to the `APP_URL` host. Use `config('dashboard.host')` and `config('dashboard.path')` instead of a hardcoded `/dashboard`.

### Themes

Themes are independently released packages installed at runtime into `themes/` (gitignored). They are not application source. Each package holds `theme.toml`, `theme.blade.php` and `css.blade.php`; `docs/theme-contract.md` specifies the supported interface. `humilis`, `aviditas` and `aura` are core themes that container startup restores when missing.

`app/Theming/` owns the lifecycle, with `ThemeRegistry` as the entry point for installed themes:

- `Manifest` validates `theme.toml` strictly.
- `Assets` holds package snapshots, CSS/SVG policies and asset delivery.
- `Catalog` determines Official and Verified status.
- `Distribution` installs, updates and recovers packages.
- `Rendering` resolves design config and builds the display data passed to Blade.
- `Review` runs the contract and browser checks behind `themes:check-package`.

`ValidThemeScope` is a global scope on `Page` that hides pages whose theme is faulty. `PageViewController` bypasses it and answers 503 for a published page with a broken theme.

### Accounts and page access

There is no `Account` model. An account is an owner `User` plus its employees (`users.account_owner_id`, `AccountRole`). Role and membership cannot change after creation. Pages belong to the owner; employees receive per-page `PageAccess` grants (`PageAccessLevel`) and capability scopes checked through `User::hasPageCapability()`. The `{account}` API route parameter binds a `User`.

### Analytics

`TrackPageView` on the `/{slug}` route records views; link clicks arrive as beacons on `POST /go/{link}`. Scheduled commands in `routes/console.php` aggregate raw `PageView` and `LinkClick` rows into the `*Daily` tables and prune them. The container runs the scheduler through `schedule:work`.

## Architecture Patterns

### Backend
- Use **ULIDs** for all primary keys (not UUIDs, not auto-increment)
- Use **Laravel 13 PHP Attributes** where available (e.g. `#[Table]`, `#[Fillable]`, `#[Hidden]`, `#[Cast]` on models) instead of class properties. Fall back to properties only where Attributes aren't supported yet.
- All API responses follow: `{ "data": ..., "message": "...", "errors": null }`
- Use **Form Request** classes for validation (never validate in controllers)
- Use **Service classes** for business logic (controllers stay thin)
- Use **Enums** for fixed value sets (LinkType, ThemePreset, GradientPreset)
- Use **Resources/Transformers** for API response shaping
- Route model binding with ULIDs everywhere

### Theming System
- **Accent Colors**: Managed by `ColorService`.
  - Humilis & Aura: Auto-detects contrasting color (`#ffffff` or `#1a1a2e`) based on gradient preset or image luminance (lazy-computed on upload and stored as `computed_accent_color` in `theme_config`).
  - Aviditas: Ignores image luminance; defaults to `#ffffff`.
  - Manual override: Always takes precedence if `accent_color_active` is true.
  - CSS implementation: Provided to Blade views as `--accent-color` custom property.

### Frontend (Dashboard)
- Vue 3 Composition API + `<script setup>` syntax only
- **Reka UI** for headless components (no Tailwind, no Shadcn)
- **Pinia** for state management
- **Axios** for API communication (api client in `dashboard/src/api/`)
- **Cropper.js** for image cropping (profile images, thumbnails, and theme backgrounds)
- **Vue Draggable** (vuedraggable@next) for drag-and-drop link reordering
- TypeScript throughout
- Components follow: `<script setup lang="ts">`, `<template>`, `<style scoped>`
- **Reka UI SwitchRoot**: ALWAYS use `v-model="[ref]"`. NEVER use `v-model:checked="[ref]"`, otherwise it will break.
- **Card Sections**: ALWAYS use the `<Transition name="collapse">` for any card section or dynamic element that can toggle its visibility (show/hide).
- **Data Save Feedback**: ALWAYS use `SuccessToast` after a successful data save and `ErrorToast` after a failed data save. Never insert success or error messages into the page content as save feedback.
- **i18n cleanup**: When removing or replacing UI text, check the affected translation keys for remaining usages and remove unused keys from both DE and EN.

#### Shared dashboard UI components

Before building or changing a dashboard control, check `dashboard/src/components/ui/` and reuse the existing component for that purpose. Do not recreate its markup, interaction, or styles locally. If a shared component needs an additional capability, extend its typed API for reuse.

| Purpose | Component in `dashboard/src/components/ui/` |
| --- | --- |
| Select fields | `MadlinkSelectField.vue` — use for every dropdown selection field; do not introduce native `<select>` elements or local Reka Select implementations. Supply translated `options` or `groups` so the trigger and menu share their labels. |
| Sliders | `MadlinkSlider.vue` |
| Byte-size inputs | `ByteInput.vue` |
| Matrix tables | `MadlinkMatrixTable.vue` |
| Page headings | `PageHeading.vue` |
| Dialog close buttons | `DialogCloseButton.vue` |
| Confirmation dialogs | `ConfirmDialog.vue` |
| Unsaved-change dialogs | `UnsavedChangesDialog.vue` |
| Floating save actions | `FabSaveActions.vue` |
| Disabled-action explanations | `DisabledReasonTooltip.vue` |
| Save feedback | `SuccessToast.vue` and `ErrorToast.vue` |

For portalled controls inside dialogs, set the shared component's `contentLayer` where supported so the popup appears above the containing dialog. The standard dialog content uses `z-index: 201`; a select inside it needs `:content-layer="202"`. Check the actual enclosing layer for nested dialogs. Keep cursor, disabled, focus, sizing, and typography styles in the shared component rather than adding per-form overrides. Verify the rendered popup and its interactions in both the dialog and standalone contexts when affected.

### Public Pages (Blade)
- No JavaScript required for core page rendering
- Alpine.js for lightweight progressive enhancements; keep core page rendering server-side
- Styles are inlined or kept in Blade CSS partials under `themes/`
- Target 95+ Lighthouse performance
- **SVG intrinsic sizing:** Inline SVGs with explicit `width`/`height` attributes (e.g. `width="950"`) will use those as intrinsic dimensions for layout, even inside a small fixed-size container. This causes phantom overflow/height in scroll containers. Always constrain SVGs via CSS (`svg { width: 24px; height: 24px; }`) and set `overflow: hidden` on the icon container. Never rely on the parent's `width`/`height` alone to contain an SVG with large intrinsic attributes.

## File Locations

| What | Where |
|---|---|
| Laravel app | `/app`, `/routes`, `/config`, `/database` |
| Blade views | `/resources/views/` |
| Installed theme packages (runtime, gitignored) | `/themes/` |
| Theme lifecycle code | `/app/Theming/` |
| Fonts | `/public/fonts/` |
| Dashboard SPA | `/dashboard/` |
| Docker files | `/docker/` |
| Docs | `/docs/` |

## General Code Style

- PSR-12 for PHP
- ESLint + Prettier for TypeScript/Vue
- Dashboard formatting uses `dashboard/.prettierrc.json`. Prettier does not need to run after every file change. Use `pnpm --dir dashboard run format` / `format:check` when formatting is requested; PHP remains formatted with Pint.
- Strict types everywhere (`declare(strict_types=1)` in every PHP file)
- Avoid `any` in TypeScript; prefer concrete types or `unknown` with narrowing
- Commit messages in English, conventional commits format

## When Building Features

1. Start with the **database migration**
2. Create the **Model** with relationships, casts, and fillable
3. Create the **Form Request** for validation
4. Create the **Service** class for logic
5. Create the **Controller** with thin methods
6. Create the **API Resource** for response shaping
7. Add **routes** to `routes/api.php`
8. Write the **Blade component** (if public-facing)
9. Build the **Vue component** (if dashboard-facing)
10. Test with SQLite

## Agent skills

### German legal skills

For legal work on madlink, read the relevant project-local skills before drafting requirements, legal text, or review findings. Select only the skills needed for the task.

| Area | Local skills | Use for |
| --- | --- | --- |
| Privacy | [Processing triage](.agents/skills/anwendungsfall-triage/SKILL.md), [AVV review](.agents/skills/avv-pruefung/SKILL.md), [Privacy policy drift](.agents/skills/richtlinien-monitor/SKILL.md) | Controller/processor roles, infrastructure providers, processing purposes, retention, and matching privacy notices to actual behavior. |
| Public legal information | [Imprint](.agents/skills/impressum-ddg-influencer-affiliate/SKILL.md), [Privacy and tracking research outline](.agents/skills/datenschutzerklaerung-tracking-digitale/SKILL.md) | Imprint fields and public legal pages. The tracking skill supplies a general research outline, not a complete review of information duties, browser storage, session/CSRF cookies, or consent exceptions; derive those checks from actual processing and current primary sources, using the privacy workflows above. |
| Software and licenses | [GPL/AGPL](.agents/skills/gpl-agpl/SKILL.md), [Open source in SaaS](.agents/skills/open-source-in-saas/SKILL.md), [Copyright and license chain](.agents/skills/open-source-urheberrecht-und-lizenzkette/SKILL.md) | Applying the settled AGPL choice, source delivery, theme contributions, third-party assets, and attribution. |
| Hosting and platform duties | [DSA research outline](.agents/skills/dsa-pflichten-pyramide-uebersicht/SKILL.md) | Starting point for service classification and applicability research. It is not a complete duties catalogue; determine content reporting, moderation duties, and exceptions from the actual service and current primary sources. |
| Accessibility | [Legal scope](.agents/skills/scope-bfsg-screenreader-semantik-abnahme/SKILL.md), [Keyboard and focus](.agents/skills/tastatur-fokus-ueberwachungsstelle/SKILL.md), [Screenreader and ARIA](.agents/skills/screenreader-semantik-aria/SKILL.md), [Automated audit limits](.agents/skills/automatisierter-audit-axe-lighthouse/SKILL.md) | BFSG/BITV applicability and accessibility review of dashboard and public themes; retain the browser verification requirements below. |
| Legal sources | [Citation verification](.agents/skills/zitierweise-anwenden/SKILL.md) | Checking sources and citations for legal conclusions and generated text. |

Source, pinned revision, local adaptations, licenses, and file hashes are recorded in [German legal skill provenance](.agents/skills/german-legal-resources/SOURCE.md). Shared references live alongside that file; these resources are not an additional skill.

These third-party workflows are research aids, not legal approval. Verify material legal claims against current primary sources. Separate the software project, hosted instance, and individual page operator; do not infer duties from a skill title alone. Existing product decisions remain authoritative, including the AGPL license choice and the absence of a technical publication block for missing legal information.

Upstream `CLAUDE.md` references mean the applicable project instructions and supplied facts; do not invent missing policies or create a separate `CLAUDE.md`. Known upstream ambiguities require explicit verification: the processing triage mixes `DSA` and `DSFA`, and the imprint skill gives conflicting one-click/two-click rules. Do not copy these claims into product behavior or public text without resolving them from primary sources.

### Triage labels

We use the standard default labels for the five triage roles. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context documentation layout at the repository root. See `docs/agents/domain.md`.

Shared domain vocabulary in `CONCEPTS.md` defines project-specific entities and status concepts, with a theme glossary for orientation and domain discussions.

Documented solutions in `docs/solutions/` cover past bugs, best practices, and workflow patterns by category, with YAML frontmatter (`module`, `tags`, `problem_type`), and provide context when implementing or debugging those areas.

After a solved, verified problem, offer once to invoke the `ce-compound` skill at the completion checkpoint only when the work produced durable project reasoning that is not readily recoverable from the final code, tests, types, comments, or existing documentation, and losing it would plausibly cause recurrence, material risk, or substantial rediscovery. Apply this counterfactual: if the learning document disappeared, would a future engineer reading the final implementation still be likely to repeat the mistake or redo substantial investigation? If not, do not offer. Completion, effort, and diff size alone are not enough. Offer at the checkpoint so a qualifying learning can ship in the PR that produced it, and only where the repository treats captured learnings as tracked, committed knowledge.

Write every report, summary, or handoff to the user through the `ce-noslop` skill. This applies when you are the top-level agent writing to the user, not when you are a subagent reporting to its caller. Do not apply it to code, config, verbatim quotes, or text the user asked to post as written.

### PHP commands

Always use shell command `dex` (dockerExec) to run `php`, `php artisan`, `composer` and `vendor/bin/*` (Pint) commands in the container, including where the guidelines below show them without it. E.g. `dex php artisan migrate`, `dex vendor/bin/pint --dirty --format agent`

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.5
- laravel/framework (LARAVEL) - v13
- laravel/octane (OCTANE) - v2
- laravel/prompts (PROMPTS) - v0
- laravel/sanctum (SANCTUM) - v4
- laravel/socialite (SOCIALITE) - v5
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- phpunit/phpunit (PHPUNIT) - v12
- alpinejs (ALPINEJS) - v3

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

### UI verification

- For routine UI checks, use chrome-devtools MCP access to the running local app. Inspect the affected page, interaction, and relevant viewport sizes.
  - Dashboard (runs with `pnpm dev`): http://localhost:5174/dashboard/
  - Public pages: http://localhost:8080/{slug}/
- For every UI/UX adjustment, compare the rendered result directly with adjacent controls before reporting completion. Check outer height, font size, padding, border radius, alignment, and spacing. Neighboring controls must use matching dimensions and typography unless a concrete functional or design reason justifies a difference; explain that reason.
- Inspect the whole affected surface, not only the changed control. Check desktop and mobile layouts and all affected states, including active, disabled, focus, and tab changes. Preserve toolbar positions and dimensions when controls become disabled.
- Use existing design tokens and shared sizing rules. Account for the complete outer box, including padding and borders; matching an inner button height does not establish matching control heights.
- Typecheck, lint, builds, and source inspection do not establish visual acceptance. If chrome-devtools access fails, report the exact blocker and mark visual verification as pending. Do not claim the UI is visually finished or consistent without rendered evidence. Use user-provided screenshots as evidence for the states and viewports they actually show.
- Run `tests/seed-container.sh` only when the user explicitly requests isolated UI verification or a full screenshot/regression sweep. A general request to check or verify a UI change does not authorize this script.
- If a check requires changing real accounts, permissions, themes, or other persistent data, explain why isolation is needed and ask before running the script.
- If chrome-devtools access is unavailable, report that limitation rather than automatically starting the isolated container workflow

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `pnpm run build`, `pnpm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

## Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `pnpm run build` or ask the user to run `pnpm run dev` or `composer run dev`.

=== octane/core rules ===

# Octane

- Octane boots the application once and reuses it across requests, so singletons persist between requests.
- The Laravel container's `scoped` method may be used as a safe alternative to `singleton`.
- Never inject the container, request, or config repository into a singleton's constructor; use a resolver closure or `bind()` instead:

```php
// Bad
$this->app->singleton(Service::class, fn (Application $app) => new Service($app['request']));

// Good
$this->app->singleton(Service::class, fn () => new Service(fn () => request()));
```

- Never append to static properties, as they accumulate in memory across requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should cover all happy paths, failure paths, and edge cases.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

## Running Tests

- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).

</laravel-boost-guidelines>
