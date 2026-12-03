---
title: Reka portal menu hidden behind its dialog despite passing accessibility checks
date: "2026-10-30"
category: ui-bugs
module: Dashboard Theme Marketplace
problem_type: ui_bug
component: frontend
symptoms:
  - "The catalog options menu opens but no menu item is visible."
  - "The accessibility tree contains the menu item and keyboard focus enters it."
root_cause: incomplete_setup
resolution_type: code_fix
severity: medium
framework_version: "Vue 3 with Reka UI 2.10.1"
tags: [reka-ui, vue, portal, scoped-css, stacking-context, browser-verification]
---

# Reka portal menu hidden behind its dialog despite passing accessibility checks

## Problem

The Theme Marketplace's three-dot menu opened without displaying “Katalog aktualisieren”. Its portal content existed behind the dialog, so the action was inaccessible to a pointer user despite apparently working keyboard behavior.

## Symptoms

During the investigation, the accessibility tree reported the menu and its item. Escape closed the menu and returned focus to its trigger. A screenshot nevertheless showed no menu surface.

DOM inspection found `class="catalog-menu"` on the content but no matching Vue `data-v-*` scope attribute. Both the content and its positioned parent had computed `z-index: auto`; the content also lacked its intended background. These are observations from the failing state, not properties of every Reka portal.

## What Didn't Work

The first browser check accepted accessibility-tree presence and Escape/focus behavior as proof of success. That missed the painted result. The user reported the same invisible menu after that check.

Putting `z-index: 202` in the component's scoped stylesheet did not help: the generated selector did not match the rendered content. Increasing that number without fixing the selector would have left the same failure.

## Solution

Move the narrowly named portal styles to an unscoped `<style>` block. Keep the ordinary component styles scoped. This follows the existing `appearance-popover` precedent in `dashboard/src/components/ui/AppearanceMenu.vue:170`.

The marketplace renders `DropdownMenuContent` inside `DropdownMenuPortal` at `dashboard/src/components/theme-marketplace/ThemeCatalogView.vue:201`. Its matching unscoped styles start at `dashboard/src/components/theme-marketplace/ThemeCatalogView.vue:518`:

```vue
<style>
.catalog-menu {
  z-index: 202;
  background: var(--popover);
  color: var(--popover-foreground);
  box-shadow: var(--shadow-lg);
}
</style>
```

This excerpt shows the relevant properties; the implementation also supplies spacing, borders and item states. Do not remove scoping from the whole component or introduce broad global menu selectors.

## Why This Works

The class selector reaches this rendered portal node without requiring the missing scope attribute. The dashboard overlay and dialog use levels 200 and 201 in `dashboard/src/style.css:549` and `dashboard/src/style.css:558`; the menu's level 202 places it above them.

In the installed Reka source, `dashboard/node_modules/reka-ui/src/Popper/PopperContent.vue:375` reads the content's computed z-index and `dashboard/node_modules/reka-ui/src/Popper/PopperContent.vue:402` assigns it to the positioning wrapper. This explains why fixing the content selector also repaired the wrapper's stacking level. Recheck this implementation detail after dependency changes.

The corrected browser capture showed the item visibly above the dialog. Computed styles reported 202 for both content and wrapper, and a hit test at the menu's center returned a descendant of the menu. Arrow-key navigation visibly focused the item. Typecheck, affected-file ESLint, production build and `git diff --check` passed; no dashboard tests were run.

## Prevention

When adding a portal menu inside a dialog:

1. Open it in the real browser and inspect the screenshot, not just the accessibility tree or locator visibility.
2. Inspect the rendered class, scope attributes and computed background/z-index. A portal alone does not imply that scoped styles fail; verify the actual node and selector.
3. Check the positioned wrapper as well as the content. Diagnose selector matching before increasing stacking values.
4. Confirm that hit testing reaches the visible menu, then check keyboard navigation, Escape and focus return. A center hit test supplements the screenshot; it does not prove every item or action works.
5. Keep portal selectors component-specific and use the dashboard color variables. For actions that mutate data, verify execution only with the authorized isolated fixtures.

## Related Issues

No related issue or existing solution document was identified. `AppearanceMenu.vue` is the local implementation precedent, rather than a separate learning about this failure.
