---
title: A singleton first resolved during a request is rebuilt on every Octane request
date: "2026-12-19"
category: performance-issues
module: Theme registry and public page rendering
problem_type: performance_issue
component: infrastructure
symptoms:
  - "Every public page view rescanned the installed theme packages, although ThemeRegistry is registered as a singleton"
  - "Public page views queued behind each other on the exclusive theme lock that the scan takes"
  - "Moving the render path to a shared lock would not have helped: the per-request scan still took the exclusive lock"
root_cause: config_error
resolution_type: config_change
severity: high
framework_version: "Laravel 13.45, Octane 2.26 on FrankenPHP"
tags: [octane, singleton, warm, worker-state, theme-registry, theme-lock, performance]
---

# A singleton first resolved during a request is rebuilt on every Octane request

## Problem

`ThemeRegistry` is registered with `$this->app->singleton()` in `app/Theming/ThemeServiceProvider.php`. Under Octane it was still built again for every request. Its resolver closure scans the theme packages under the instance-wide exclusive theme lock, so every public page view took that lock and public pages were rendered one at a time.

## Symptoms

- Each page view ran the registry's package scan again instead of reusing the worker's scan.
- Concurrent public page views waited for each other on the theme lock.

## What Didn't Work

- The first B03 plan only moved page rendering, theme assets and the draft preview from the exclusive lock to a new shared lock. That plan, a cross-model check and the user's read-through all missed that the registry is created per request. Two reviewers in the final document review found it after reading the service provider and `config/octane.php`. (session history)
- The project's Octane guideline says "Octane boots the application once and reuses it across requests, so singletons persist between requests." This is true only for a singleton that is already resolved on the booted application. It does not hold for one that is first resolved inside a request.

## Solution

List the service in the `warm` array of `config/octane.php`, so the worker resolves it once at boot:

```php
'warm' => [
    ...Octane::defaultServicesToWarm(),
    // One registry per worker: its first package scan takes the exclusive theme lock.
    ThemeRegistry::class,
],
```

`test_an_octane_worker_reuses_one_registry_across_requests` in `tests/Feature/Theming/ThemeRegistryBootTest.php` holds this. It warms a fresh application with `Laravel\Octane\ApplicationFactory::warm()`, resolves the registry from two clones, and expects the same instance. Removing the `warm` entry makes it fail, and so does registering the registry with `bind()` instead of `singleton()`.

## Why This Works

`Laravel\Octane\Worker::handle()` (`vendor/laravel/octane/src/Worker.php`) serves each request from `$sandbox = clone $this->app` and calls `$sandbox->flush()` afterwards. A singleton resolved during the request is stored only on the clone, so the next request's clone resolves it again from the provider closure. `ApplicationFactory::warm()` resolves every service in `octane.warm` on the base application before the first clone exists, so every clone inherits that instance.

After the change, a warm worker served page views in 50 to 72 ms while another process held the shared lock. Those views took no exclusive lock. The per-request rebuild before the change was concluded from reading this code, not observed on a live worker.

## Prevention

- A singleton whose construction or first use is expensive, takes a lock, or holds per-worker caches must be listed in `octane.warm`. A `singleton()` registration alone gives one instance per request under Octane.
- Before changing how a service locks or caches, check where the service is first resolved: at worker boot (warm) or inside a request.
- A warmed service lives for the whole worker. It must not hold request state; the guideline about not injecting the request, container or config into a singleton's constructor applies to it.

## Related Issues

- `docs/solutions/workflow-issues/octane-stale-vite-manifest-preview.md`: a different case where worker state outlives files changed on disk.
- `docs/solutions/database-issues/sqlite-read-then-write-transaction-lock.md`: lock contention between concurrent Octane requests, at the database layer.
