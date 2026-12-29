# Changelog

## v0.2

v0.2 elevates madLink to a new level of professionalism.

Inconspicuous but critical exploits are fixed and features nobody should miss in a modern web application are introduced ~

(also, of course - as we live in the era of AI - we got a MCP server!)

### BREAKING CHANGES - Before you upgrade!

- **Rename pages that use a legal address.** `imprint`, `impressum`, `data-privacy`, `datenschutz`, `tos`, `agb`, `cancellation-policy` and `widerruf` are now reserved. madLink v0.2 does not start while a page uses one of them.

### Added

- ⭐ Imprint and privacy policy for the whole instance, at `/imprint` and `/data-privacy`. The sign-in pages and the About page link to them. A new permission controls who may assign and edit them.
- ⭐ SVG uploads. Every SVG is sanitized on the server and can be up to 1 MiB. Link thumbnails and backgrounds stay SVG; profile and share images are converted to WebP.
  - Roadmap: [Support SVG uploads](https://roadmap.madl.ink/posts/22)
- ⭐ Upload by drag and drop: drop a file on the profile image, share image, background or thumbnail of the open link, or in the media dialog.
  - Roadmap: [Drag-and-drop media upload](https://roadmap.madl.ink/posts/23)
- A click on the profile image in the live preview opens its settings.
  - Roadmap: [Click the avatar in the live preview to open its settings](https://roadmap.madl.ink/posts/21)
- A notice in the legal settings that states who is responsible for legal texts and link destinations.
  - Roadmap: [Tell page owners they are responsible for their links](https://roadmap.madl.ink/posts/30)
- ⭐ MCP server for AI assistants at `/api/mcp`: Build and edit pages, links, designs, images and legal texts, read statistics, and manage employees and the instance if you allow it. The README explains [how to connect one](README.md#connect-an-ai-assistant).
- ⭐ API tokens for the MCP server and the REST API, on the new dashboard page "API tokens". Each token has a lifetime and either your permissions or a selection of them. The security audit log records when a token is created, gets more permissions and is revoked.
- One REST endpoint for every image of a page, `/api/v1/pages/{page}/images/{slot}`. It accepts a file, a web address or a file from the media library.

### Changed

- Custom CSS of a link is limited to 2,000 characters, down from 10,000
- Legal texts name only the pages you can reach. Other pages that use a text appear as a number.
- Saving an employee's permissions is refused with a notice if someone else has changed them in the meantime. The dashboard also says when an employee was disabled because the last right was withdrawn.
- `MADLINK_DOMAIN` is no longer needed. The bundled Caddy now takes the domain from `APP_URL`.
  - Roadmap: [Derive MADLINK_DOMAIN from APP_URL](https://roadmap.madl.ink/posts/1)
- Public pages load with less work on the server. Custom CSS is sanitized when it is saved instead of on every view, and simultaneous visits no longer wait for each other to read the theme.
- The two-factor code is entered in six boxes, and a pasted code fills all of them. The sign-in page has a separate field for recovery codes.
  - Roadmap: [Segmented code input for two-factor login](https://roadmap.madl.ink/posts/20)
- Sign-in errors appear in the language of the dashboard. Before, several were always in English.
- Custom CSS that the server rejects is marked at its field, and the live preview keeps the last working version.
  - Roadmap: [Show custom CSS errors at the field instead of blocking the preview](https://roadmap.madl.ink/posts/13)
- Crypto addresses on the support page are checked for typing errors when you save, and the dashboard marks a wrong one. Pages keep showing addresses that were saved before.
- "Top referrers" no longer lists the instance's own addresses.
  - Roadmap: [Exclude the instance's own hosts from top referrers](https://roadmap.madl.ink/posts/29)
- The consent dialog for campaign parameters says that the page sets no cookies and that the choice is stored in the browser.
- Without strict EU mode, the generated privacy policy names Art. 6(1)(f) GDPR as the legal basis for campaign statistics.
- New logo and favicon.
- For theme authors: `$backgroundMimeType` can now be `image/svg+xml`.

### Fixed

- Saving a shorter list of avatar breakpoints no longer keeps entries of the old list.
- Cancelling a passkey sign-in is no longer reported as a failed sign-in.
- A file dropped beside an upload field no longer opens in the browser in place of the dashboard.

### Security

- Employees of a disabled account owner can no longer sign in, use open sessions or reset their password. Enabling the owner restores their access.
- Images with more than 120 megapixels are refused, because a small file could take gigabytes of memory to decode.
- A failed link import no longer shows internal error output to the user.

### For contributors

There is now an official contribution guide!

- [CONTRIBUTING.md](CONTRIBUTING.md) covers the development setup, the checks and the pull request rules. `CODING_STANDARDS.md` and `REVIEW.md` hold the code and review rules.
- `./dex` runs PHP, Artisan and Composer commands in the development container.
- Every pull request runs the linter, the builds and the tests.
