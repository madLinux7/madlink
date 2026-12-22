---
title: Run the theme runtime tests after changing a public runtime module
date: "2026-12-16"
category: workflow-issues
module: Public page runtime tests
problem_type: workflow_issue
component: development_workflow
severity: medium
applies_when:
  - "Adding, renaming or removing an import in a module under resources/js/"
  - "Changing the theme runtime, the core components or the preview bridge"
  - "Every test in tests/theme-runtime.test.mjs times out before its first assertion"
tags: [theme-runtime, preview-bridge, chromium, test-fixture, verification]
---

# Run the theme runtime tests after changing a public runtime module

## Context

`tests/theme-runtime.test.mjs` drives the public page runtime in a real Chromium. During the drag-and-drop work on the branch `feat/v0-2-roadmap-items` the whole file turned out to be failing before any change of that work: every test timed out while the page was starting.

The cause was a list in the test file. Its `before()` hook starts a small HTTP server that serves the runtime modules from `resources/js/`, and it serves only the paths named in a hand-written list. `resources/js/core-components.js` imports `./marketing-preferences.js`, and that path was missing from the list. The browser got a 404 for the import, so the module graph of `/theme-runtime.js` did not load, the fixture page never set `window.ready`, and the `page()` helper, which waits for that flag, ran into its timeout in every test.

Nobody had noticed, because nothing ran this file automatically at the time. The only GitHub workflow, `.github/workflows/image.yml`, built and published the image; `.github/workflows/checks.yml` now runs the file on every pull request. The project instructions list `node --test tests/theme-runtime.test.mjs` among the commands and name no occasion for it, unlike the dashboard checks, which they tie to every dashboard change. The squashed history does not show when the import and the list parted.

## Guidance

1. After a change to a module under `resources/js/`, run the file from the repository root:

   ```bash
   node --test tests/theme-runtime.test.mjs
   ```

   It needs a Chromium on the path, or its path in `CHROMIUM_BIN`.

2. When a runtime module gains an import of another file in `resources/js/`, add that file's path to the list in the `before()` hook of the test file, next to `/theme-runtime.js`, `/core-components.js` and `/preview-bridge.js`.

3. When every test times out and none reaches an assertion, check the served paths first: compare the `import` lines of the modules in `resources/js/` with that list. A single failing test points at the behavior under test; all of them failing during start points at a module that did not load.

The list repeats what the directory already says. Serving every `.js` file of `resources/js/` from the fixture server would remove the second place to maintain. That change was not made in the work that found the problem, which only added the missing path.

## Why This Matters

The file is the only test that makes assertions on the runtime in a browser. Among other things it covers the theme runtime's mount and dispose cycle, the preview bridge's messages and the schedule decoration in the preview. While it cannot start, a regression in any of them passes PHPUnit, the dashboard lint and both builds, because none of those loads the runtime in a browser. A suite that is red for an unrelated reason also hides its own new failures: the first run after a change shows the same timeouts as before it.

## When to Apply

- A change touches `resources/js/theme-runtime.js`, `core-components.js`, `marketing-preferences.js` or `preview-bridge.js`.
- A new file is added under `resources/js/` and imported by one of them.
- A plan or review names the theme runtime tests as evidence: run them before the change as well, so an existing failure is not counted against the change.

## Examples

The state that broke the suite, in `resources/js/core-components.js`:

```js
import { registerMarketingPreferences } from './marketing-preferences.js';
```

and the list in `tests/theme-runtime.test.mjs` that did not name it:

```js
[
    "/theme-runtime.js",
    "/core-components.js",
    "/preview-bridge.js",
].includes(path)
```

Adding `"/marketing-preferences.js"` to the list made the twelve tests of that time pass again.

## Related

- [Theme runtime tests](../../../tests/theme-runtime.test.mjs): the fixture server and the `page()` helper.
- [Keep preview schedule decoration outside the dimmed link](../ui-bugs/preview-schedule-decoration-opacity-boundary.md): relies on these tests as the guard for the preview's scheduling cases.
- [Diagnose stale preview JavaScript after a successful Vite build](octane-stale-vite-manifest-preview.md): the other way a public runtime change goes unseen, in the running preview instead of the tests.
