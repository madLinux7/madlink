---
title: Keep preview schedule decoration outside the dimmed link
date: "2026-10-31"
category: ui-bugs
module: Dashboard live preview
problem_type: design_pattern
component: frontend
severity: medium
applies_when:
  - "Changing the schedule warning border or hourglass in the live preview"
  - "Refactoring preview decoration into a link child or pseudo-element"
  - "Verifying an opaque status indicator above translucent content"
tags: [preview, scheduling, opacity, compositing, overlays, browser-verification]
---

# Keep preview schedule decoration outside the dimmed link

## Context

The preview must keep time-excluded links editable while dimming their contents. The warning border and hourglass must remain fully visible. The later success state uses the same decoration with a different color and full link opacity.

The important design decision is the opacity boundary. A separate body-level decoration is deliberate, even though placing a child or pseudo-element inside the link would make positioning easier. Moving the decoration inside the dimmed link would change its painted appearance.

## Guidance

Keep the dimmed link and its status decoration in separate compositing groups. In the current implementation, `startPreviewScheduling()` creates a span with an SVG hourglass and appends it directly to the iframe body, outside the link. See [preview-bridge.js](../../../resources/js/preview-bridge.js), `syncWarning()`.

The preview shell sets the link opacity separately from the decoration. Its preview-only CSS defines the decoration's absolute positioning, non-interactive hit behavior, border, and icon colors. The current border width is set by `border: 3px dashed var(--preview-schedule-color)` in [show.blade.php](../../../resources/views/pages/show.blade.php), not by the theme's link border. The overlay adds no space to the link's layout.

Preserve the geometry work when changing this structure. `positionWarnings()` copies the link's rectangle and border radius; resize/scroll handling and transition-time animation frames keep the separate decoration aligned. A transform-only hover change needs that transition tracking even when the link's layout dimensions do not change.

## Why This Matters

CSS opacity composites an element together with its contents. A child with `opacity: 1` cannot undo the transparency of its parent, and increasing its z-index does not move it outside that group. Opacity is not inherited, so a child's computed value can still be `1` while its painted result is translucent. See [MDN's opacity description](https://developer.mozilla.org/en-US/docs/Web/CSS/Reference/Properties/opacity#description).

Consequently, an assertion that the hourglass has computed opacity `1` does not prove the visual requirement. Moving the existing SVG under the dimmed link could pass that assertion and still weaken both the icon and the frame. This compositing rationale is the constraint to preserve when simplifying the implementation.

This is a preview-shell concern. The dashboard's link label and schedule toggle use ordinary color classes through [useLinkSchedule.ts](../../../dashboard/src/composables/useLinkSchedule.ts); they do not need the preview overlay structure.

## When to Apply

- Changing the preview marker's DOM ownership, including replacing the span with a pseudo-element.
- Adjusting link opacity, custom-CSS precedence, warning colors, or status badges.
- Simplifying the geometry observers or handling a theme's hover transforms.

## Examples

An attractive but unsuitable refactor is to append the hourglass inside the link and give it `opacity: 1` and a large z-index. It remains part of the dimmed link's composited result. This is a consequence of CSS compositing, not a failed implementation attempt recorded in this session.

The retained structure is a dimmed link plus a separate, opaque body-level frame and badge. Active schedules switch the decoration to success colors and restore full link opacity; removing the schedule removes the decoration and restores any temporary inline opacity override.

The focused scheduling cases in [theme-runtime.test.mjs](../../../tests/theme-runtime.test.mjs) cover state boundaries, important inline opacity restoration, transformed geometry, and canonical document replacement. Preserve those tests, and also inspect actual iframe pixels in warning and success states. Check the decoration's ancestors when evaluating effective opacity; inspect its rectangle during hover and scrolling rather than relying on DOM presence or a single computed-style value.

The session's browser checks verified the visible border and hourglass separately from the dimmed content on buttons and regular/full-width tiles. The geometry regression first showed a transformed link at top 69 versus a frame at top 29; transition tracking made that focused case pass. These are local verification observations, not a claim about remote release state.

## Related

- [Portal rendering requires pixel and style verification](reka-portal-menu-hidden-by-scoped-styles.md): a different rendering-surface failure with the same need to inspect the painted result.
- [Stale public Vite assets under Octane](../workflow-issues/octane-stale-vite-manifest-preview.md): verify the served iframe bundle before investigating missing preview changes.
