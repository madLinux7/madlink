---
title: Diagnose stale preview JavaScript after a successful Vite build
date: "2026-10-31"
category: workflow-issues
module: Dashboard live preview
problem_type: workflow_issue
component: development_workflow
severity: medium
applies_when:
  - "A public runtime change is absent from the preview after a successful build and browser reload"
  - "The local Octane server serves built public assets while the dashboard uses its own development server"
tags: [octane, vite, preview, asset-manifest, browser-verification]
---

# Diagnose stale preview JavaScript after a successful Vite build

## Context

During preview-to-link-editor implementation, the dashboard loaded its updated code, but preview clicks appeared inert. The public Vite build succeeded and the browser was reloaded. The iframe still referenced the previous hashed JavaScript bundle.

Reloading the local Octane workers, then reloading the browser, made the preview click open the matching editor. The useful diagnostic was the mismatch between the iframe's runtime URL and the built manifest.

## Guidance

1. Build public assets from the repository root with `pnpm run build`. The dashboard has a separate build configuration; its development server does not establish that the iframe uses the latest public runtime.
2. Inspect the preview iframe's `script[data-core-runtime]` element and record its `src`. Compare its path with the `file` value for `resources/js/app.js` in `public/build/manifest.json`, under `/build/`.
3. If the iframe still names the previous bundle after a browser reload, reload the local application's Octane workers:

   ```bash
   dex php artisan octane:reload
   ```

4. Reload the browser, confirm the iframe now references the manifest's bundle, and repeat the affected interaction. A successful build alone does not verify browser behavior.

If the URLs already match, investigate the interaction itself. If the public runtime uses a Vite development-server URL, investigate that server instead of applying a built-manifest diagnosis. This procedure concerns the local development instance.

## Why This Matters

The public runtime template resolves `resources/js/app.js` through Laravel's `Vite::asset()`. Outside hot mode, Laravel reads the Vite manifest through `manifest()`. In the installed Laravel source, that method stores parsed manifests in a static array keyed by path and reads the file only when that key is absent. It does not check the manifest's modification time on subsequent calls.

An existing Octane worker can therefore keep resolving the previous bundle after the file on disk changes. A browser reload requests another page but does not reset the worker's PHP memory. Reloading workers allowed this session's requests to resolve the new bundle.

## When to Apply

- A change under `resources/js/` works in source review but is missing from the rendered preview after building.
- Dashboard updates are visible while the iframe still points at an older public asset.
- Compare asset URLs before changing click handlers or the preview bridge to compensate for apparently missing behavior.

## Examples

In the observed session, the new manifest named `app-B3rQg98Q.js`, while the reloaded iframe still requested `app-W18IcW-0.js`. After `octane:reload` and a browser reload, preview-to-editor navigation worked. These hashes describe that observation; future builds will have different filenames.

## Related

- [Public runtime template](../../../resources/views/pages/runtime.blade.php): resolves the runtime URL and marks the script used by previews.
- [Public entry point](../../../resources/js/app.js): imports the preview bridge.
- [Public Vite configuration](../../../vite.config.js) and [dashboard Vite configuration](../../../dashboard/vite.config.ts): separate entry points and outputs.
- Installed dependency source: `vendor/laravel/framework/src/Illuminate/Foundation/Vite.php`, specifically `asset()`, `manifest()`, and the static `$manifests` property. Recheck these when upgrading Laravel.

The Vite asset manifest in this procedure is separate from theme package manifests and the theme catalog.
