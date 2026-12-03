---
name: madlink-draft-preview-changes
description: Implement or debug madlink draft editing, Save/Restore, and live preview synchronization. Use when changing state, transport, or rendering across those boundaries.
---

# Draft editing and live preview

Keep editable state, preview rendering, and persistence separate. Canonical Blade rendering defines the appearance; previewing must not save changes.

## Trace the change

Follow the affected action through the current implementation:

`editor → draft → preview bridge → render endpoint → iframe → explicit Save`

Identify the saved baseline, editable state, dirty tracking, request payloads, and visible completion signal. For bugs, reproduce the reported transition before changing its owner. Decide whether the action needs immediate preview, debounced reconciliation, or persistence only; keep that policy explicit.

## Preserve the contracts

- Compute cumulative link changes against the saved baseline, not the previous preview request. Preserve stable identities, deletes, and effective order.
- Distinguish the full local editing snapshot, sparse preview input, and Save payload. Trace affected fields through each; presence in the store does not prove the renderer receives them.
- Preserve omitted versus explicit values: omission leaves state alone; null clears only where supported; empty lists replace prior lists. Retain meaningful false and zero values.
- Validate sparse input against effective state without filling the submitted payload with saved or computed values. Preserve authorization, revision checks, media ownership, and Save retry/idempotency behavior.
- Keep saved Custom values when switching themes or displaying defaults. Metadata refresh and preview responses must not overwrite unsaved edits.

## Make asynchronous work safe

Only the current page, draft revision, and request generation may commit a render. Cancellation alone cannot prevent stale completion. Apply freshness checks to responses, asset preparation, and iframe acknowledgements.

Start interaction feedback when the action begins. Once a render is delivered, finish loading feedback on the matching iframe mount or failure, rather than HTTP completion. Failures and reconnects must allow recovery without an older acknowledgement clearing newer feedback.

Validate message origin/source and page identity. Dispose of superseded ports, listeners, and timers; ensure reconnects schedule viable replacement work.

## Verify the affected behavior

Choose checks for the changed boundary: edit/Restore, rapid edits with reversed response order, reconnect/failure, link reordering, clearing values, or theme switches with unsaved Custom settings. Confirm preview leaves stored data unchanged, then verify Save/reload preserves the intended result.

Use focused backend tests and the project's permitted frontend checks. Inspect visible timing and rendering in the browser, including the later canonical render after any immediate patch. Compare saved/public output while respecting intentional preview differences such as navigation and analytics suppression. Report which behavior was actually verified.
