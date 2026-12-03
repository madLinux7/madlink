---
title: Nested Reka dialogs apply the backdrop to the wrong surface
date: "2026-11-18"
category: ui-bugs
module: Dashboard legal previews
problem_type: ui_bug
component: frontend
symptoms:
  - "Opening a legal preview dims the dashboard a second time while the edit dialog stays sharp."
  - "Removing the second backdrop and applying brightness alone leaves the edit dialog sharp."
root_cause: logic_error
resolution_type: code_fix
severity: low
tags: [reka-ui, vue, dialog, overlay, blur, stacking-context, browser-verification]
---

# Nested Reka dialogs apply the backdrop to the wrong surface

## Problem

The Impressum and Datenschutz previews can open from an edit dialog. The existing dashboard backdrop should keep its original appearance while the edit dialog receives the additional dimming and blur.

## Symptoms

The first implementation rendered a second full-viewport backdrop behind the preview. It darkened the dashboard again and left the edit dialog sharp.

## What Didn't Work

Making the preview backdrop transparent and adding only a brightness filter to the edit dialog fixed the double dimming. The edit dialog still looked sharp because its filter did not include blur.

## Solution

[LegalPreviewDialog.vue](../../../dashboard/src/components/legal/LegalPreviewDialog.vue) checks whether the preview trigger is inside a `.legal-dialog`. In that case the preview overlay has a transparent background and no backdrop filter. When the trigger is outside an edit dialog, the preview uses the normal dashboard overlay.

The [Impressum form](../../../dashboard/src/components/legal/LegalConfigForm.vue) and [Datenschutz form](../../../dashboard/src/components/legal/PrivacyPolicyForm.vue) mark their trigger while the preview is open. The selector `.legal-dialog:has([data-legal-preview-open])` then applies `brightness(0.55) blur(2px)` to that edit dialog. The preview is portalled outside the edit dialog and uses z-index 203.

## Why This Works

Vue component nesting does not determine the stacking of portalled dialogs. The [dashboard styles](../../../dashboard/src/style.css) place the normal overlay at 200 and dialog content at 201. A second overlay at 200 therefore composites over the dashboard, below the edit dialog. A filter on the edit dialog affects only that dialog's rendered subtree. The portalled preview stays above it and outside the filter.

The [media picker](../../../dashboard/src/components/media/MediaPickerDialog.vue) already handles a similar case. It hides the cropper overlay and raises the picker overlay while cropping. That approach changes which surfaces sit beneath the full-viewport backdrop. The legal preview instead keeps the dashboard backdrop at its original layer and filters the editor directly.

## Prevention

- Decide which surface should receive the additional effect before selecting an overlay or changing a z-index. Check the rendered portal and its computed styles.
- Compare the dashboard overlay's color and blur before and after opening the child. Check the parent and child filters separately, and verify with a hit test that the child is on top.
- Verify that closing the preview clears the parent filter and returns keyboard focus to the trigger. If the preview also opens directly from a page, check that it still has a visible backdrop in that context.

Chrome checks at 390 px and 1280 px covered both nested legal dialogs. The original dashboard overlay kept its color and 2 px blur. The child overlay was transparent, the editor had brightness and blur, and the preview remained sharp and on top. Closing restored the editor and focused its preview button.

## Related

- [Reka portal menu hidden behind its dialog](reka-portal-menu-hidden-by-scoped-styles.md) explains how to verify selector matching and actual layer order.
