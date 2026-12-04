# Branding

Brand background and the sources of the images in the project README.

| Path | Content |
| --- | --- |
| `brand_bg.html` | Brand background as CSS: two radial gradients (`#8d173e` top left, `#462040` bottom right) on `#281720`, with diagonal lines every 190 px. |
| `brand_bg.svg` | The same background as a 1080 × 720 SVG. |
| `renders/*.html` | One page per README image. Each places screenshots on the brand background. |
| `renders/render.css` | Styles shared by all render pages: background, fonts, header position, screenshot frames. |
| `renders/screenshots/` | The raw screenshots the render pages use. |
| `renders/render_and_put.py` | Renders the pages and writes the images to `docs/screenshots/`. |

`render.css` holds its own copy of the background from `brand_bg.html`. Change both when the background changes.

## Rendering the README images

```bash
cd docs/branding/renders
./render_and_put.py                # every page
./render_and_put.py public-pages   # one page
```

The script opens each page in headless Chromium, takes a screenshot and converts it to `docs/screenshots/<page name>.webp`. The project README links these files, so a new render replaces the image shown there. The WebP files are build output of the pages; edit the page, not the image.

Requirements: Python 3.10, Chromium 158 and ImageMagick 7.1, or newer.

### Render settings

Each page declares its settings as JSON in an HTML comment. A page without this comment is skipped.

```html
<!--
render: {"width": 1080, "height": 764, "scale": 2, "quality": 90}
-->
```

| Key | Meaning | Default |
| --- | --- | --- |
| `width`, `height` | Window size in CSS px. Must equal the `width` and `height` set on `<body>`; the script stops when they differ. | required |
| `scale` | Device pixel ratio. The image is `width × scale` by `height × scale` pixels. | `2` |
| `quality` | WebP quality. | `90` |

## Page layout

All pages follow the same grid, in CSS px:

- The page is 1080 wide. The height depends on the content.
- The outer margin is 24 on the left, right and bottom.
- The logo (`.mark`, `public/favicon.svg`) sits at 24/24 and is 32 high. The title (`.heading`, Quantico Bold 28 px) starts 12 to its right. `render.css` sets both positions, so the pages carry no header coordinates.
- Content starts at `top: 76px`, 20 below the logo. `dashboard-analytics.html` is the exception: its right column starts at `top: 24px` beside the title.

Fonts and logo load from `public/` through relative paths, so the pages render without a network connection.

### Screenshot frames

Every screenshot sits in a `<figure>` that is positioned with inline `left`, `top`, `width` and `height`.

| Classes | Use |
| --- | --- |
| `mount` | Border, shadow and rounded corners. |
| `page mount` | A phone-width public page. The image fills the frame width and is cut off at the frame's bottom edge. |
| `mount crop`, or `mount` with an inner `<div class="crop">` | A part of a larger screenshot. The inner `<div>` adds padding between frame and screenshot. |

In a `crop` frame the inline style of the `<img>` selects the visible part. With `s` as the display scale and all values in CSS px:

- `width` and `height` are the screenshot's size times `s`.
- `left` and `top` are the negative offset of the visible part times `s`.

Example: `editor-links-dark.png` is 1424 × 816 CSS px and is shown at `s = 0.83`, starting 212 from the left and 90 from the top. That gives `width: 1181.92px; height: 677.28px; left: -175.96px; top: -74.7px`.

## Screenshots

The files in `renders/screenshots/` are lossless PNGs with 2 device pixels per CSS px, taken from the dashboard in dark mode with the English interface.

| File | Size in px | Shows |
| --- | --- | --- |
| `editor-links-dark.png` | 2848 × 1632 | Dashboard window, links section with the live preview. |
| `marketplace-dark.png` | 2848 × 1632 | Dashboard window with the theme marketplace dialog open. |
| `analytics-panel-dark.png` | 1316 × 4196 | The analytics column at its full height. |
| `page-<slug>-<theme>.png` | 780 × 1630 | A public page at 390 CSS px width, taken from the dashboard's phone preview without the device frame. |

The numbers in `analytics-panel-dark.png` are generated demo data. Keep it that way when replacing the file: the project README must not show figures of a real page.

To replace a screenshot, save the new capture under the same name and with the same pixel size, then render again. A capture with a different size also needs new `width`, `height`, `left` and `top` values on its `<img>`.

## Adding an image

1. Put the screenshots into `renders/screenshots/`.
2. Copy an existing page to `renders/<name>.html`. Set the title, the body size and the same size in the render settings.
3. Place the screenshots in `<figure>` frames.
4. Run `./render_and_put.py <name>`. The image is written to `docs/screenshots/<name>.webp`.
5. Reference the image where it is used.
