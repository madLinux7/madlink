---
title: Give the PHP tests the dev container's themes and APP_URL when they run anywhere else
date: "2026-12-22"
category: workflow-issues
module: PHPUnit suite environment
problem_type: workflow_issue
component: development_workflow
severity: medium
applies_when:
  - "Running PHPUnit in a one-off container, in CI or in a fresh clone instead of the running dev container"
  - "Tests fail with `View [aviditas.theme] not found` or `Cannot create theme storage directory`"
  - "Tests in DashboardHostingTest fail in the full suite and pass when the file runs alone"
  - "Writing a test that overrides an environment variable through $_SERVER, or that starts a child PHP process"
symptoms:
  - "InvalidArgumentException, View [aviditas.theme] not found, in ThemeContractComponentsTest"
  - "RuntimeException, Cannot create theme storage directory, in the worker of a concurrency test"
  - "DashboardHostingTest gets the APP_URL from .env instead of the one it sets"
root_cause: test_isolation
tags: [phpunit, test-environment, docker-volume, themes, app-url, phpdotenv, ci]
---

# Give the PHP tests the dev container's themes and APP_URL when they run anywhere else

## Context

The PHPUnit suite passes in the running dev container and fails in other containers built from the same image, with errors that point at themes or hosting instead of the environment. Two setups showed it while the pull request workflow was being written:

- A one-off container (`docker compose -f docker-compose.dev.yml run --rm --no-deps --user "$(id -u):$(id -g)" --entrypoint php app artisan test`) failed 4 tests: two in `ThemeContractComponentsTest`, one each in `AccountQuotaConcurrencyTest` and `OwnershipTransferConcurrencyTest`.
- A plain `docker run` of the dev image on a fresh clone, with themes, `.env` and both frontend builds in place, failed 8 of the 10 tests in `DashboardHostingTest`.

`tests/TestCase.php` points `theming.path` at the pinned packages in `tests/Fixtures/official-themes`, which suggests that the tests do not use the installed themes. Two kinds of test still do, and a third depends on how the container was started:

| Tests | What they take from the environment | Why the test setup does not cover it |
| --- | --- | --- |
| Tests that render a `themes::…` view before anything resolves the theme registry (`ThemeContractComponentsTest`) | The packages in `/app/themes` | `ThemeServiceProvider::boot()` registers the view namespace while the application boots, and `TestCase::createApplication()` changes `theming.path` after that. The namespace points at the fixtures only once the registry is resolved, because its scan replaces it (`ThemeRegistry::scanPackages()`). |
| `AccountQuotaConcurrencyTest` and `OwnershipTransferConcurrencyTest` | A writable `/app/themes`; the quota test also needs the packages in it | They start PHP child processes that boot the application without `TestCase`, and the requests in them resolve the registry. |
| `DashboardHostingTest` | `APP_URL` as a real environment variable | See below. |

The image declares `/app/themes` as a volume (`VOLUME` in `docker/Dockerfile`). Bind-mounting the checkout to `/app` does not reach into that volume, so a container without its own mount there sees a directory without theme packages, owned by `www-data`, that the host user cannot write to. In the dev container, `docker/entrypoint.sh` changes the owner and installs the core themes at start. A container started with another entrypoint skips both.

`DashboardHostingTest` writes its own `APP_URL` into `$_SERVER` before it boots the application. phpdotenv leaves a variable alone when it was defined outside `.env`, but it remembers the names it loaded itself (`$loaded` in `ImmutableWriter`), and Laravel keeps one such repository for the whole process (`Env::getRepository()`). After any earlier test has loaded `APP_URL` from `.env`, the next boot treats the test's value as phpdotenv's own and overwrites it. `docker-compose.dev.yml` sets `APP_URL` on the container, so there it never counts as loaded from `.env`.

## Guidance

1. Run the tests with `exec` in the running dev container (`dex`, or the `docker compose … exec` command in `CONTRIBUTING.md`).

2. Anywhere else, supply what that container supplies: a mount over `/app/themes` that holds the theme packages and is writable for the test user, and `APP_URL` as a container variable. `.github/workflows/checks.yml` does this and copies the pinned packages into `themes/`:

   ```bash
   docker run --detach --name app --user "$(id -u):$(id -g)" \
     --volume "$PWD:/app" --volume "$PWD/themes:/app/themes" \
     --env APP_URL=http://localhost:8080 \
     --entrypoint sleep madlink-dev infinity
   ```

3. Do not take a passing single file as proof for an environment variable. `DashboardHostingTest` passes alone without `APP_URL` and fails once another test has booted the application before it. Run it after another file: `php artisan test --compact tests/Feature/RoutingTest.php tests/Feature/DashboardHostingTest.php`.

The suite can also be made independent of its container, which would retire steps 1 and 2. This was tried on copies of the files and not applied. With these three changes, the four affected test files passed in a container with only the image's own themes volume and no `APP_URL`:

- `TestCase::createApplication()` also calls `$app->make('view')->replaceNamespace('themes', …)` with the fixture path.
- The worker scripts in the two concurrency tests set `theming.path` to the fixtures in their `config([...])` call.
- `phpunit.xml` defines `APP_URL`, so phpdotenv never loads it from `.env`.

## Why This Matters

The failures look like defects in theme rendering, locking or the dashboard host, and they appear in tests that the change under test never touched. The reverse case is quieter: in the dev container, `ThemeContractComponentsTest` checks whatever version is installed in `/app/themes`, not the pinned one, so an updated or edited local theme can change their result.

## When to Apply

- A test run outside the dev container fails in one of the four test files named above.
- The workflow, the Dockerfile's volumes or the container entrypoint changes.
- A new test renders a `themes::…` view without resolving the theme registry first, starts a child process, or overrides an environment variable before boot.

## Examples

The same tests in containers that differ only in what they were given:

| `/app/themes` | `APP_URL` on the container | Result |
| --- | --- | --- |
| The image's own volume, no packages | set | `ThemeContractComponentsTest` and both concurrency tests fail |
| Empty, writable mount | set | `ThemeContractComponentsTest` and `AccountQuotaConcurrencyTest` fail |
| Mount with the pinned packages | set | All pass |
| Mount with the pinned packages | not set | `DashboardHostingTest` passes alone and fails after another test file |

## Related

- [Run the theme runtime tests after changing a public runtime module](theme-runtime-tests-run-only-by-hand.md): another suite that failed for a reason outside the change under test.
