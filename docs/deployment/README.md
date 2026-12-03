# Deploying madlink

This guide takes a Linux server to a running madlink instance. Read this page
first. It ends by sending you to one of two start guides and then to the
[operations guide](operations.md).

## How madlink runs

madlink runs as one Compose service named `app`. The container holds the web
server (FrankenPHP), the PHP application and the task scheduler. The default
database is a SQLite file, so there is no database server to install.

Compose builds the image on the server from your checkout. Two Docker volumes
keep everything that must survive a rebuild:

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

Both modes use the same `docker-compose.yml` and the same `.env` file.

## Requirements

- A Linux server with Docker Engine and the Docker Compose plugin, version
  2.24 or newer.
- Git, to fetch the release.
- A domain whose DNS record points to the server.
- Outbound HTTPS access. The build downloads packages, and the first start
  downloads the three core themes from GitHub and a GeoIP database.
- Room for the app container, which may use up to 1 GB of memory and 2 CPU
  cores.
- Optional: an SMTP account, if madlink should send email.

## Get the release

Clone the repository and check out the release tag you want to run:

```bash
git clone https://github.com/madLinux7/madlink.git
cd madlink
git checkout <release-tag>
```

Run every command in these guides from this directory.

## Configure `.env`

Create the configuration file from the production template:

```bash
cp .env.production.example .env
```

The file must exist before the first start. Compose reads it and mounts it
into the container. Never commit it; it contains secrets.

### Required values

| Variable | Value |
| --- | --- |
| `APP_URL` | The canonical address, for example `https://links.example.com`. |
| `SANCTUM_STATEFUL_DOMAINS` | Host names the dashboard is opened on, comma-separated and without `https://`. |
| `PASSKEYS_ALLOWED_ORIGINS` | Origins allowed for passkey sign-in, with `https://`. Normally the same as `APP_URL`. |
| `TIMEZONE` | Time zone for scheduled tasks, for example `Europe/Berlin`. |
| `MADLINK_DOMAIN` | Standalone mode only: the domain without `https://`. |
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
  dashboard (50 MiB by default) cannot exceed them.
- **`GEOIP_PROVIDER`**: `dbip` needs no account. `maxmind` also needs
  `MAXMIND_LICENSE_KEY`.
- **`DASHBOARD_URL`**: serves the dashboard on its own host instead of
  `<APP_URL>/dashboard`. That host needs its own DNS record, certificate and
  proxy entry pointing to the same app. The bundled Caddy serves only
  `MADLINK_DOMAIN`.
- **Account quotas** (`MADLINK_DEFAULT_MAX_PAGES`, `MADLINK_DEFAULT_MAX_LINKS`,
  `MADLINK_DEFAULT_MAX_EMPLOYEES`): the limits of every account that has none
  of its own, by default 3 pages, 100 links and 3 employees.
- **`MADLINK_DEFAULT_STORAGE_LIMIT_BYTES`**: the storage limit of such an
  account in bytes, `524288000` (500 MiB) by default. The superadmin can set
  other limits per account in the dashboard.
- **`THEME_UPDATE_APPLY_MODE`**: `manual`, the default, lets the superadmin
  apply theme updates in the dashboard. `auto` applies them right after each
  search.
- **`FEATURE_SCRAPER`**: set to `true` to offer link import from Linktree and
  Beacons in the dashboard. The image then contains Chromium, which renders
  those profiles. Only the exact value `true` enables it.

  Compose reads this value at build time from the `.env` next to
  `docker-compose.yml`, so after a change run `docker compose up -d --build`.
  Without the switch the image has no browser and the dashboard hides the
  import.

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
