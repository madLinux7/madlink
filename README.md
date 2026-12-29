<p align="center">
  <img src="docs/branding/madlink_logo_bordered_stripped.svg" width="100">
</p>

**madLink is a self-hosted, privacy-first link-in-bio platform with no subscriptions or tracking cookies.**

It enables solo artists, small and medium-sized businesses, marketing agencies — which manage artists under contract — to quickly create high-quality public pages that bundles all of an entities' channels, offerings, and donation options.

Content is managed using a user-friendly editor with a live preview and gives you visitor statistics that set no cookies and store no IP addresses.

🇪🇺 Made by and for EU-based people with features in mind to help you navigate the bureaucratic maze 🇪🇺

![The madLink page editor with its live preview](docs/screenshots/dashboard-editor.webp)
<p align="center"><em>Highly polished page editor with live preview · <a href="#features">Features</a></em></p>

![The analytics section with views, clicks, referrers and countries](docs/screenshots/dashboard-analytics.webp)
<p align="center"><em>Get useful insights without tracking your users accross the internet · <a href="#privacy">Privacy</a></em></p>

![Three madLink pages in the Humilis, Aviditas and Aura themes](docs/screenshots/public-pages.webp)
<p align="center"><em>Easily build accessible public pages with three stock themes included · <a href="#themes">Themes</a></em></p>

![The theme marketplace with the three core themes](docs/screenshots/theme-marketplace.webp)
<p align="center"><em>A place for themes without creative boundaries (community submissions welcome - proper guides coming soon!) · <a href="#themes">Themes</a></em></p>

## Status

Right now, a single person maintains the project.
Reports and questions are welcome, but there is no guaranteed response time.

Known limits of this release:

- **Database:** SQLite is the tested database. madLink can also connect to
  PostgreSQL, but this release was not tested with it and the guides do not
  cover it.
- **Installation:** Docker Compose on a Linux server is the only supported way
  to install. The image comes prebuilt from `ghcr.io/madlinux7/madLink` for
  amd64 and arm64.
- **API:** The REST API has no reference yet. Until there is one, it can change
  with every release.
- **Themes:** A theme is application code and runs without a sandbox. Read
  [Themes](#themes) before you install one.
- **Legal texts:** The generated imprint and privacy policy are drafting aids,
  not legal advice.

## Features

- 🔗 **Pages and links:** Each page has a profile and links shown as buttons or
  tiles. You reorder links by drag and drop, give them thumbnails and can show
  or hide them by date.
- 🎨 **Design:** Installable themes, backgrounds as gradient, image, GIF or video,
  locally served fonts, accent colors and custom CSS. The editor shows a live
  preview.
- ✨ **Page extras:** Support and donation options, QR code on desktop screen dimensions, a title and SEO properties.
- 📊 **Analytics:** Page views, link clicks, referring hosts, countries and UTM
  parameters - all without cookies.
- 👥 **Accounts and teams:** A superadmin, account owners and their employees.
  Owners grant employees access per page and per area. Quotas limit pages,
  links, storage and employees per account.
- 🔐 **Sign-in security:** Two-factor codes (TOTP) with recovery codes, passkeys
  and a security audit log.
- 🖼️ **Media library:** One library per account. It shows where each file is used,
  how much storage the account takes and which files are unused.
- ⚖️ **Legal pages:** Imprint, privacy policy, terms and cancellation policy for
  your pages. madLink can generate the imprint and the privacy policy from your
  details ([see legal duties disclaimer below](#privacy))
- 🌐 **Languages:** Dashboard and public pages in English and German.
- 🔌 **REST API:** The dashboard is one client of the REST API under `/api/v1`,
  which covers every feature. API tokens open it to your own scripts.
- 🤖 **AI assistants:** A built-in MCP server lets assistants such as Claude Code
  work on your pages ([connect an assistant](#connect-an-ai-assistant)).
- 📥 **Link import:** Optional import of existing links from Linktree and Beacons
  profiles (experimental; you must explicitly pull the _latest-scraper_ image).

## Privacy

Privacy-first describes what the software does on its own. The statements
below apply to an unmodified installation that follows the
[deployment guide](docs/deployment/README.md).

What a visitor of a public page gets:

- **No cookies.** Public pages, legal pages, media and the analytics requests
  never start a session and never set a cookie.
- **No stored IP address.** The server uses the address once to look up the
  country in a local GeoIP database and then discards it.
- **No third-party requests.** Fonts, scripts and images come from the instance
  itself. A Content Security Policy keeps the browser from loading anything
  from another origin.
- **Statistics without a visitor ID.** A page view records the page, the time,
  the referring host, the country and UTM parameters. A link click records the
  link, the time and UTM parameters.
- **Short-lived raw data.** Every night madLink merges these events into daily
  totals and deletes them. The totals are deleted after 400 days by default.

What this does not cover:

- **The dashboard uses cookies.** It is a signed-in area with a session cookie
  and a CSRF cookie. It keeps display preferences in localStorage, and sign-in
  rate limiting works with a keyed hash of the client address. A generated
  privacy policy assigned to the instance describes this processing at
  `/data-privacy`, and the sign-in pages link to it.
- **Campaign values are stored as written.** UTM parameters land in the
  statistics exactly as they appear in the link. Do not put anything into a
  campaign link that identifies an individual person, such as a name or an
  email address.
- **Consent mode stores a choice.** With the optional strict EU mode, a public
  page asks before it processes UTM parameters and keeps the answer in the
  visitor's localStorage.
- **The server contacts other services.** It calls Google's favicon service
  with the host name of a link, the GeoIP provider, GitHub or Codeberg for
  themes, your mail server and sites you import content from. No visitor data
  is sent.
- **You configure the logs outside the app.** The app and the bundled Caddy
  keep no access log. A proxy of your own needs the settings from the
  [Nginx guide](docs/deployment/host-nginx.md#logging).

> [!WARNING]
> **Legal duties stay with you.** You remain responsible for the imprint, the
> privacy policy, the agreements with your providers and the links your pages
> point to. madLink checks none of them.

## Install

madLink runs as one Docker Compose service with a SQLite database. A reverse
proxy in front of it handles TLS, and you pick one of two modes:

| Mode | Reverse proxy | Choose it when |
| --- | --- | --- |
| [Standalone](docs/deployment/host-standalone.md) | Caddy, started by Compose | madLink is the only web service on the server. |
| [Host Nginx](docs/deployment/host-nginx.md) | The Nginx that already runs on the host | The server hosts other sites on ports 80 and 443. |

You need:

- A Linux server with Docker Engine and the Docker Compose plugin, version
  2.24 or newer. The guided install offers to set up Docker.
- A domain whose DNS record points to the server.
- Outbound HTTPS access to `ghcr.io` for the image, and to GitHub for the core
  themes and the GeoIP database.
- Room for the app container, which may use up to 1 GB of memory and 2 CPU
  cores.
- Optional: an SMTP account for password reset and invitations by email.

There are three ways to install. All of them leave a directory with
`docker-compose.yml` and `.env`, and the commands for starting, stopping and
upgrading are the same afterwards.

### Guided

Download the installer, then run it. It asks for your domain and the other
values and starts madLink in `/opt/madLink`:

```bash
curl -fsSLO https://raw.githubusercontent.com/madLinux7/madLink/v0.1/install.sh && sudo bash install.sh
```

### By hand

1. Fetch the Compose file and the configuration template:

   ```bash
   mkdir madLink && cd madLink
   curl -fLO https://raw.githubusercontent.com/madLinux7/madLink/v0.1/docker-compose.yml
   curl -fL -o .env https://raw.githubusercontent.com/madLinux7/madLink/v0.1/.env.production.example
   ```

2. Set your domain and the other required values in `.env`. The
   [deployment guide](docs/deployment/README.md#configure-env) explains each
   one. The line `COMPOSE_PROFILES=standalone` selects the standalone mode;
   delete it for host Nginx.
3. Start madLink with the guide for your mode. Each guide ends with a check of
   the public address.

### From the repository

Clone the repository and build the image from source, for example to run your
own changes or to build the GeoIP database into the image with your
`MAXMIND_LICENSE_KEY`:

```bash
git clone https://github.com/madLinux7/madLink.git
cd madLink
cp .env.production.example .env
# Set the required values in .env
docker compose up -d --build
```

`docker-compose.override.yml` exists only in the repository and tells Compose
to build. Set `FEATURE_SCRAPER=true` in `.env` to build with link import.

### Create the first account

Open `https://<your-domain>/dashboard` right away and create the first
account. It becomes the superadmin.

Do not delay this step. Until setup is finished, anyone who reaches the
address can create that account.

## Upgrade

Pull the newest image and recreate the containers, or run `sudo bash install.sh` again for the guided upgrade (add `MADLINK_DIR=<directory>` after `sudo` when madLink is not in `/opt/madLink`):

```bash
docker compose pull && docker compose up -d
```

In a clone of the repository, run `git pull && docker compose up -d --build`
instead. The container applies new database migrations when it starts.

## Connect an AI assistant

madLink has an MCP server at `https://<your-domain>/api/mcp`. If the dashboard
has its own domain, the address uses that domain. The MCP server is off until a
superadmin switches it on under **Global settings → madLink Features**. An
assistant signs in with an API token:

1. Open **Settings → API tokens** in the dashboard and choose **New token**.
2. Set a name, how long the token is valid and what it may do. A token never
   does more than your account may do. Deleting pages, managing employees and
   managing the instance stay off until you tick them.
3. Copy the token. madLink shows it only once, together with the finished
   command for Claude Code and a JSON configuration for other assistants.

The command for Claude Code looks like this:

```bash
claude mcp add --transport http --scope user madlink https://<your-domain>/api/mcp --header "Authorization: Bearer <your-token>"
```

The same token works for the REST API under `/api/v1`, with the same rights, also
while the MCP server is off.

Before you give an assistant access:

- **An assistant can be misled by text it reads.** Statistics contain values
  that visitors choose, such as campaign parameters and referring hosts, and
  link titles come from other websites. madLink marks such text as untrusted,
  but it cannot make an assistant ignore instructions hidden in it. Give a token
  only the rights the task needs, and confirm deletions yourself.
- **The REST API can change with every release** until an API reference is
  published. Check your scripts after an upgrade. The assistant loads the
  current list of actions when it connects.

## Backup & Restore

The [operations guide](docs/deployment/operations.md) has the exact commands for backup, restore, upgrade and rollback.

## Themes

A theme defines how a public page looks. On its first start madLink installs
three core themes: Humilis, Aviditas and Aura. They are published in their own
repositories and receive updates independently of the app.

The marketplace in the dashboard offers the themes of the official catalog,
[madLinux7/madLink-themes](https://github.com/madLinux7/madLink-themes). The
dashboard installs themes from this catalog only.

The superadmin installs and uninstalls themes and can grant either right to
account owners. An installed theme is available to every account on the
instance.

### Trust

A theme is application code. It runs with the rights of the app and is not
sandboxed, so install only themes you trust.

A catalog theme passes automated checks and a maintainer review before it is
listed.

The ![Verified badge](public/assets/verified_badge_primary.svg) verified badge means that the installed files match the reviewed
commit.

### Updates

madLink looks for theme updates on every start and once an hour. By default
the superadmin applies them in the dashboard. With
`THEME_UPDATE_APPLY_MODE=auto` madLink applies them right after the search.

Automatic updates skip a theme whose files were changed locally.

### Write your own

The [theme contract](docs/theme-contract.md) specifies what a theme consists
of and what it may use. In the development container,
`php artisan themes:create` generates a working theme from a core theme.

To offer your theme to other instances, open a pull request against the catalog repository.

## Support and security

- **Questions and bugs:** Open an issue in the
  [issue tracker](https://github.com/madLinux7/madLink/issues).
- **Security vulnerabilities:** Report them privately through
  [GitHub's vulnerability form](https://github.com/madLinux7/madLink/security/advisories/new).
  Do not open a public issue for them.
- **Feedback:** Write to [feedback@madl.ink](mailto:feedback@madl.ink).
- **Other inquiries:** Write to [inquiry@madl.ink](mailto:inquiry@madl.ink).

### Commissioned work

Other inquiries include commissioned work: That is an extension you order and
pay for, which is then published as open source in the madLink project, possibly as an add-on module.

## FAQ

### Is this vibe-coded?

Short answer: No.

Long answer: I feel like everyone has their own definition of vibe coding. If in your POV, vibe coding starts solely with the use of AI for coding, i guess call this vibe-coded slop. Fact is, I plan every feature from the ground up using my own 🧠 and mostly the [Compound Engineering](https://github.com/EveryInc/compound-engineering-plugin) toolchain to get things done faster (also I work as a software engineer for many years). I encourage anyone who takes AI coding seriously to do the same (and use a frontier model on high+ effort for pre-ce-work steps)!

### Can I contribute with PRs?

If you know what you're doing, sure!

... meaning? Well, read the [section above](#is-this-vibe-coded). I don't want to gatekeep anyone, but need ensure some kind of code quality.

[CONTRIBUTING.md](CONTRIBUTING.md) covers the development setup, the rules a change follows and what a pull request needs.

Please make sure to harden your code - for instance using [Cloudflare's security audit skill](https://github.com/cloudflare/security-audit-skill) - as I will pentest every version that contains outside contributions.

## License

madLink, its built-in themes and derived theme templates are licensed under
[AGPL-3.0-or-later](LICENSE).

Third-party libraries and assets retain their own licenses; the versioned
catalog and original notices are shipped in `resources/licenses/`.

Operators distributing madLink or running modified network versions must
provide Corresponding Source as required by the AGPL, including their
modifications and build files.

This repository link alone does not establish the exact source of a deployed
installation.
