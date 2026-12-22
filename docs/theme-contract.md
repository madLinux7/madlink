# Theme Contract v1

Status: Implemented in release step 13. TV1–TV6 and the technical interfaces below are the agreed baseline; the operator notice remains subject to legal review. MUST/SHOULD/MAY describe the target contract, not proof of implementation or acceptance-test completion. Implementation evidence and remaining release gates are recorded in the release checklist.

The confirmed requirements in [TV1–TV6 of the release checklist](../CHECKLIST__BEFORE_RELEASE.md#theme-vertrag-v1--festgelegt-am-2026-10-02) remain the baseline. This document progressively specifies their supported interfaces. Implementation belongs to [release step 13](../PLANS/v0.1-release.md).

## Scope and trust model

This contract describes the supported presentation interface for built-in, official, and community themes. It does not define a server-side plugin system or allow themes to extend dashboard fields. Theme selection and configuration remain available through the existing REST API as well as the dashboard.

Three independent questions MUST remain distinguishable in diagnostics and management interfaces:

| Question | Meaning |
| --- | --- |
| Technically loadable? | The package has a usable identity, required files, valid rendering metadata, and supported application/contract versions. These loading requirements apply to local themes too. |
| Contract-conformant? | The theme uses the documented presentation interface and meets its behavior, accessibility, privacy, and resource requirements. Manifest validation alone does not establish this. |
| Catalog-verified? | The exact package version and file revision have passed the official automated and human review and match the latest successfully checked catalog. A self-declared manifest flag cannot grant this status. |

Local development and locally modified themes do not require catalog approval. They may use local extensions on the operator's responsibility, but those extensions are outside the supported contract and do not qualify for catalog verification. Presentation restrictions below are conformance and catalog-review requirements, not a claim that PHP execution has been sandboxed. Explicit technical loading rules, path containment, and protection of other packages remain mandatory.

Blade can execute PHP; same-origin JavaScript can potentially reach authenticated application surfaces. Read-only data, escaping, CSRF protection, and static analysis do not isolate malicious theme code. Catalog themes are reviewed application code. The core MUST NOT execute an unreviewed downloaded package merely to decide whether to trust it.

The page verification badge and a theme package's catalog verification are unrelated. Only the core determines either status. Built-in identity and protections originate in core-owned registration, not the mutable `builtin` field. Built-ins cannot be overwritten or uninstalled through theme management.

## Package structure and identity

The package root is one directory named exactly after its `slug`. Required files are `theme.toml`, `theme.blade.php`, and `css.blade.php`. Optional theme partials live under `partials/`; local resources live under `assets/`. Preview images may also live directly in the package root as `thumbnail.jpg`, `thumbnail.png`, `thumbnail.webp`, or `thumbnail.gif`. A released package also contains `LICENSE` and all required notices/source attribution for third-party material. Authoring tools may live in an author's repository, but installation MUST NOT execute Composer, Node, build, or installation scripts.

The slug matches `^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$`, is 1–64 ASCII characters, and is immutable. `humilis`, `aviditas`, and `aura` are reserved for their actual built-ins. Renaming a slug creates another theme, not an update. The slug alone determines the CSS/JS prefix. JavaScript identifiers replace its hyphens with underscores; CSS selectors and manifest class names retain the hyphens.

Every theme renders one root element with both `madlink-page` and `madlink-<slug>` classes. Scope theme CSS to that root, prefix theme-owned classes/IDs/keyframes/JavaScript names, and leave core-owned classes and hooks unchanged. Partial view names have the form `themes::<slug>.partials.<name>`; nested names stay inside the same package. Cross-theme includes, arbitrary application includes, and dynamic view names derived from user input are outside the contract.

### Manifest schema — exact validation

`theme.toml` MUST be a UTF-8 TOML document, with no duplicate keys. Legacy `theme.json` packages, including packages containing both manifest formats, are rejected. TOML date/time values and non-finite numbers are unsupported. TOML has no null value: omit nullable fields to select their documented automatic/core defaults. JSON REST payloads retain null support. Types are strict: `"true"`, `1`, and `true` are not interchangeable. Unknown keys are conformance/catalog errors; a local extension may retain extra keys as unsupported metadata, but the core MUST NOT interpret them as capabilities or forward them into the supported render context. Invalid values for known technical fields are loading errors, not silently coerced defaults.

| Field | Requirement and exact v1 value |
| --- | --- |
| `slug` | Required string matching the directory and identity rules above. |
| `name` | Required nonempty display string, maximum 255 characters; escaped on output. |
| `contract_version` | Required integer `1` for this contract, including local development. |
| `theme_version` | Required positive integer, including local development. Strings and floats are rejected. |
| `madlink_min_version` | Required complete SemVer minimum application version, including local development; see below. |
| `author` | Nonempty display string, maximum 255 characters. Required for built-ins/catalog submissions; optional while developing locally. No authorization semantics. |
| `license` | SPDX license identifier or expression for the theme code. Required for built-ins/catalog submissions, with matching license text; omission during local development never waives licensing obligations. |
| `tags` | Optional array of at most six unique Unicode tags; see presentation rules below. |
| `screenshots` | Optional array of at most six unique raster image filenames directly in the package root, in gallery order. |
| `summary` | Optional table with required `en` and optional `de`; each nonempty string is at most 160 visible characters. |
| `repository_url` | Required for catalog verification: canonical HTTPS URL on `github.com` or `codeberg.org`, with no credentials, `.git` suffix, trailing slash, query, or fragment. Must match the official catalog entry. Optional locally; not an arbitrary download source. |
| `preview_gradient` | Core gradient preset key or custom CSS gradient accepted by the shared `GradientCss` rule (maximum 1000 characters). Exactly one of `preview_gradient` and `preview_thumbnail` must be present. Blank values, `custom`, thumbnail filenames, external URLs, and arbitrary paths are invalid here. |
| `preview_thumbnail` | Alternative to `preview_gradient`; if present, must be the boolean `true`. Requires exactly one of `thumbnail.jpg`, `thumbnail.png`, `thumbnail.webp`, or `thumbnail.gif` directly in this theme’s package root, with matching image content/MIME. Missing or multiple thumbnails are invalid. |
| `link_type` | Required `link_button` or `link_tile`. Controls editor capabilities, link components, and preview behavior, never inferred from the slug. |
| `avatar_customizable` | Required boolean. |
| `avatar_breakpoint_class` | Required safe single CSS class when `avatar_customizable` is true; otherwise omitted. If provided, matches `^[a-zA-Z_][a-zA-Z0-9_-]*$` and follows theme prefix scoping. |
| `static_accent` | Optional `light` or `dark`; omission means automatic core resolution. Explicit user color overrides it. |
| `default_config` | Required TOML table; only the design keys below. Empty object is allowed except that customizable avatars require complete avatar defaults. |
| `requires_alpine` | Optional boolean, default `false`; combined with rendered core component requirements. |
| `assets` | Optional object with only `styles` and `scripts`; each is an ordered list of unique package-relative paths under `assets/`, default `[]`. Referenced files must exist. No URL schemes, leading slash, backslash, traversal, query, or fragment. |

`builtin`, `official`, `verified`, and similar claims are not v1 manifest fields. The old built-in manifests must be adjusted, not trusted. Diagnostics can explain ignored legacy claims in local packages; their presence cannot bypass reserved-slug or integrity rules.

The removed fields `version`, `madlink_version`, and `short` are rejected even when the replacement fields are also present. There are no legacy aliases.

### Minimum application version

`madlink_min_version` accepts exactly one complete SemVer 2.0.0 value, such as `0.1.0`. Ranges, comparators, wildcards, `latest`, caret/tilde shorthand and OR expressions are rejected. The running application must be greater than or equal to this minimum under SemVer precedence, including prereleases; build metadata does not affect precedence. For example, `0.1.0-rc.1` is below `0.1.0`.

One shared parser/validator MUST serve all consumers. Breaking changes to render fields, component behavior, or lifecycle interfaces require another contract version; additive internal refactoring does not.

### Package presentation

Authors place `tags` and `screenshots` after `license` and before `theme_version`. The optional `[summary]` table follows scalar fields and arrays, before `[default_config]`. The generator emits this grouping with empty arrays. Key order and whitespace do not affect validity.

Tags are NFC-normalized and compared using Unicode case folding. A word tag has 3–24 graphemes, begins with an uppercase letter and continues in lowercase letters, optionally separated by single internal hyphens. An acronym has 2–6 uppercase letters or digits and at least one letter. Leading, trailing or doubled hyphens and duplicate identities are invalid. `Modern`, `Ökologisch`, `Retro-futuristisch`, `UI` and `3D` are valid; `modern`, `24`, `_Modern`, `AB--CD` and `ABCDEFG` are invalid. Tags carry no Official, core or Verified authority.

Screenshots are simple package-root JPG/JPEG, PNG, WebP or GIF filenames. Declared files must exist and match their raster MIME, contain no links, and be at most 2 MiB and 4096 × 4096 pixels. Screenshot objects, subdirectories, traversal, external URLs, SVG and duplicate references are invalid. The optional root thumbnail appears first in the gallery, followed by the screenshot array; a repeated thumbnail appears only once. A gradient is not a gallery image.

The description comes from this package's `README.md`, with valid `README.de.md` preferred for German and English as fallback. Each file is at most 128 KiB of UTF-8. Missing or unusable README content yields an empty description without invalidating the rest of the theme. The response reports the actual README language. Generated themes get a neutral README for their new name and slug, empty presentation arrays and no inherited marketing summary, while LICENSE and source attribution remain intact.

README rendering uses a separate CommonMark configuration with raw HTML stripped, a maximum nesting depth of ten and no attributes extension. Only HTTP, HTTPS, `mailto` and local fragment links survive normalized URL checks. Relative repository links resolve against the selected exact commit. Images refer only to checked raster files of the same package and use locally served URLs; rendering never fetches an external image or executes a package. The legal-document renderer remains separate.

Presentation cache identities include the repository, slug, `theme_version`, exact commit and renderer revision, or the installed package's complete snapshot hash. A renderer revision change re-extracts an unchanged pin; successful current revisions are reused. Media are content-addressed outside executable theme directories and delivered locally with checked MIME, `nosniff` and immutable URLs. The shared media budget defaults to 512 MiB through `theming.presentation_media_max_bytes`. Publication writes all required bytes before atomically exposing references; cleanup and media reads share a lock. A failed extraction preserves the last usable presentation for the same identity, never another version's content. After a successful upgrade, cleanup removes the previous renderer's record.

Repository stars and the repository owner's avatar are separate from package presentation and manifest `author`. Only the existing catalog refresh contacts GitHub or Codeberg, including repositories of installed local themes. GitHub uses `stargazers_count`; Codeberg uses `stars_count`. Unknown stars remain null, while failures preserve the last successful value and its check time. Conditional requests, bounded timeouts and retries limit refresh work. Avatars are raster images of at most 1 MiB and 1024 × 1024 pixels, fetched only from the provider's allowed host with a validated, pinned public IP and no redirects. Browsers receive local image URLs; marketplace reads never contact providers.

`GET /api/v1/themes/marketplace` accepts `q`, `tag`, `catalog_origin` and `locale`. Search and case-folded tag filtering apply to installed and catalog themes; the origin filter applies only to catalog themes. Tag facets come from the unfiltered permitted collection. Lists contain compact card metadata, without full README HTML or gallery arrays. `GET /api/v1/themes/marketplace/{slug}/presentation` selects `source=installed` or `source=catalog`, a required catalog `theme_version`, and `locale=de|en`. The server resolves the exact snapshot or commit and returns its presentation identity and effective README language. Cards prefer the installed package; details never substitute another selected version's content or verification state.

### Design defaults — exact shape

Only existing editor options are allowed. Unknown nested keys, media paths/IDs, permissions, executable expressions, and author-supplied `computed_accent_color` are rejected. The same underlying validation and resolution rules MUST serve theme defaults, REST writes, and preview; do not create a second business-logic path. The table lists author inputs, not already resolved render values. A manifest states a standard value only by supplying it; each Core value in the table is what a page shows when its switch is off or the field is missing.

| Key | Type, accepted values, and Core value |
| --- | --- |
| `background` | `gradient`, `profile_pic`, or `custom`; fallback `gradient`. Missing media uses the core gradient fallback; defaults cannot attach media. |
| `gradient` | Existing core preset key or `custom`; fallback `brand-default`. |
| `custom_gradient` | A single safe CSS gradient accepted by the core `GradientCss` rule, max 1000 characters; fallback `null`. A `custom` gradient requires a nonempty valid value. A valid inactive custom value is retained when another preset is selected, but does not affect rendering. No URL or injected declaration. |
| `font` | Object with only `head`, `body`; activation flags are forbidden in manifests. Each channel has only `family` (core catalog key) and `weight` (integer 100–900 in steps of 100). Missing defaults resolve to Geist 700/head and Geist 500/body. |
| `avatar` | Object with only `border-radius`, `breakpoints`; activation flags are forbidden in manifests. For customizable themes, explicit radius and breakpoints are required in the manifest. Radius is an integer percentage string `0%`–`50%`. |
| `avatar.breakpoints` | List of at most 10 objects with exactly `x`, `max-width`, `max-height`; integers, distinct `x` in 1–7680, dimensions in 1–4096. Empty list is valid. Core orders by descending `x`; breakpoints apply as max-width media queries. |
| `link_button` | Object containing only the following listed properties; not additional tile/editor controls. |
| `link_button.gap_x`, `.gap_y` | Integers 0–228 and 8–72 respectively; fallbacks 0 and 14. |
| `link_button.form` | `rect` or `rounded`; fallback `rounded`. |
| `link_button.shadow_type` | `drop_right`, `drop_left`, `none`, `plain`, `inset`, `lgbtq`, `glossy`; fallback `none`. |
| `link_button.type` | `filled` or `outlined`; fallback `filled`. |
| `link_button.default_color`, `.default_text_color`, `.shadow_color` | One safe CSS color, max 50 characters; fallback `null`. Accepted forms: hex RGB/RGBA, CSS named colors, `transparent`, `currentColor`, and numeric `rgb()`/`rgba()`/`hsl()`/`hsla()`. No `url()`, `var()`, expression, or additional declaration. |
| `qr_code` | `toggle`, `always`, or `hide`; fallback `toggle`. |
| `accent_color` | Six-digit `#RRGGBB`; omission resolves to `null` (Auto). Supplying it is enough for the standard values to switch the accent on. |

Current preset keys are `brand-default`, `yoda`, `neuro-mancer`, `black-rose`, `vice-city`, `pure-lust`, `after-the-rain`, `rastafari`, `high-flame`, `sunset-lavender`, `summer-ice`, `void-purple`, `aurora`, `deep-space`, `navy-abyss`, `deep-ocean`, `midnight`, `pure-dark`, `egg-shell`. The core owns this catalog; themes do not register presets.

Current font keys are `geist`, `inter`, `cascadiaMono`, `habibi`, `archivo`, `dmSans`, `saria`, `cause`, `googleSansFlex`, `roboto`, `quanticoRegular`, `quanticoBold`, `quanticoItalic`, `quanticoBoldItalic`, `abel`, `domine`, `merriweather`, `playfairDisplay`, `cormorantGaramond`, `geistMono`, `jetBrainsMono`. The core resolves actual style/weight for fixed-weight fonts; authors must not synthesize another font catalog or load remote fonts.

Saved page values and activation are independent. Page configurations alone accept `accent_color_active`, `font.custom`, `avatar.custom`, and `link_button.{gap_x_custom,gap_y_custom,shadow_custom,color_custom,text_color_custom,shadow_color_custom}`; manifests never contain these switches. A switch that is on renders the saved value. A switch that is off renders the Core value from the table above for every theme, so a theme switch changes neither saved values nor the look of switched-off controls. The avatar is the one exception: switched off, it renders the current theme's avatar defaults. A field without a switch (`background`, `gradient`, `custom_gradient`, `qr_code`, `link_button.form`, `link_button.type`) renders its saved value or the Core value. An invalid saved value falls back to the same off value. Explicit color `null` means Auto; zero, empty breakpoint lists, and shadow `none` are values, not missing inputs. Legacy `use_theme_defaults`, `*_use_theme_defaults`, and `*_global` fields are rejected by the API and manifest validator.

Enabling a switch initializes only missing values, from the value the control showed while off. Disabling it, changing themes, and package/local refresh preserve saved values. Applying a theme's standard values is the only operation that copies manifest values into a page: every switch whose value the manifest supplies is turned on with that value, every other switch is turned off without touching its saved value, the avatar switch is turned on with the theme's avatar defaults, and the fields without a switch take the manifest or Core value. `reset_config` is this standard config as a patch; the dashboard stages it over the draft, `POST /api/v1/pages/{page}/theme/reset` merges it over the saved configuration, and `POST /api/v1/pages` with an optional `theme` creates the page with it. Render values never flow back into storage.

Accent calculation remains independent: active page accent, then declared static accent, then background-based resolution and its existing fallback. Themes consume the resolved accent rather than re-reading images or writing computed values.

## Render data — closed interface

The following names and shapes are the complete theme-facing context, shared by `theme.blade.php`, `css.blade.php`, and own-package partials. Type names in this document are descriptive interfaces, not existing PHP class names or imports. Implement them as immutable display objects/value arrays with no Eloquent inheritance, lazy accessors, service references, or write methods. Lists are plain ordered arrays; map keys and nullable fields below are always present. Empty lists use `[]`, absent optional values use `null`, and ordinary strings are unescaped text until output. A theme MUST NOT mutate or reorder prepared data.

Only this explicit context crosses the theme boundary. Rendering a theme as an ordinary `@include` of a richer shell view would inherit additional variables; the implementation MUST prevent that accidental inheritance. The shell may prepare more data privately, but that does not make it a theme API. Read-only values are an API boundary, not a PHP sandbox.

| Variable | Type and semantics |
| --- | --- |
| `$page` | `PageDisplay` as defined below. |
| `$links` | `list<LinkDisplay>` in the exact core-approved display order for this context. |
| `$profileImageUrl` | `string\|null`; resolved displayable profile image. |
| `$backgroundUrl` | `string\|null`; resolved effective media source for the selected background mode, including the profile image when that mode is selected. Null for a gradient/fallback. |
| `$backgroundMimeType` | `string\|null`; effective media MIME, paired with `$backgroundUrl`. Supported page media use `image/jpeg`, `image/png`, `image/webp`, `image/svg+xml`, `image/gif`, `video/mp4`, `video/webm` where permitted by the field. |
| `$qrCodeUrl` | `string\|null`; prepared QR image URL. Availability and configured visibility are separate; core renders the configured widget. |
| `$gradient` | Immutable `GradientDisplay` with `value:string`, `name:string`, `css:string`, and pure `css():string` returning that same prepared CSS. No service calls. |
| `$accentColor` | Resolved six-digit hex color string. |
| `$fontConfig` | Map with `head` and `body`, each a `FontDisplay` map below. |
| `$linkButtonConfig` | `LinkButtonDisplay` map below. |
| `$avatarBorderRadius` | Valid percentage string or `null` when avatar customization is disabled. |
| `$avatarBreakpointClass` | Validated single class or `null`; consumers need not derive it from a slug. |
| `$avatarBreakpoints` | Validated breakpoint list described above, ordered descending by `x`; empty when customization is disabled. |
| `$legals` | Ordered `list<LegalDisplay>` maps below; contains only public display information for assigned documents. |
| `$locale` | `de` or `en`, core-selected with English fallback. |
| `$isPreview` | Boolean render context; does not grant additional theme access. |
| `$previewTemplateLink` | `LinkDisplay` in preview, otherwise `null`; an inert example for core template components, never an ORM model or persisted link. |
| `$themeAssets` | Read-only map from own-package `assets/...` and root `thumbnail.jpg/png/webp/gif` paths to prepared revision-bound URLs; empty when there are no assets. |

### PageDisplay

Read-only object properties: `id:string` (page ULID), `slug:string`, `title:string`, `bio:string|null`, `theme:string` (validated slug), `theme_config:ResolvedDesignConfig`, `social_links:list<SocialEntry>`, `support_links:list<SupportEntry>`, `is_verified:bool`, `public_url:string`. The only compatibility method is `publicUrl():string`, which returns the already prepared `public_url`. There are no relationships, owners/employees/accounts, permissions, sessions, persistence helpers, or dynamic property access.

`ResolvedDesignConfig` is a normalized map of the design keys listed above, with their stated fallback values. The `font` channels and `link_button` defaults are complete maps; `avatar` is `null` for a non-customizable theme, otherwise a complete avatar map. It excludes activation switches, stored media paths, `computed_accent_color`, and arbitrary extra stored keys. Fonts/contrast/media decisions are consumed from the resolved companion variables, not recomputed from this input description.

`SocialEntry` is a map with `platform:string` and `url:string`. Platform is one of `facebook`, `twitter`, `instagram`, `tiktok`, `snapchat`, `spotify`, `tidal`, `deezer`, `applemusic`, `amazonmusic`, `pandora`, `youtube`, `twitch`, `linkedin`, `github`, `website`, `email`. The core normalizes legacy aliases such as `x` to `twitter`. URLs are prevalidated HTTP(S), or `mailto:` for email; platform-host restrictions remain core rules.

`SupportEntry` is a map with `platform:string` and `url:string`, retaining the existing property name. For `kofi`, `paypal`, `patreon`, `buymeacoffee`, `url` is a validated HTTP(S) target. For `bitcoin`, `ethereum`, `litecoin`, `dogecoin`, `tron`, `solana`, `monero`, `xrp`, `xlm`, `cardano`, `polkadot`, `polygon`, it is a validated wallet value, NOT a navigable URL. Shared support components own the distinction, labeling, and explicit clipboard action.

### LinkDisplay

| Read-only property | Type / meaning |
| --- | --- |
| `id` | `string\|null`: persisted ULID, or `null` for a new unsaved link/template. |
| `key` | `string`: stable unique display key within this page. Persisted links use their ID; draft links use a core-prepared stable draft key. The inert template uses reserved `__preview_link__`, never a live list key. |
| `title` | `string`, plain text. |
| `url` | `string`, validated final destination, including applicable core UTM handling. The inert template uses `#`; shared components disable navigation in preview regardless. |
| `thumbnail_url`, `favicon_url` | `string\|null`, resolved media URLs; never paths or storage keys. |
| `thumbnail_position` | `left`, `right`, or `none`; normalized default `left`. |
| `thumbnail_type` | `rect`, `round`, or `rounded`; normalized default `rect`. |
| `favicon_position` | `top-left`, `top-right`, or `none`; normalized default `top-left`. |
| `title_position` | `center`, `top`, or `bottom`; normalized default `center`. |
| `hide_title` | `bool`; shared link components render the title transparent while a thumbnail is shown. The title stays in the markup. |
| `is_top` | `bool`; affects tile presentation only. |
| `sort_order` | Nonnegative integer display position; themes must not resort by it or another field. |
| `custom_css` | `string\|null`: core-sanitized CSS declarations, not a full stylesheet. Null means no declarations. |

The inert template has `id: null`, empty title, null media/CSS, `is_top: false`, `sort_order: 0`, and the normalization defaults above. No visibility/scheduling/persistence methods or `design_presets` blob are passed. Shared components may use core-private click metadata, but it is not an extra public theme field and must not leak upstream request/model objects.

Public links are filtered for visibility and schedule before rendering. Preserving current editor behavior: preview displays the current visible draft links even when their schedule would hide them publicly, so authors can edit them; scheduling remains core-owned. Fast and full preview paths MUST use this same preview policy. A theme never decides which items to publish, which links to track, or how to forward parameters.

### FontDisplay, LinkButtonDisplay, and LegalDisplay

`FontDisplay` is an array with exactly `key:string` (catalog key), `family:string` (display/CSS family), `url:string` (prepared local WOFF2 URL), `fixedWeight:int|null`, `style:normal|italic`, and `weight:int`. Effective weight respects a fixed-weight face. Do not expose the current internal `file` path. The core owns font-face definitions and deduplication.

`LinkButtonDisplay` supplies resolved `margin_x` (from `gap_x`), `gap` (from `gap_y`), `form`, `shadow_type`, `type`, `default_color`, `default_text_color`, and `shadow_color`, without activation flags. It additionally supplies `background_color:string`, `text_color:string`, and `effective_shadow_color:?string`. A null effective shadow color preserves each shadow style's automatic colors. Fixed manifest colors and active custom colors use the same rendering path. Shared style components use these prepared colors rather than reading `computed_accent_color` or invoking image analysis.

`LegalDisplay` is an array with exactly `type` (`imprint`, `privacy_policy`, `terms_of_service`, `cancellation_policy`), `title:string` (localized), `url:string` (prepared legal page or external URL), `is_external:bool`, and `content_html:string|null`. External documents have `content_html: null`; internal documents contain core-generated/sanitized display HTML, including the server-rendered imprint, or null when no body is available. Core components handle empty-body messages. Order is imprint, privacy, terms, cancellation. No infrastructure configuration, complete Legal model, ownership, or administrative metadata is exposed.

SEO fields, OG image values, raw custom page CSS, `requiresAlpine`, routes, media authorization data, legal models, and preview transport/revisions stay shell-private. The core still renders SEO and sanitized user styles; absence from the theme interface does not remove those functions.

## Core shell and components — signatures

The core owns `html/head/body`, locale, SEO/canonical metadata, base/font styles, effective CSS variables, resource loading, background/QR/legal-sheet behavior, core notices, analytics, and preview/dev-refresh transport. The theme owns the single page root and placement of title/profile, link list, social/support content, optional sticky header, verification badge, and legal footer. Background, QR, and legal-sheet components have core default positions but may be placed once by the theme using the approved includes below. A shared component may carry its own core behavior; themes must not copy it.

Supported include names retain the `pages.components.` prefix, and style includes use `pages.components.style.`. Only the following allowlist is supported. Parameters below are the target explicit interface; the implementation must adapt current partials before claiming conformance. Common `locale` and `isPreview` arguments are passed explicitly, not discovered via request globals. Arrays/objects are the prepared types above.

| Component | Placement / explicit parameters | Responsibility |
| --- | --- | --- |
| `link-button` | Theme, one per link: `link:LinkDisplay`, `isPreview:bool`. | Button markup, thumbnail/favicon variants, sanitized inline CSS, preview hooks, core-owned navigation/click behavior. |
| `link-tile` | Theme for ordinary tile: same parameters. | Tile layout and hooks; no dependency on an `av` prefix. |
| `link-tile-top` | Theme for `is_top` tile: same parameters. | Highlighted tile; preserves core order rather than moving it to the beginning. |
| `social-icons` | Theme once when entries exist: `socialLinks:list<SocialEntry>`, `locale`, `isPreview`. | Core icons, localized labels, safe destinations, preview navigation suppression. |
| `support-button` | Theme once when entries exist: `supportLinks:list<SupportEntry>`, `locale`, `isPreview`. | Accessible support presentation, wallet handling/clipboard, core Alpine behavior. Core provides a no-JS way to reach targets/read wallet values. |
| `donation-icons` | Theme or support component: `style:SupportEntry.platform`. | Pure icon markup; caller supplies meaningful accessible label when not decorative. Core bounds SVGs and avoids repeated-ID collisions. |
| `sticky-header` | Optional theme placement: `page:PageDisplay`, `profileImageUrl:string\|null`, `isPreview`. | Neutral `madlink-sticky-header`, `madlink-sticky-avatar`, `madlink-sticky-name` classes plus `data-preview-sticky-header`. Repeated title/avatar hooks; theme owns visual scroll activation inside its lifecycle, not core slug dispatch. |
| `verified-badge` | Theme alongside title: `verified:bool`, `style:primary\|flower` (default `primary`), `locale`. | Renders only when core-provided `$page->is_verified` is true; accessible status text and collision-safe SVG IDs. Themes must not supply invented verification. |
| `x-legal.footer` | Theme once: `page:PageDisplay`, `legals:list<LegalDisplay>`, `locale`, `isPreview`. | Prepared legal links with no-JS hrefs; optional core sheet enhancement and preview suppression. `page` is a value object, never a route/model lookup capability. |
| `page-background` | Once, theme-selected position or core fallback outside root: `page`, `gradient`, `profileImageUrl`, `backgroundUrl`, `backgroundMimeType`, `isPreview`. | Effective mode/media/fallback, decorative markup and semantic background hooks. Optional safe class parameters retained: `containerClass='custom-bg'`, `gradientClass='bg-gradient'`, `blurredClass=null` (derive from container), `mediaClass=null`, `videoClass=null`; `videoPreload=auto\|metadata\|none` (default `auto`), `alwaysRenderGradient=false`. Placement never creates a second background instance. |
| `qr-code` | Once, theme-selected position or core fallback: `page`, `qrCodeUrl`, `locale`, `isPreview`. | Existing responsive QR modes, core Alpine needs and accessible controls. |
| `legal-sheet` | Once when internal documents exist, theme-selected position or core fallback: `legals:list<LegalDisplay>`, `locale`, `isPreview`. | Uses prepared HTML including imprint; no model `imprint` parameter. Core owns portal/focus/scroll cleanup. |
| `bottom-sheet-css` | Core once when needed; no author parameters. | Shared sheet styles. |
| `style.global-css` | Core once; no author parameters. | Shared resets/base styles and core content primitives. |
| `style.font-faces` | Core once: `fontConfig`. | Deduplicated prepared local font URLs. |
| `style.footer-css` | Core once; no author parameters. | Shared legal footer styles. |
| `style.avatar-breakpoints` | Core once: `avatarBreakpointClass`, `avatarBreakpoints`. | Validated scoped sizing; no output for disabled customization. |
| `style.link-button-css` | Core once for `link_button`: `linkButtonConfig`. | Shared button design settings and prepared effective colors. Themes do not include it again in their CSS file. |

To preserve TV3 placement freedom without duplication, the core first renders the isolated theme fragment. The three optionally placed components (`page-background`, `qr-code`, `legal-sheet`) record their use internally in a per-render core context; the shell supplies only unclaimed default instances. No public registration API or extra theme data is needed. Claims must be scoped to this render, not a singleton/static counter, and a second explicit instance of the same component is a conformance error with a diagnostic. Claims do not override visibility settings or permit hiding configured content. Core-owned style partials remain emitted once by the shell and must not be included again by themes. `preview-banner` is core-only and not in the author allowlist; it is currently commented out in the shell. If enabled later, account for its own Alpine needs. No implicit `showVerified` flag is part of this contract.

Core CSS variables available for theme styling are `--accent-color`, `--font-head`, `--font-body`, `--font-head-weight`, `--font-body-weight`, `--font-head-style`, `--font-body-style`, `--font-head-synthesis`, `--font-body-synthesis`, and, for customizable avatars, `--avatar-border-radius`. Apply the declared avatar class to the actual resizable avatar container/image. Themes may arrange content and style components without changing their semantic hooks or defeating effective user settings.

## Resources, privacy, and presentation safety

Themes MUST obtain page media, QR images, icons, fonts, and theme asset URLs through the documented core values/components. No `storage/` path construction, disk access, token inspection, or bypass of signed/private media URLs is supported. Uploaded media remain subject to D08: public only while referenced by a published page; authorized draft access is separate. Package asset URLs are not a way to publish account media.

Conformant theme PHP/Blade may use conditions, loops, escaping, and pure calculations on supplied display values. It MUST NOT call `app()`, `resolve()`, `env()`, `config()`, `request()`, `auth()`, Eloquent, facades, arbitrary core services, or indirect equivalents. No file/DB/cache/queue/mail/network access, processes, dynamic code execution, application registrations, or cross-request mutable state. Approved core components may internally use core services; those internals are not theme APIs. No additional PHP entry points, providers, controllers, routes, migrations, installation scripts, or bundled executable runtimes belong in a conformant package.

Theme JavaScript is limited to local presentation and interaction. It MUST NOT use fetch/XHR/beacon/WebSocket/EventSource, service workers, extra backend form actions, automatic redirects, dashboard/auth APIs, or parent/opener documents and message channels. Only the core preview bridge communicates with the dashboard. Themes MUST NOT read or write cookies, local/session storage, identifiers, fingerprinting data, or request unnecessary browser permissions. Explicit clipboard interaction remains owned by the existing support component.

Normal user-configured outgoing links, including `mailto:`, are allowed. Core components own click recording and any existing permitted backend interactions; themes MUST NOT duplicate or extend analytics. Preview, local theme refresh, and theme-review execution MUST NOT generate real analytics events. Existing cookieless analytics do not authorize theme-controlled tracking, IP storage, or other telemetry.

All auto-loaded resources MUST be local package resources or resources supplied by the core for this page. No third-party CDN, font service, tracking pixel, embed/iframe, remote import, or disguised/dynamically assembled external resource. Package fonts may be used locally for presentation but MUST NOT register dashboard fields or replace the user's chosen head/body fonts. Theme-owned `data:` URLs, including Base64 images, are prohibited. Core-supplied temporary preview `blob:` URLs are allowed; a theme cannot invent another resource-loading channel.

Inline and file SVG are allowed only without scripts, event attributes, `foreignObject`, or external references. Explicitly constrain SVG width/height and contain icon overflow. Escape user text with normal Blade output; `nl2br(e($page->bio ?? ''))` is allowed for multiline biography. Raw output is restricted to documented core-sanitized CSS/HTML or trusted core-generated markup. Escaped HTML is not automatically safe in CSS/JavaScript contexts. Themes MUST NOT use eval, `Function`, obfuscated executable code, or untrusted HTML injection. Reviewable sources must accompany any minified distribution.

Core functions and user content MUST remain reachable: links in core order, title/bio, social/support entries, legal navigation, configured QR mode, and core notices. Theme CSS MUST NOT hide them or override explicit user design values with blanket `!important`. HTML renders meaningful content without JavaScript; legal links retain working href fallbacks even when a sheet enhances them. Keyboard navigation, visible focus, understandable labels, responsive layouts, and reduced-motion behavior are conformance requirements. Missing legal content remains a warning, not a publication gate.

### Asset delivery — exact boundary

Only regular files below the package's `assets/` tree and the exact package-root preview filenames `thumbnail.jpg`, `thumbnail.png`, `thumbnail.webp`, and `thumbnail.gif` are eligible for asset delivery. Supported types are `.css`, `.js`, `.png`, `.jpg`, `.jpeg`, `.webp`, `.gif`, `.svg`, `.woff2`, `.mp4`, and `.webm`, with matching content/MIME validation and SVG inspection. Manifest `styles` entries are CSS; `scripts` entries are JavaScript. No generic download endpoint may expose manifests, Blade/PHP, license metadata, arbitrary server files, or another package's files through this route.

The core supplies `$themeAssets` as an immutable package-relative path-to-URL map, e.g. `$themeAssets['assets/ornament.svg']`. URLs identify the theme plus package revision/content fingerprint; the declared integer version alone is insufficient. The content represented by an already issued revision URL MUST NOT change in place. Old revisions may become unavailable, but must never resolve silently to another revision's bytes. Query strings alone MUST NOT bypass file/path authorization. Use explicit content types and `nosniff`; do not serve executable HTML from the asset endpoint.

CSS may reference local package assets relative to its own location. Resolution must stay within the same package's `assets/` tree and revision namespace, including nested imports; external origins, encoded traversal, symlink escapes, and fallback to another package are invalid. All referenced CSS/resource files participate in integrity and review, not only manifest-listed entry points. Script modules use the lifecycle specified below; v1 does not provide arbitrary theme module imports or a dependency installation mechanism.

The core loads shared base/font/component styles, then `css.blade.php`, then manifest styles in listed order, then sanitized user stylesheet overrides. `css.blade.php` supplies CSS rules only, without a `<style>` wrapper; the core owns wrapping, escaping boundaries, and security headers. Explicit user choices remain effective even if cascade ordering alone would be insufficient. Theme CSS is removed/replaced on a theme switch, including CSS from imported resources; no accumulation across previews.

Package admission limits from TV6 are initially 10 MiB compressed, 25 MiB extracted, 256 files, and 5 MiB per file. Count actual extracted bytes; reject traversal, absolute paths, symlinks/hardlinks, duplicate normalized paths, and unapproved file types before activation. These are theme package limits, not account media quotas. License/notice text stays private to package inspection rather than being treated as an executable asset. Installer and catalog enforcement is implemented in its assigned later steps, using the same package rules.

## Application compatibility requirements

Every theme MUST declare `madlink_min_version` in its manifest, including built-in, official, community, and local development themes. The value MUST be one complete SemVer minimum, for example `0.1.0`; there is no range or upper bound.

The core MUST NOT load a theme if this requirement is missing, malformed, or greater than the running madlink version. Local development is not an exception to this technical loading requirement.

Every theme MUST explicitly declare `contract_version`, including local development themes. The value MUST be an integer supported by the core; contract v1 uses the integer `1`. Missing, malformed, or unsupported contract versions MUST prevent loading with a diagnostic reason. The core MUST NOT infer a default contract version or silently interpret an unsupported version as v1. The theme's own `theme_version` is distinct from both the contract version and the minimum madlink version.

Missing catalog approval alone MUST NOT prevent an otherwise technically loadable local theme from loading. Application compatibility is a technical requirement, not evidence of contract conformance or catalog verification.

When incompatibility prevents an installed theme from loading, the core MUST preserve page content and theme assignments, expose the reason for repair, and MUST NOT silently substitute another theme.

### Acceptance criteria

- All theme origins, including local development themes, are subject to the same minimum application-version requirement.
- Missing or malformed `madlink_min_version` values prevent loading with a diagnostic reason.
- A running application version below the declared minimum prevents loading.
- A matching application version passes this compatibility check, but does not bypass other loading requirements or establish verification.
- Missing, malformed, or unsupported `contract_version` values prevent loading for every theme origin, including local development themes; there is no implicit v1 fallback.
- An incompatible installed theme retains its page assignments and content without automatic replacement.

## Theme versions and local development refresh

Every theme MUST declare its own positive integer `theme_version`, including local development themes. Missing, string, floating-point, zero or negative values MUST prevent loading with a diagnostic reason. New generated themes start at `1`. This is separate from the minimum application version.

During local theme development, authors MUST NOT be required to change this version when editing theme files. The core MUST NOT automatically rewrite the declared version either. Instead, it MUST detect changes to the manifest, Blade templates and partials, and local assets independently of the declared version and automatically refresh the local development rendering, including an open public page or dashboard preview.

Local development refresh MUST update the effective theme metadata, compiled views, and asset cache identity as needed. It MUST NOT require a manual theme scan, cache clear, worker restart, browser reload, or version bump. A file-content change MUST invalidate the relevant cached representation even when the theme slug, version, and asset path remain unchanged. The exact change-detection mechanism is an implementation detail, not a theme API.

The refresh mechanism belongs to the core's local development tooling, not to theme-owned network calls. It MUST preserve unsaved editor values and use the shared preview and JavaScript lifecycle without duplicate handlers or runtimes. Invalid edits MUST expose validation errors; correcting them MUST allow automatic recovery without changing page assignments or substituting another theme.

The current local implementation polls the cookieless `/theme-development/{slug}` endpoint once per second, starting the next interval after the previous request finishes. Requests omit credentials, bypass caches, and do not produce analytics. The core renders this watcher only in the local environment; the endpoint returns 404 outside that environment. This cadence is an implementation choice, not a contract requirement. Dashboard development proxies must forward both `/theme-development` and `/theme-assets` to the backend.

Published catalog versions remain immutable: changing released package files requires a new theme version and renewed verification. A locally modified copy MUST NOT retain verification for the original package revision merely because its declared version is unchanged. Local development refresh is distinct from marketplace installation and update handling.

### Acceptance criteria

- Every theme origin requires a positive integer `theme_version`; strings and development suffixes are rejected.
- Editing a local theme's manifest, Blade files, CSS, JavaScript, or other assets automatically refreshes the affected development page or preview without changing the declared version or requiring manual maintenance commands or browser reloads.
- Repeated edits to the same asset path use the current content rather than a stale cached version.
- Refresh preserves unsaved editor values and does not duplicate Alpine.js instances, event handlers, observers, or timers.
- An invalid manifest edit is reported, and a subsequent valid edit recovers automatically.
- A local change does not acquire or preserve catalog verification for a different file revision.

## Alpine.js dependency and ownership

Themes that require Alpine.js MUST declare `requires_alpine = true` in their manifest. The field is a boolean and defaults to `false` when omitted.

The core MUST load and initialize a single shared Alpine.js runtime whenever required by the theme or by a rendered core component. Alpine.js activation MUST NOT depend on the theme slug.

A theme declaring `requires_alpine = false`, or omitting the field, MUST NOT disable Alpine.js when a rendered core component requires it. Themes MUST NOT load or initialize a separate Alpine.js runtime.

These requirements apply to both public rendering and preview rendering. Preview updates and theme switches MUST preserve the single-runtime guarantee and MUST NOT introduce duplicate initialization or event handlers.

### Built-in alignment

Aviditas MUST declare `requires_alpine = true`: its hero-darkening and sticky-header scroll interactions require Alpine.js independently of support links, the legal sheet, or the QR code. A copy under a different slug has the same dependency.

The core MUST determine its own Alpine.js requirements from the components rendered in the current context, rather than assuming that the existing support/legal/QR conditions cover every component.

### Acceptance criteria

- Aviditas retains its Alpine.js scroll interactions when support links, the legal sheet, and the QR code are all disabled.
- An equivalent theme under a different slug receives the same Alpine.js runtime when it declares the dependency.
- A theme with `requires_alpine = false` or an omitted field still receives Alpine.js when a rendered core component requires it.
- When neither the theme nor any rendered core component requires Alpine.js, the core does not load the runtime.
- Public rendering, preview rerenders, and theme switches preserve the required interactions without creating duplicate runtimes or event handlers.

## Preview DOM contract — hooks

Public and preview rendering use the same display-data and component interfaces. Preview additionally permits authorized drafts/temporary media and disables real navigation and analytics. Revision numbers, MessagePorts, API deltas, `fast_media`/`fast_theme`, and editor dirty state are core-private transport, not theme inputs. Theme code MUST NOT fetch or save drafts.

Multiplicities below count live DOM, excluding inert template contents unless specified. Existing semantic names are preserved; new names replace styling-selector dispatch. The core MUST never identify link capability, gradient consumers, or avatar behavior by built-in slug or `.av-grid`/`.au-avatar-ring`.

| Hook | Owner / multiplicity | Meaning |
| --- | --- | --- |
| `data-preview-page-id` | Core, one on `html`. | Prepared page identity. |
| `data-preview-managed-head`, `data-preview-managed-body` | Core, one each in preview. | Managed document boundaries, not author mount targets. |
| `data-preview-bridge` | Core, one active bridge in preview. | Core transport survives reconciliation without duplicate subscriptions. |
| `data-preview-root` | Theme, exactly one in public and preview. | Root for theme lifecycle; also bears the required page/slug classes. |
| `data-preview-render` | Optional on root: `full` (default) or `canonical`. | Explicit optimization declaration; see fallback rules below. Not an editor setting. |
| `data-preview-title` | Theme/components, one or more. | Plain-text title leaf; every duplicate representation marked. Badges are siblings, never overwritten children. |
| `data-preview-bio` | Theme, at least one preview slot; public may omit empty bio. | Escaped plain text with preserved newlines, or equivalent core-supported escaped line-break markup. Empty preview slots stay present but hidden. |
| `data-preview-profile-image` | Theme/components, every displayed profile `<img>`; retain an empty hidden slot in preview. | Resolved image source; alternate text follows the current page title. Never leave an empty `src` attribute. |
| `data-preview-profile-wrapper` | Optional, zero or more. | Avatar decoration/container; contains the associated image hook and hides when the image is absent. |
| `data-preview-profile-placeholder` | Optional, zero or more. | Inverse visibility when profile image is absent. |
| `data-preview-sticky-header` | Core sticky-header component, zero or one. | Stable optional header hook; scroll styling belongs to the theme, not the bridge. |
| `data-preview-links` | Theme, exactly one list, retained when empty. | Core display order; no separate desktop/mobile copies of the link list in v1. |
| `data-preview-link-type` | On link list, exactly one. | Literal `link_button` or `link_tile`, matching manifest. Core validates/uses this capability. |
| `data-preview-link-id` | Shared component, one per live link. | Uses `LinkDisplay.key`, including stable draft keys; unique direct link children of the list. |
| `data-preview-link-title` | Shared component, one per link/template. | Plain-text link title leaf. |
| `data-preview-link-variant` | Shared component, one per link/template. | `default` or `top`; `top` only for tiles. Buttons stay `default` even if stored `is_top` is true. |
| `data-preview-link-template="default"` | Theme, one inert `<template>` in preview, outside the live list but inside root. | Contains one root element from the corresponding shared link component, using `$previewTemplateLink`. |
| `data-preview-link-template="top"` | Theme, one extra template for tile previews only. | Uses `link-tile-top`; absent for button themes. |
| `data-preview-link-thumbnail`, `data-preview-link-favicon` | Shared component, zero/one image per live link; hidden slots in patch templates. | Core-owned media and type/position behavior. |
| `data-preview-link-favicon-wrapper`, `data-preview-link-overlay` | Shared component, zero/one each per link. | Optional decorations; visibility follows the respective media. |
| `data-preview-background-slot` | Core background component, exactly one at its chosen/default position. | Persistent background insertion boundary, inside or outside the theme root; independent of theme layout/classes. |
| `data-preview-background-container`, `data-preview-background-media` | Core, zero/one active container and exactly one media element within it. | Effective profile/custom background source and MIME. |
| `data-preview-background-template="image"`, `data-preview-background-template="video"` | Core, one template each in preview. | Background container/media structures; never a theme copy of the media resolver. |
| `data-preview-gradient` | Core/theme, zero or more. | Direct consumers of the unmodified resolved gradient only. Derived output such as Aura's rotated ring must render server-side, not use this hook. |

Themes maintain root/content/list/template hooks. Shared component internals remain core-maintained; theme authors MUST NOT clone their markup or updater logic. A missing mandatory hook is a conformance diagnostic; the core must fall back to rendering rather than guess a CSS selector. All content remains server-rendered and usable without the bridge.

### Fast updates and fallback

The default is full server rendering from the latest authorized draft. `data-preview-render="canonical"` is an explicit conformance promise that title/bio/profile/link changes affect only the documented canonical slots and core link components. Theme-owned JavaScript assets always force full rendering even if this attribute says `canonical`; Alpine directives on canonical text slots also force full rendering. The core does not interpret arbitrary Alpine expressions: a theme with draft-dependent state or derived content outside these slots MUST use `full`. That requirement is part of the author's canonical conformance promise, not a dependency-analysis or security guarantee.

In canonical mode, fast updates are limited to supported title/bio/profile/link fields and core component behavior. Preserve newline rendering, media alt text, null/removal semantics, positions/styles, and tile variants. If the core cannot reproduce the server result exactly, perform a full render. Design/configuration changes (including derived gradients/fonts/colors), legal/social/support changes, arbitrary derived markup, and theme switches always render in v1. No generic gradient-expression evaluator or second client-side business-logic renderer is added. A theme with other dependencies must omit the optimization or declare `full`.

The v1 core currently applies immediate title, bio, and existing link-title text updates to eligible canonical themes, including the three built-ins. All other fields use full rendering. Ordinary edits still schedule an authorized full rendering after 150 ms without another edit; explicit immediate render requests bypass that delay. The server response remains authoritative. Newline-preserving CSS uses plain bio text; normal whitespace uses escaped line-break nodes. Patches and full mounts share generation checks and the disposal/Alpine reinitialization path.

Core-internal patches distinguish missing fields (unchanged), explicit null (clear), and an empty list (remove all). Resolve visibility, stable keys, ordering, URL validation, and media permissions before changing the DOM. Recheck the current revision/render generation immediately before every commit, including scheduled animation-frame callbacks and completed asset imports; stale work must not overwrite newer content. Any mutation of a theme-managed subtree follows disposal/remount rules below, so listeners never refer to discarded nodes.

## Theme JavaScript lifecycle — module API

Every `assets.scripts` entry is a self-contained local ES module exporting the named synchronous function `init`. There is no global registration API, implicit bootstrap, server-side plugin hook, or theme-defined update transport. Additional static/dynamic module imports are outside v1; authors can distribute self-contained modules and list multiple entries. Module-top-level code defines functions/constants only: no DOM mutation, listeners, timers, Alpine startup, or other side effects.

```ts
type ThemeContext = Readonly<{
    root: HTMLElement
    isPreview: boolean
    locale: 'de' | 'en'
}>

export declare function init(context: ThemeContext): () => void
```

The core imports revision-bound modules in manifest order and calls each `init` once per mount. `root` is the live `data-preview-root`; DOM queries must stay within it. Presentation-only window scroll/resize listeners are allowed if disposed. Neither context nor its DOM is a route to parent/dashboard data. A module may read prepared display attributes within its own root, not private bridge payloads.

Each initializer returns a synchronous, idempotent disposer. It removes listeners, disconnects observers, clears timers/animation frames, undoes its transient classes/state, and prevents late callbacks from affecting a later mount. Disposers run in reverse initialization order while the old DOM still exists. An initializer that throws after allocating resources must clean those resources before rethrowing; core cleans already initialized modules and reports failure without hiding server-rendered content. A throwing disposer must not stop core cleanup of the remaining modules.

For initial mount and rerender, the core first prepares/validates the new render and imports/preloads its ordered assets without activating new styles or mutating the live DOM. It registers its own Alpine components before tree initialization. Once preparation completes, it rechecks the render generation and performs one synchronous commit: dispose old theme instances and affected core component lifecycles; destroy affected Alpine trees once; replace managed DOM/styles when needed; call new theme initializers; initialize new Alpine trees through the single shared runtime. No asynchronous asset wait occurs between insertion and tree initialization.

During that commit, the core MUST take exclusive ownership of affected Alpine mutation observation and tree initialization: automatic observers must not initialize inserted nodes before the intended mount or initialize them a second time afterward. Resume observation only after explicit initialization and reconciliation of queued mutation records, including error paths. The initial public bootstrap must follow the same ownership rule rather than race an independent `Alpine.start()`. A superseded preparation must release its staged resources without disposing the current page or inserting stale DOM; only the newest generation may commit. Stylesheet/module failures are diagnosed without activating a partial new mount. Theme initialization failures unwind already initialized modules while leaving meaningful server-rendered content and correctly owned core lifecycles available.

Self-contained Alpine expressions may remain in markup when `requires_alpine` is true. Theme modules must not call `Alpine.start()`, register application-wide stores, or rely on an already-initialized Alpine subtree. Do not combine an Alpine `init()` lifecycle method with a redundant `x-init="init()"`. Core legal/support components own their own Alpine scopes and do not require themes to add a blanket `x-data` wrapper. No replay of arbitrary inline theme `<script>` tags is supported; move reusable effects into the declared modules or self-contained Alpine markup.

Core bridge/runtime assets are not discarded as theme assets. An already initialized Alpine runtime may remain in the document after switching to a theme that does not need it; it must not be loaded or started a second time. On an initial page with no theme/core requirement, no Alpine runtime is loaded. When the core conservatively remounts a theme after a fast patch, the same dispose/init contract applies; there is no author-defined incremental `update()` method in v1.

Local development refresh uses this same lifecycle and the current editor draft, including staged media. It must not rehydrate the editor from saved content and lose pending edits. Development watching/refresh is core tooling enabled only for the local development environment; local installation status alone does not expose a production watcher or bypass authorization.

## Complete local reference example — target contract

This is a complete small local button theme for the v1 loader and renderer. `ThemeContractExampleTest` extracts these exact files, validates the package, renders its public and authorized preview pages, and checks revision-bound module delivery. It has no invented repository or verification claim. For catalog submission, add the real canonical repository URL and obtain review of the exact released revision.

Create the following directory. `LICENSE` is a verbatim copy of the project's [AGPL-3.0-or-later license text](../LICENSE), not the word “AGPL” or a placeholder. The example introduces no third-party assets; additional assets require their own notices. The remaining four files are given in full below.

```text
example-theme/
  theme.toml
  theme.blade.php
  css.blade.php
  assets/
    interaction.js
  LICENSE
```

### theme.toml

```toml
slug = "example-theme"
name = "Example Theme"
preview_gradient = "brand-default"

author = "Example Theme Authors"
license = "AGPL-3.0-or-later"

tags = []
screenshots = []

theme_version = 1
contract_version = 1
madlink_min_version = "0.1.0"

link_type = "link_button"
avatar_customizable = true
avatar_breakpoint_class = "example-theme-avatar"
requires_alpine = false

[default_config]
background = "gradient"
gradient = "brand-default"
qr_code = "toggle"

[default_config.font]
[default_config.font.head]
family = "inter"
weight = 700

[default_config.font.body]
family = "inter"
weight = 600

[default_config.avatar]
border-radius = "50%"

[[default_config.avatar.breakpoints]]
x = 7680
max-width = 168
max-height = 168

[assets]
styles = []
scripts = [ "assets/interaction.js" ]
```

The omitted design values use the documented core fallbacks. `requires_alpine = false` does not suppress Alpine for the QR/support/legal components. The sample's own interaction is ordinary JavaScript, not Alpine.

### theme.blade.php

```blade
<main class="madlink-page madlink-example-theme" data-preview-root data-preview-render="full">
    <div class="example-theme-content">
        <header class="example-theme-profile">
            @if($profileImageUrl !== null || $isPreview)
                <img class="example-theme-avatar" data-preview-profile-image
                    @if($profileImageUrl !== null) src="{{ $profileImageUrl }}" @else hidden @endif
                    alt="{{ $page->title }}" loading="eager">
            @endif

            <div class="example-theme-heading">
                <h1 data-preview-title>{{ $page->title }}</h1>
                @include('pages.components.verified-badge', [
                    'verified' => $page->is_verified,
                    'style' => 'primary',
                    'locale' => $locale,
                ])
            </div>

            @if(($page->bio !== null && $page->bio !== '') || $isPreview)
                <p class="example-theme-bio" data-preview-bio
                    @if($page->bio === null || $page->bio === '') hidden @endif>{{ $page->bio ?? '' }}</p>
            @endif

            @if($page->social_links !== [])
                @include('pages.components.social-icons', [
                    'socialLinks' => $page->social_links,
                    'locale' => $locale,
                    'isPreview' => $isPreview,
                ])
            @endif

            @if($page->support_links !== [])
                @include('pages.components.support-button', [
                    'supportLinks' => $page->support_links,
                    'locale' => $locale,
                    'isPreview' => $isPreview,
                ])
            @endif
        </header>

        <div class="example-theme-links" data-preview-links data-preview-link-type="link_button">
            @foreach($links as $link)
                @include('pages.components.link-button', [
                    'link' => $link,
                    'isPreview' => $isPreview,
                ])
            @endforeach
        </div>

        @if($isPreview)
            <template data-preview-link-template="default">
                @include('pages.components.link-button', [
                    'link' => $previewTemplateLink,
                    'isPreview' => true,
                ])
            </template>
        @endif

        <x-legal.footer :page="$page" :legals="$legals" :locale="$locale" :is-preview="$isPreview" />
    </div>
</main>
```

### css.blade.php

The CSS file contains only rules; the core supplies its `<style>` wrapper and includes the shared button design CSS once, targeting the semantic button-list hook for spacing rather than a built-in list class.

```css
.madlink-example-theme {
    position: relative;
    min-height: 100dvh;
    padding: 32px 16px;
    color: var(--accent-color);
    font-family: var(--font-body);
    font-weight: var(--font-body-weight);
    font-style: var(--font-body-style);
    font-synthesis: var(--font-body-synthesis);
}

.madlink-example-theme .example-theme-content {
    width: min(100%, 640px);
    margin-inline: auto;
}

.madlink-example-theme .example-theme-profile { text-align: center; }
.madlink-example-theme .example-theme-avatar {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1;
    object-fit: cover;
    margin: 0 auto 20px;
    border-radius: var(--avatar-border-radius);
}
.madlink-example-theme [hidden] { display: none; }
.madlink-example-theme .example-theme-heading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.madlink-example-theme h1 {
    margin: 0;
    overflow-wrap: anywhere;
    font-family: var(--font-head);
    font-weight: var(--font-head-weight);
    font-style: var(--font-head-style);
    font-synthesis: var(--font-head-synthesis);
}
.madlink-example-theme .example-theme-bio {
    white-space: pre-line;
    overflow-wrap: anywhere;
}
.madlink-example-theme .example-theme-links { margin-block: 24px; }
.madlink-example-theme :focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 4px;
}
.madlink-example-theme .example-theme-heading > svg {
    width: 24px;
    height: 24px;
    flex-shrink: 0;
}
.madlink-example-theme.example-theme-scrolled .example-theme-heading {
    text-decoration: underline;
    text-underline-offset: 6px;
}
@media (prefers-reduced-motion: reduce) {
    .madlink-example-theme .link-button { transition: none; }
}
```

### assets/interaction.js

```js
export function init({ root }) {
    const update = () => {
        root.classList.toggle('example-theme-scrolled', window.scrollY > 24)
    }

    window.addEventListener('scroll', update, { passive: true })
    update()

    return () => {
        window.removeEventListener('scroll', update)
        root.classList.remove('example-theme-scrolled')
    }
}
```

The effect is decorative, creates no network/storage activity, and leaves all content available with JavaScript disabled. Changing its file content during local development triggers automatic refresh without editing `theme_version`.

For a tile counterpart, use a different slug/prefix, set `link_type` and the list hook to `link_tile`, use `link-tile-top` for `is_top` and `link-tile` otherwise, and add the `top` preview template. Style the semantic tile list and shared tile classes in that package; do not copy Aviditas preview or analytics logic. The generator's actual tile template remains a step-14 deliverable.

## Licensing and operator responsibility

Core, built-ins, and derived generator templates use `AGPL-3.0-or-later` under D04. Theme authors MUST preserve applicable copyright/license notices and satisfy the licenses of reused code and assets. An SPDX label is not proof of ownership or compatibility. Third-party fonts, icons, images, scripts, and styles need their own source/license notices and required license texts.

For independently authored catalog submissions, the proposed admission rule is a valid SPDX license plus review of the actual redistribution, modification, attribution, and compatibility obligations for the submitted combination. This document does not silently relicense independent work, approve every SPDX license, or claim a legal compatibility determination. Final catalog licensing guidance and review of third-party rights remain release requirements under G02/T07/T08.

Proposed operator notice, subject to legal review before publication: “Local and modified themes execute as application code and have not necessarily been reviewed by the madlink project. Install and develop them at your own responsibility. The madlink project does not warrant the safety or fitness of third-party or locally modified themes. This notice does not limit rights or liability that cannot lawfully be excluded.” This is a draft notice, not a claim that a blanket liability exclusion is enforceable.

## Diagnostics, API alignment, and implementation boundaries

Technical loading errors MUST identify the relevant field/file and reason without executing the faulty theme. Invalid themes remain inspectable and repairable; exclude them from assignable choices, not from ownership/quota checks. A published page whose theme is unavailable retains the existing neutral 503 behavior; unpublished or inaccessible pages must not become discoverable through theme diagnostics. No raw server paths, secrets, private account data, or PHP trace belong in public error output.

The existing authenticated `GET /api/v1/themes` continues to return selectable themes using `{ data, message, errors }`. Metadata additions are `contract_version`, `theme_version`, `madlink_min_version`, `requires_alpine`, `static_accent`, and optional `author`/`license`/`repository_url` (serialized as `null` when omitted), alongside the existing `slug`, `name`, `builtin`, `link_type`, `avatar_customizable`, `avatar_breakpoint_class`, `preview_gradient`, and `default_config`. `preview_gradient` preserves the manifest gradient or is `null` in thumbnail mode; `preview_thumbnail` is the resolved boolean mode. `preview_image_url` is the revision-bound local image URL for thumbnail previews and `null` for presets/custom CSS. `builtin` is core-derived. Defaults are validated author inputs, not private filesystem data or arbitrary manifest extras. Do not infer catalog verification from loadability or from these fields.

`GET /api/v1/themes/diagnostics` is restricted to superadmins. It returns both valid and faulty registrations with their revision and loading faults, without filesystem paths or executing the theme to inspect it. Render-time DOM-hook diagnostics are separate from manifest loadability; neither establishes catalog verification. The cookieless `/theme-development/{theme}` polling endpoint exists only in the local environment and is not a production administration or catalog API.

Manifest validation, render-data building, API metadata, editor capabilities, generator output, and later catalog checks MUST consume one contract definition. Preserve current authorization and revision checks for preview/save/reset. DTO preparation may reuse existing media/color/font/legal services, but themes MUST NOT receive those services or Eloquent models. Do not create a parallel rendering/business-logic stack or mutate page data simply to render it. Core-side lazy derived metadata handling remains outside the theme interface and must honor preview's no-write behavior.

Step 13 delivers the render boundary, built-in adaptations, preview/JS lifecycle, manifest/asset foundations, local development refresh, and this guide. Contract fixtures under new slugs are needed here to prove slug independence; they do not imply completion of the step-14 generator. Step 14 creates the generator; step 15 supplies catalog checks and verification; steps 16–17 supply installer/marketplace/update handling and their worker lifecycle. Final integrated acceptance remains step 23. No later-step checkbox is completed by documenting its requirements here.

## Acceptance matrix

All entries below describe required evidence, not tests already passed. Exercise Humilis, Aviditas, Aura, and contract fixtures under new button/tile slugs. Repeat relevant cases in public rendering and authorized preview, DE/EN, and narrow/wide layouts.

| Area | Required cases and expected evidence | Implementation scope |
| --- | --- | --- |
| Identity/schema | Slug mismatch, reserved slug impersonation, invalid slug prefix, duplicate TOML keys, wrong object/list/boolean/integer types, missing required files, unknown catalog fields. Local extras cannot grant capabilities. | 13; generator integration 14, catalog admission 15 |
| Versions | Each origin; missing/malformed three version fields, unsupported contract, below minimum, removed-field rejection, prerelease/build precedence, unchanged local version across edits. | 13; update integration 17 |
| Defaults | Invalid nested fields, every listed enum/boundary, rejected switches in manifests, Core values for switched-off fields on every theme, avatar on/off and empty breakpoints, fixed-weight fonts, gradients and safe colors, user overrides and the standard config; no stored values overwritten by refresh/update. | 13; actual package-update case 17 |
| Data boundary | Foreign-account sentinel data, unauthorized media and storage paths absent; authorized private preview URLs remain usable; no ORM/request/session/container objects or inherited shell data in theme context; no theme-triggered DB queries/writes or media authorization bypass. | 13 |
| Functions | Empty/full content, title/bio escaping, context-appropriate visibility/scheduling, core ordering and UTM handling, button/tile/top tile, social/support, page verification, all QR modes, configured/missing legal texts; default and theme-selected background/QR/legal-sheet positions, duplicate-placement diagnostics, no claim leakage between renders/accounts. | 13 |
| Media/assets | JPEG/PNG/WebP/SVG/GIF/MP4/WebM where supported by the existing field; profile/background/thumbnail removal and fallback; temporary authorized preview assets; CSS/JS/font/SVG package assets; no manifest/Blade/path escape exposure. | 13; archive extraction attacks 16 |
| Preview | Fast patch versus full render equality; no `.av-grid`/`.au-avatar-ring`/built-in-slug dispatch; duplicate title/profile instances; new/deleted/reordered/top links; theme switches; old response cannot replace new state; no real navigation/analytics. | 13 |
| Lifecycle/Alpine | Theme-only, core-only, both, and neither requires Alpine; Aviditas without support/legal/QR; repeated mounts/disposals; delayed/superseded asset preparation and mutation-observer ownership during commit; no duplicate listeners, timers, observers, or runtime; script errors preserve core content. | 13 |
| Local refresh | Manifest/Blade/partial/CSS/JS/image edits, addition/removal of assets, unchanged version/path, dirty editor, invalid-then-corrected files, multiple workers and pages; no manual reload/scan/cache clearing. | 13 |
| Privacy/security | Escaped malicious text/attributes, unsafe CSS/SVG, direct and indirect PHP service/file/DB/process/network calls, dynamic external resources, storage/fingerprinting, parent/auth access and unexpected form actions. Negative fixtures run only in an isolated disposable environment, never in the trusted app process with real data/secrets. | Render boundary and safe negative validation 13; isolated catalog execution pipeline 15 |
| Accessibility | Core content with JS disabled; working legal hrefs; keyboard/focus, narrow layouts, long text, SVG containment, reduced motion, no obstructed content/core notices. | 13; catalog gate 15 |
| Integrity/update | Modified local copy loses verification without stopping local use; old approved catalog revision can remain verified; withdrawn version, offline catalog, incompatible/failed update keeps previous version; updated workers and caches. | 15–17; integrated 23 |

Use targeted SQLite PHPUnit tests, dashboard typecheck/build and public build, plus manual browser acceptance under the project rules. Do not run frontend/dashboard test suites. Existing anchors include `ThemeValidatorTest`, `ThemeRegistryTest`, `ThemesEndpointTest`, `FaultyThemePageTest`, `PagePreviewRenderTest`, `PreviewControllerTest`, `FontConfigTest`, `StaticFontTest`, `CustomGradientTest`, and `PageThemeResetTest`; extend them or add focused backend cases rather than asserting that current tests already prove this contract. Review must cover actual forbidden behavior and isolation, not just a keyword blacklist. Pure documentation changes require document/example checks, not application test runs.

## Source map and integration boundaries

These implementation references explain the core integration; their internals are not additional public theme APIs:

- [Theme validator](../app/Theming/ThemeValidator.php), [registry](../app/Theming/ThemeRegistry.php), and [provider](../app/Theming/ThemeServiceProvider.php): shared schema/version validation, core-derived built-in identity, and local content-revision detection across registry instances.
- [Render data](../app/Services/PageViewDataService.php) and [isolated renderer](../app/Theming/Rendering/ThemeRenderer.php): closed display-data boundary, per-render component ownership, and capability-based Alpine requirements.
- [Public controller](../app/Http/Controllers/PageViewController.php): keep authorization/publication, visibility/schedule filtering, ordering, and UTM preparation in the core.
- [Page frame](../resources/views/pages/show.blade.php), [preview bridge](../resources/js/preview-bridge.js), [theme runtime](../resources/js/theme-runtime.js), [theme components](../resources/views/pages/components), and [built-ins](../themes): shared presentation and lifecycle without built-in selector dispatch.
- [Theme API resource](../app/Http/Resources/ThemeResource.php), [shared design rules](../app/Theming/Manifest/DesignConfigRules.php), [request integration](../app/Http/Requests/Concerns/HasDesignConfigRules.php), [font resolver](../app/Services/FontService.php), [color resolver](../app/Services/ColorService.php), and [gradient presets](../app/Enums/GradientPreset.php): common validation and existing core resolution; computed colors remain private core metadata, never author defaults.
- [Public Vite config](../vite.config.js) already enables Laravel refresh, but that alone does not prove theme asset watching, in-memory registry refresh, or preservation of an unsaved dashboard preview.
- Framework references: [Blade execution and view inheritance](https://laravel.com/docs/13.x/blade), [Octane persistent workers](https://laravel.com/docs/13.x/octane), and [SemVer 2.0.0](https://semver.org/spec/v2.0.0.html).


## Distribution and verification (step 15)

The only regular theme root is `[madlink]/themes/` (container: `/app/themes`, a persistent production volume). Only `.themes-are-stored-here` is tracked by core. `.madlink/` is reserved for locks, staging, installation metadata and the last successful catalog, and excluded from discovery. Blade names use `themes::<slug>.theme`, `themes::<slug>.css` and own `themes::<slug>.partials.*`.

Core reserves aviditas, humilis and aura using the fixed `madLinux7/<slug>-madlink-theme` mapping, independently of Verified. Startup order is mail probe, update search (including catalog refresh and core bootstrap), then migrations and remaining startup steps. Missing packages require a successfully refreshed catalog and use its highest integer version's exact commit. A failed download never falls back to another version. Existing packages are validated without updating or deleting them; invalid files remain in place and abort startup. Complete valid installations can start offline. These themes cannot be uninstalled; updates use the same verified package preparation as installation.

Authors fork `madLinux7/madlink-themes` and edit only their entry in `community.toml`. Each file declares `schema_version = 1`; a theme table contains `name`, canonical public GitHub/Codeberg `repo_url`, and `versions = [{ theme_version = 1, commit = "<full 40-character hash>" }]`. Versions are positive integers, never strings or floats, unique per slug. Highest number is current regardless of ordering. Removed versions cease to be offered and lose Verified; installed files remain. Version numbers must never be reassigned, even after removal. Trusted CI checks all published first-parent mainline states, including removed entries; runtime instances do not traverse Git history. Historical GitLab entries remain readable only to preserve version reservations; new catalog entries and downloads accept GitHub and Codeberg only. Mandatory builtins live in `builtin.toml`, with reserved core slugs and repositories.

Theme repositories contain only manifest, Blade templates, optional assets/partials, README and license evidence. They contain no package tools or workflows. Downloads come directly from the supported host's exact commit archive, with its provider-specific root (GitHub: `repo-commit`, Codeberg: lowercase repo name) and optional Git global commit metadata. GitHub truncated inventories fail closed; Codeberg pagination requires consistent counts and a final complete page (including its nullable empty tree response). Pagination and inventories are bounded. Self-hosted instances are not supported. The strict archive reader rejects path extensions, links, duplicate/unsafe paths and unsupported types. Limits remain 30 MiB compressed, 25 MiB file contents, 5 MiB per file and 256 files. Archive contents must match the full Git blob inventory, including added, missing and modified files. Authors do not maintain checksums. Reference inventories are fetched only by explicit refresh/installation and stored internally.

`themes:refresh-catalog`, authenticated `GET /api/v1/themes/catalog` and superadmin-only `POST /api/v1/themes/catalog/refresh` retain their interfaces. The client resolves `main` once and loads both TOML documents at that revision. It validates them jointly and atomically persists the normalized entries, `source_commit`, inventories and actual successful `checked_at`. Failed catalog fetches retain the last successful stand and timestamp. An unreachable theme commit remains listed with a download error and no invented inventory. Historical status is displayed after refresh failure or 24 hours without success. Read endpoints never perform network requests.

`GET /api/v1/themes` exposes numeric `theme_version` and numeric-or-null `available_theme_version`, plus origin, modification and verification status. The full on-disk file inventory is checked on every status read, including production. Matching older listed versions remain Verified; updates are separate. Removed versions cannot use an installation record to regain Verified. A recovered installation inventory is usable only for the same currently listed repository, integer version and full commit. Page design settings do not participate. Core membership and a copied manifest URL do not themselves grant Verified.

All checking tools and their tests live in the Core's `docker/theme-checker/`. The catalog contains data, README, license, PR template, ownership and a small workflow. Its workflow and image digest are read from the trusted PR base. Candidate documents and commit files are never executed as orchestration scripts. New version/commit entries undergo manifest, source, license, package, PHP/Blade, CSS/JS and isolated rendering checks. Maintainers record source and browser acceptance directly on the PR, tied to the exact source commit and checker artifact; conscious maintainer merge grants human acceptance. No automatic merge or catalog releases. Branch protection requires PRs, successful checks and protected review configuration, and forbids force pushes/deletion. Automated checks are not a general sandbox or a substitute for human approval.

Before PHPUnit, prepare exact official commit archives using `./dex php docker/theme-checker/prepare-official-themes.php <commit-archive-directory>`. The lockfile pins repository, commit and every Git blob. Tests prohibit network requests. Build the checker with `sh docker/theme-checker/build.sh <trusted-core-commit>`; its context is `git archive` of the tested Core commit, with pinned base images and package lockfiles. Run a commit archive using `sh docker/theme-checker/run.sh IMAGE ARCHIVE SLUG THEME_VERSION REPOSITORY SHA256 OUTPUT_DIRECTORY COMMIT`. Execution has no network, credentials or Docker socket, a read-only root and bounded resources.

Before each image or Git push, hand exact commands to the operator. Only after a confirmed image push may the actual registry digest replace the blocking placeholder in `checker-image.txt`. Step 15 stays open until real PR, protection, download and verification acceptance. Installing older versions through management belongs to step 16; applying updates belongs to step 17. Core publication still requires completed release checks and explicit authorization.


## Theme update operations

`THEME_UPDATE_APPLY_MODE` defaults to `manual`; `auto` applies eligible updates immediately after a successful search. Startup searches once. Afterwards the scheduled `themes:check-updates` command searches every hour; there is no separate search-frequency setting. Worker generation refreshes do not start searches.

All update endpoints require an active superadmin:

- `GET /api/v1/themes/updates` reads persisted status and current package candidates without network access.
- `POST /api/v1/themes/updates/search` refreshes the catalog and searches; in `auto` this immediately applies eligible updates.
- `POST /api/v1/themes/updates/apply` accepts `targets`, each containing `slug`, `theme_version`, `catalog_revision` and `fingerprint`.
- `POST /api/v1/themes/updates/{slug}/apply` accepts `theme_version`, `catalog_revision`, `fingerprint` and optional `overwrite_local_changes`.

Manual application refreshes catalog trust and checks the submitted target pin and file snapshot again. Automatic and batch updates skip local modifications and unknown integrity. Explicit single-package confirmation permits overwriting only the observed fingerprint. Installation permissions do not grant update permissions. Results distinguish updated, skipped and failed packages; a batch is atomic per package.

Update state, installation metadata, recovery journals and private backups live under the shared theme volume's `.madlink` directory. Recovery restores the previous package before a commit marker, or finishes cleanup after that marker. Keep this directory with the packages when replacing containers. This protects process interruption; it does not guarantee recovery from filesystem or hardware loss. Updates preserve page assignments, saved design values and media references.

### Linux syscall fault acceptance

The optional process acceptance cases in `ThemeUpdateRecoveryTest` use an external `LD_PRELOAD` shim, scoped to one temporary package root and passed only to the child test process. They interrupt the actual installer after journal, backup, activation, metadata, generation and commit writes, and inject one-shot I/O failures at journal, backup, activation, installed-metadata and commit-marker renames. No production hook or application dependency is added.

On a Linux host with a C compiler and the same architecture as the PHP container, build the test artifact from the repository root, then run the recovery file:

```sh
mkdir -p storage/framework/testing
cc -shared -fPIC -nostdlib -fno-stack-protector \
  -o storage/framework/testing/theme-update-rename-faults.so \
  tests/Fixtures/theme-update-rename-faults.c
./dex php artisan test --compact tests/Feature/Theming/ThemeUpdateRecoveryTest.php
```

The shared library is a generated local test artifact. Without it, these optional Linux cases are explicitly skipped; a skipped run is not fault-acceptance evidence. The ordinary recovery tests still run.
