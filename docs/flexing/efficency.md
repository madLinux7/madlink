# Efficiency Flexing 💪

## Alpine only when needed

madLink renders public pages on the server. Alpine loads only when the theme or a rendered core component needs it. Pages without that requirement skip the Alpine download and initialization.

**Already implemented:** Themes declare their requirement through `requires_alpine`. Core components declare theirs independently through the shared render scope, for example for legal sheets, the support button, or the QR code overlay. The renderer combines these requirements and passes them to the browser runtime as `data-requires-alpine`.

A shared promise reuses the dynamic import. `Alpine.start()` runs only once; on subsequent document changes, the runtime initializes the new DOM tree. Alpine is not unloaded once it has been loaded.

Click tracking does not force an Alpine download: `navigator.sendBeacon` is a native browser API called independently of Alpine. The theme flag therefore remains useful and stays in place.

**Planned addition:** Strict EU compliance mode will also declare a core requirement. The banner and marketing preferences bottom sheet must work even with `requires_alpine = false` and no legal or support sheets. Manual access through the footer requires Alpine even on pages without incoming UTM parameters.

Acceptance checks explicitly cover this combination and verify that initialization happens only once when multiple features request Alpine. Performance measurements and browser acceptance checks for this planned addition are still pending.

References: [Implementation plan](../plans/legal-overhaul2.md), [ThemeRenderer](../../app/Theming/Rendering/ThemeRenderer.php), [Browser runtime](../../resources/js/theme-runtime.js), [Click tracking](../../resources/js/app.js).
