# Security Flexing 💪

## SVG uploads behind four barriers

An SVG is a program as much as a picture: it can carry scripts, event handlers, links to other servers and references to files next to it. madLink accepts SVG as background and link thumbnail anyway, and does not rely on a single filter to make that safe.

**Already implemented:** An uploaded SVG passes four independent barriers. Each one holds even if the one before it lets something through.

### 1. The file's content decides what it is

A streaming XML parser reads the root element. Only a file whose root is `svg` in the SVG namespace counts as an SVG; the guessed MIME type and the file name do not. The parser is opened without entity substitution and without DTD loading, so this check itself expands no entity and fetches no external DTD.

Before the sanitizer starts, three limits apply: 1 MiB of input, 64 levels of nesting and well-formed XML. The nesting limit exists because the sanitizer's output grows with the square of the nesting depth.

### 2. A sanitizer the application cannot replace

[svg-hush](https://github.com/cloudflare/svg-hush) rewrites the file against an allowlist. Scripts, event handlers and references to other origins do not survive; the tests check this on a fixture that carries all three.

svg-hush publishes no binaries, so the image build compiles a pinned version from source in its own stage. The Rust toolchain stays in that stage. The runtime image receives one static file of 1.2 MB at `/usr/local/bin/svg-hush`, owned by root. The application runs as an unprivileged user and cannot write to that file or its directory, and the path is fixed in the configuration with no environment variable to redirect it.

The sanitizer runs as a separate process with a time limit of five seconds, and its output may not exceed 2 MiB. A file it rejects or cannot finish in time is refused with a validation error. A sanitizer that cannot be started is a logged server error, never a silent pass-through of the upload. Only the sanitizer ever reads the uploaded file; everything stored or rendered afterwards comes from its output.

### 3. The renderer sees one file

Some slots need pixels: a crop source, the share image for link previews and the accent color derived from a background. These are rendered with libvips and librsvg, and librsvg resolves a relative image reference against the directory of the file it reads. Stored media of all accounts lie in shared directories, so an SVG with `<image href="neighbour.png">` could otherwise pull another account's image into its own render.

Every render therefore reads a copy that is the only file in a fresh directory with mode `0700`, which is removed afterwards, also when the caller fails. The same five-second limit applies to each render. A test places a red image next to the upload in three directories and asserts that the rendered pixel stays white.

### 4. The browser treats the file as inert

A sanitized SVG still contains inline styles and same-origin URLs. Every route that delivers one, the public media route and both authenticated file routes as well as staged uploads, sends it with

```
Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox
```

Opened directly in a tab, the file gets an opaque origin, runs no script and loads nothing from the network. A script that passed the sanitizer would not run, and the file could not reach the dashboard's session.

### Where SVG is not accepted

- The profile image takes a square crop. An SVG reaches it only as a crop source rendered to a PNG.
- The share image is converted to WebP, because link previews do not render SVG.
- A file fetched from a remote URL is never accepted as SVG.

References: [SvgSanitizer](../../app/Services/SvgSanitizer.php), [ImageProcessingService](../../app/Services/ImageProcessingService.php), [MediaValidationService](../../app/Services/MediaValidationService.php), [UploadMediaType](../../app/Enums/UploadMediaType.php), [Dockerfile](../../docker/Dockerfile), [limits](../../config/madlink.php), [sanitizer tests](../../tests/Unit/SvgSanitizerTest.php), [upload tests](../../tests/Feature/UnifiedMediaProcessingTest.php).
