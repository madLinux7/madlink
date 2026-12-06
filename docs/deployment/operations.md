# Operating madlink

This guide covers a running instance: checks, logs, backups, upgrades, account
recovery and the tasks madlink runs on its own. For the first installation,
start with [Deploying madlink](README.md).

## Running commands

Run every command from the madlink directory, the one that contains
`docker-compose.yml` and `.env` (`/opt/madlink` after the guided install).

In standalone mode the line `COMPOSE_PROFILES=standalone` in `.env` makes every
command include Caddy.

## Check health

List the services and ask the app directly. A working app shows `healthy` and
answers the second command without an error:

```bash
docker compose ps
curl -fsS http://127.0.0.1:8081/api/v1/health
```

Then check the public address, which also tests the proxy and the certificate:

```bash
curl -fsS https://<your-domain>/api/v1/health
```

## Read logs

The app writes its messages to the container log. It holds the startup steps
(mail test, theme check, GeoIP check, migrations), the scheduler runs and
application errors.

```bash
docker compose logs --tail=100 app
docker compose logs -f app
```

In standalone mode, Caddy has its own log:

```bash
docker compose logs --tail=100 caddy
```

No log contains visitor IP addresses. See
[Log privacy and retention](#log-privacy-and-retention).

## Back up

A complete backup has three parts:

| Part | Contains |
| --- | --- |
| Volume `madlink_data` | SQLite database, uploads, private files |
| Volume `madlink_themes` | Installed themes, including community themes |
| File `.env` | Configuration and `APP_KEY` |

Stop the app first, so the database and the files match. Then write both
volumes into one archive, copy `.env` next to it and start the app again:

```bash
docker compose stop app
mkdir -p backups
docker run --rm \
  -v madlink_madlink_data:/data:ro \
  -v madlink_madlink_themes:/themes:ro \
  -v "$PWD/backups":/backup \
  alpine:3.22 tar -C / -czf /backup/madlink-"$(date +%F)".tar.gz data themes
cp .env backups/madlink-"$(date +%F)".env
docker compose start app
```

The volume names start with the Compose project name `madlink`. If you changed
it, look up the real names first:

```bash
docker volume ls --filter name=madlink
```

Copy both files off the server and protect them like a password. The `.env`
copy holds the application key and the mail password. A backup that stays on
the server is lost together with the server.

## Restore

A restore replaces the current database, uploads and themes. Take a fresh
backup first and check the date in the file names before you run it.

```bash
docker compose stop app
docker run --rm \
  -v madlink_madlink_data:/data \
  -v madlink_madlink_themes:/themes \
  -v "$PWD/backups":/backup:ro \
  alpine:3.22 sh -c 'find /data /themes -mindepth 1 -delete && tar -C / -xzf /backup/madlink-YYYY-MM-DD.tar.gz'
cp backups/madlink-YYYY-MM-DD.env .env
docker compose up -d
```

Afterwards run the checks from [Check health](#check-health) and sign in to
the dashboard. Never run `migrate:fresh`; it deletes all data.

## Upgrade

1. [Back up](#back-up) the instance.
2. Pull the new image and recreate the containers:

```bash
docker compose pull
docker compose up -d
```

`sudo bash install.sh` does the same as a guided upgrade. It looks for the
installation in `/opt/madlink`; for another directory, run
`sudo MADLINK_DIR=<directory> bash install.sh`. It keeps a copy of the SQLite database while the new version starts
and offers to go back to the previous image if the health check fails.

With `MADLINK_VERSION` in `.env`, Compose stays on that release. Change the
value to the release you want before pulling.

In a clone of the repository, update the checkout and rebuild instead:

```bash
git pull
docker compose up -d --build
```

The container applies new database migrations on startup. Signed-in users have
to sign in again, because sessions do not survive a recreated container.

Compare `.env.production.example` of the new release with your `.env`. A
release may add settings.

Link import from Linktree and Beacons is opt-in. An instance that should keep
it needs `MADLINK_VARIANT=-scraper` in `.env` before the pull, see
[Optional values](README.md#optional-values).

## Roll back

Set `MADLINK_VERSION` in `.env` to the previous release, for example `0.1`,
then pull and recreate the containers:

```bash
docker compose pull
docker compose up -d
```

In a clone, check out the previous release tag and run
`docker compose up -d --build`.

Database migrations are not reversed. If the older version cannot work with
the migrated database, [restore](#restore) the backup you took before the
upgrade.

## Automatic tasks

The scheduler runs inside the app container. The host needs no cron job. Times
follow the `TIMEZONE` value in `.env`.

| When | Task |
| --- | --- |
| Every 15 minutes | Delete expired password reset tokens. |
| Hourly | Look for theme updates. Delete expired temporary uploads and expired recovery enrollments. |
| Daily, 03:00 | Aggregate analytics into daily totals and delete the raw events. Delete leftover EU attribution receipts. Check for a newer GeoIP database. |
| Daily, 04:30 | Delete audit entries older than `AUDIT_RETENTION_DAYS` (400 by default). |
| Sundays, 04:00 | Delete analytics totals older than `ANALYTICS_RETENTION_DAYS` (400 by default). |

### GeoIP database

madlink uses a local GeoIP database to assign a country to a page view. It
checks for a newer one on every container start and daily at 03:00.

A download happens only when no database is installed or the provider has
published a newer file. A failed download keeps the installed database and
never blocks the start. The result appears in the app log.

To download regardless of that check:

```bash
docker compose exec -u www-data app php artisan app:download-geoip --force
```

`-u www-data` runs the command as the user the app runs as. Without it the
command runs as root and can leave files the app cannot write to.

## Recover account access

A user who has lost a sign-in method can regain access in several ways. Try
them in this order.

### Recovery codes

Whoever sets up an authenticator app receives recovery codes. On the sign-in
page, a recovery code works in place of the authenticator code.

### Password reset by email

The superadmin can switch on **Forgot password** in the global settings. The
sign-in page then offers a reset link by email. This needs working mail, see
[Optional values](README.md#optional-values).

A reset by email also removes the authenticator, the recovery codes and all
passkeys of that user. The user can set up new ones right after the reset.

### Reset by the superadmin

In the account management of the dashboard, the superadmin can set a new
password for an account, reset its authenticator and clear its passkeys.

### Locked-out superadmin

If the superadmin cannot sign in and no reset by email is available, reset the
account on the server. Each command asks for confirmation first.

```bash
docker compose exec -u www-data app php artisan superadmin:reset-password
docker compose exec -u www-data app php artisan superadmin:reset-totp
docker compose exec -u www-data app php artisan superadmin:clear-passkeys
```

The first command sets a new password. The second removes the authenticator
and its recovery codes. The third removes all passkeys.

Each command signs the superadmin out everywhere and adds an entry to the
security audit.

## Log privacy and retention

madlink keeps no HTTP access log and stores no visitor IP address in any log.
Each part of the chain is set up for that:

- **App container:** it logs operational messages and errors only. This holds
  while Octane starts without `--log-level`, as `docker/entrypoint.sh` does. A
  debug level would add request details, including the client address.
- **Bundled Caddy:** it keeps no access log, and its error entries drop the
  client address, the client port and all request headers.
- **Host Nginx:** the template in [host-nginx.md](host-nginx.md#logging)
  switches off both logs of the virtual host. The server-wide error log still
  receives early errors with the client address.

### Delete logs after 7 days

`docker-compose.yml` uses Docker's `local` log driver, which limits logs by
size, not by age. To delete container logs after 7 days, switch to the
`journald` driver and let journald expire old entries.

Set the driver in a file named `docker-compose.override.yml` next to
`docker-compose.yml`. Compose loads it automatically, in both modes.

```yaml
services:
  app:
    logging:
      driver: journald
  caddy:
    logging:
      driver: journald
```

Then set the retention in `/etc/systemd/journald.conf`, or in a drop-in file
under `/etc/systemd/journald.conf.d/`:

```ini
[Journal]
MaxRetentionSec=7day
MaxFileSec=1day
```

`MaxFileSec=1day` starts a new journal file every day, so `MaxRetentionSec` can
delete entries on time. Without it the active file can keep entries for up to
a month.

Both settings apply to the whole journal of the host, not only to madlink.
Restart journald and recreate the containers:

```bash
sudo systemctl restart systemd-journald
docker compose up -d --force-recreate
```

`docker compose logs` keeps working with the `journald` driver. You can also
read the entries with `journalctl CONTAINER_NAME=<name>`.

Hosts without systemd keep the `local` driver and need their own way to delete
container logs after 7 days. In host Nginx mode, also rotate the server-wide
Nginx error log after 7 days at most.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| `502 Bad Gateway` behind Nginx | Run `curl http://127.0.0.1:8081/api/v1/health`. If the app answers, look for [SELinux](host-nginx.md#selinux) denials. |
| `413` on upload behind Nginx | Raise `client_max_body_size` in the virtual host. |
| Caddy gets no certificate | See [If the certificate fails](host-standalone.md#if-the-certificate-fails). |
| The app stays `unhealthy` | Read `docker compose logs app`. Typical causes are a failed migration, a `.env` the container cannot write to, or an invalid value in `.env`. |
| A changed `.env` value has no effect | Run `docker compose up -d`. A restart does not reload the file. |
| Link import stays hidden after setting `MADLINK_VARIANT=-scraper` | Run `docker compose pull && docker compose up -d`, then check with `docker compose images` that the app runs the `-scraper` tag. A line `FEATURE_SCRAPER=false` in `.env` turns the import off again; remove it. |
