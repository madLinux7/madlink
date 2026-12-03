---
title: The prohibited rule lets a null storage field through a form request
date: 2026-12-02
category: security-issues
module: Page content save and media permissions
problem_type: security_issue
component: api_layer
symptoms:
  - "A content save with links.items.*.thumbnail_path set to null returns 200 instead of 422"
  - A link loses its thumbnail and catalog usage although the user has no media write permission
root_cause: wrong_api
resolution_type: code_fix
severity: high
tags: [laravel, validation, prohibited, form-request, allowlist, mass-assignment, media-permissions]
---

# The prohibited rule lets a null storage field through a form request

## Problem

`PageContentSaveRequest` admitted the storage fields `thumbnail_path` and `favicon_path` in the `links.items.*` `array:` allowlist and guarded each with `['prohibited']`. A client sending `thumbnail_path: null` passed validation, and `PageContentSaveService::saveLinks()` copied the key into `Link::update()`. A user with links write but without media write could therefore detach a link thumbnail, which the media-write gate exists to forbid.

## Symptoms

- `PATCH /api/v1/pages/{page}/content` with `{"id": "...", "thumbnail_path": null}` in `links.items` answered 200.
- The link's `thumbnail_path` became null and its catalog usage was removed.
- The media-write gate in `PageContentSaveRequest::changesMediaSlot()` did not fire, because for link items it looks only at `thumbnail_asset_key`.

## What Didn't Work

- The planning research for the media-write change listed "`favicon_path` from clients is `prohibited`" as an existing protection and built the media gate around the asset keys only (session history). The rule looked like a block, so nobody checked what it does with `null`.
- No local reviewer flagged it. The independent cross-model review found it, and a validator confirmed it from source.

## Solution

Remove storage fields from the `array:` allowlist instead of guarding them with `prohibited`. A key outside the allowlist fails the `array:` rule whatever its value, `null` included, so the request answers 422 before the service sees it.

Before:

```php
'links.items.*' => ['array:id,client_key,title,url,thumbnail_path,thumbnail_asset_key,...,favicon_path,favicon_key,...'],
'links.items.*.thumbnail_path' => ['prohibited'],
'links.items.*.favicon_path' => ['prohibited'],
```

After:

```php
'links.items.*' => ['array:id,client_key,title,url,thumbnail_asset_key,...,favicon_key,...'],
```

Storage paths reach `Link` only through the service's own media resolution: `$thumbnailPaths` and `$faviconPaths` are resolved in `PageContentSaveService::save()` and applied in `saveLinks()`.

## Why This Works

Laravel's `validateProhibited()` is `! $this->validateRequired($attribute, $value)` (`vendor/laravel/framework/src/Illuminate/Validation/Concerns/ValidatesAttributes.php`). `validateRequired()` fails for `null`, a blank string and an empty countable, so `prohibited` passes for exactly those values. A present key with a passing rule stays in `validated()`. `prohibited` therefore blocks only non-empty values. It does not keep a key out of the validated data.

The service copies every remaining item key except `favicon_key` into `Link::update()` via `Arr::except($item, ['id', 'client_key', 'thumbnail_asset_key'])`, and `Link` declares `thumbnail_path` fillable, so a passing `null` became a write. The `array:` allowlist is the guard that decides which keys exist at all.

## Prevention

- Never list a field in an `array:` allowlist (or a request's rules) only to forbid it. Leave it out, so its presence is a validation error.
- Use `prohibited` only where the code that reads the validated data treats `null`, `''` and `[]` exactly like an absent key.
- When a service passes validated input to `update()` or `fill()`, check each key the request accepts against the authorization gate, not just the keys the gate names.
- Regression test: `tests/Feature/Security/PermissionMatrixTest.php`, `test_link_writer_without_media_write_saves_links_only_without_thumbnail_keys`, sends `thumbnail_path: null` and `favicon_path: null` and expects 422 with the thumbnail unchanged.

## Related Issues

- No existing learning covers request validation semantics. `docs/solutions/database-issues/sqlite-read-then-write-transaction-lock.md` is the only other learning that touches account permissions; it covers a SQLite lock in the permissions save and setup, not authorization.
