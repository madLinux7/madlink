# Deploying madlink

This guide takes a Linux server to a running madlink instance. Read this page
first. It ends by sending you to one of two start guides and then to the
[operations guide](operations.md).

## How madlink runs

madlink runs as one Compose service named `app`. The container holds the web
server (FrankenPHP), the PHP application and the task scheduler. The default
database is a SQLite file, so there is no database server to install.

Compose pulls the prebuilt image from `ghcr.io/madlinux7/madlink`. Two Docker
volumes keep everything that must survive a new container:

| Volume | Path in the container | Contents |
| --- | --- | --- |
| `madlink_data` | `/data` | SQLite database, uploads, private files, GeoIP database |
| `madlink_themes` | `/app/themes` | Installed themes |

The app is never exposed to the internet directly. It listens on
`127.0.0.1:8081` on the host, and a reverse proxy in front of it handles TLS.
You choose the proxy by choosing a mode:

| Mode | Reverse proxy | Choose it when |
| --- | --- | --- |
| [Host Nginx](host-nginx.md) | The Nginx that already runs on the host | The server hosts other sites on ports 80 and 443. |
| [Standalone](host-standalone.md) | Caddy, started by Compose | madlink is the only web service on the server. |

Both modes use the same `docker-compose.yml` and the same `.env` file. The line
`COMPOSE_PROFILES=standalone` in `.env` selects the standalone mode; without it
Compose starts only the app.

## Requirements

- A Linux server with Docker Engine and the Docker Compose plugin, version
  2.24 or newer.
- A domain whose DNS record points to the server.
- Outbound HTTPS access. Compose pulls the image from `ghcr.io`, and the first
  start downloads the three core themes from GitHub and a GeoIP database.
- Room for the app container, which may use up to 1 GB of memory and 2 CPU
  cores.
- Optional: an SMTP account, if madlink should send email.

## Get the files

The guided install does every step of this page and the start guides for you.
Download the installer, then run it:

```bash
curl -fsSLO https://raw.githubusercontent.com/madLinux7/madlink/v0.1/install.sh && sudo bash install.sh
```

It installs to `/opt/madlink`; set `MADLINK_DIR` to choose another directory.

To install by hand, fetch the Compose file and the configuration template into
a new directory:

```bash
mkdir madlink && cd madlink
curl -fLO https://raw.githubusercontent.com/madLinux7/madlink/v0.1/docker-compose.yml
curl -fL -o .env https://raw.githubusercontent.com/madLinux7/madlink/v0.1/.env.production.example
```

Run every command in these guides from this directory.

To build the image from source instead, clone the repository, run
`cp .env.production.example .env` and continue with the next section. In the
clone `docker-compose.override.yml` makes Compose build, so the start commands
need `--build`.

## Configure `.env`

The file must exist before the first start. Compose reads it and mounts it
into the container. Never commit it; it contains secrets.

### Required values

| Variable | Value |
| --- | --- |
| `APP_URL` | The canonical address, for example `https://links.example.com`. |
| `SANCTUM_STATEFUL_DOMAINS` | Host names the dashboard is opened on, comma-separated and without `https://`. |
| `PASSKEYS_ALLOWED_ORIGINS` | Origins allowed for passkey sign-in, with `https://`. Normally the same as `APP_URL`. |
| `TIMEZONE` | Time zone for scheduled tasks, for example `Europe/Berlin`. |
| `COMPOSE_PROFILES` | `standalone` starts Caddy. Delete the line for host Nginx. |
| `CADDY_EMAIL` | Standalone mode only: an address you read, for certificate notices. |

### The application key

Leave `APP_KEY` out. On the first start the container generates a key and
appends it to `.env`, so the file must stay writable.

Keep that key. It encrypts sessions and two-factor secrets, and a backup of the
data is only complete together with the `.env` that holds it.

### Optional values

- **Mail** (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
  `MAIL_FROM_ADDRESS`): madlink tests the SMTP connection on every start.
  Without working mail, password reset by email and email invitations stay
  unavailable.
- **`APP_LOCALE`**: the default language, `en` or `de`.
- **`PORTS`**: the host port of the app, if `8081` is taken. Use the same port
  wherever these guides say `8081`.
- **`MADLINK_PHP_UPLOAD_MAX_FILESIZE`** and **`MADLINK_PHP_POST_MAX_SIZE`**:
  PHP's upload limits, `64M` and `65M` by default. The media size limit in the
  dashboard (50 MiB by default) cannot exceed them. Independently of the file
  size, madlink refuses images with more than 120 megapixels, because decoding
  them can take several hundred megabytes of memory.
- **`GEOIP_PROVIDER`**: `dbip` needs no account. `maxmind` also needs
  `MAXMIND_LICENSE_KEY`.
- **`DASHBOARD_URL`**: serves the dashboard on its own host instead of
  `<APP_URL>/dashboard`, for example `https://dashboard.example.com` without a
  trailing slash. That host needs its own DNS record. In standalone mode Caddy
  obtains its certificate; behind host Nginx it needs its own certificate and
  proxy entry pointing to the same app.
- **Account quotas** (`MADLINK_DEFAULT_MAX_PAGES`, `MADLINK_DEFAULT_MAX_LINKS`,
  `MADLINK_DEFAULT_MAX_EMPLOYEES`): the limits of every account that has none
  of its own, by default 3 pages, 100 links and 3 employees.
- **`MADLINK_DEFAULT_STORAGE_LIMIT_BYTES`**: the storage limit of such an
  account in bytes, `524288000` (500 MiB) by default. The superadmin can set
  other limits per account in the dashboard.
- **`THEME_UPDATE_APPLY_MODE`**: `manual`, the default, lets the superadmin
  apply theme updates in the dashboard. `auto` applies them right after each
  search.
- **`MADLINK_VARIANT`**: set to `-scraper` to offer link import from Linktree
  and Beacons in the dashboard. Compose then pulls the larger image that
  contains Chromium, which renders those profiles. After a change run
  `docker compose up -d`. Without it the image has no browser and the
  dashboard hides the import. In a clone that builds from source,
  `FEATURE_SCRAPER=true` does the same.
- **`MADLINK_VERSION`**: keeps the instance on one release, for example `0.1`.
  Without it Compose pulls the newest release.

### Changing values later

The container reads `.env` when it is created. After a change, run
`docker compose up -d` so Compose recreates it. A plain restart keeps the old
values.

## Start madlink

Follow the guide for your mode. Each one starts the app, puts the proxy in
front of it and ends with a check of the public address:

- [Deploy behind host Nginx](host-nginx.md)
- [Deploy standalone with Caddy](host-standalone.md)

## Create the first account

Open `https://<your-domain>/dashboard` **as soon as the public address answers**.
A fresh instance shows the setup dialog, and the account you create there
becomes the **superadmin**.

**DO THIS RIGHT AWAY!**

Until setup is finished, anyone who reaches the address can
create that account!

## Next steps

Set up backups before the instance holds real data. The
[operations guide](operations.md) covers backups, restores, upgrades, logs and
the tasks madlink runs on its own.
