# Guided Install Design

## Goal

A person with a fresh Linux server and no Docker experience installs madlink by running one command and answering questions. The same script upgrades an existing installation to the newest image.

The script only automates the manual install: it leaves a directory with `docker-compose.yml` and `.env`, and from then on the operator can use the same plain `docker compose` commands as someone who installed by hand.

The script is `install.sh` in the repository root. It uses [gum](https://github.com/charmbracelet/gum) for every prompt after the preflight.

This design depends on `PLANS/tutorial_overhaul_1.md`: the published image on `ghcr.io/madlinux7/madlink`, a Compose file that needs no clone and no build, and the proxy mode, version and variant as single lines in `.env`.

## Non-goals

- Backup and restore. The documented procedure in `docs/deployment/operations.md` is unreviewed and gets its own design later. The script never archives volumes and never mentions that procedure.
- A fallback interface without gum.
- Writing host Nginx configuration or obtaining certificates for it.
- Uninstall, PostgreSQL setup, a trial mode on localhost without TLS.

## Start command

```bash
curl -fsSLO https://raw.githubusercontent.com/madLinux7/madlink/v0.1/install.sh && sudo bash install.sh
```

The command downloads first and runs second, so standard input stays attached to the terminal and the file can be read before it runs. The README shows the command with the current release tag.

## Install flow

Nothing is written to the target directory before step 13.

| # | Step | Behavior |
| --- | --- | --- |
| 1 | Preflight, without gum | Linux, amd64 or arm64, Bash 4, `curl`, `tar`, root. Otherwise exit with one sentence naming what is missing. |
| 2 | Find or fetch gum | If the host already has `gum` in version 2 or newer, the script uses it and downloads nothing. Otherwise the pinned gum release for the architecture goes into a `mktemp -d` directory under `/tmp`, the script compares its SHA-256 with a sum stored in the script and runs gum from there. The directory is removed on every exit. Nothing is installed on the host. |
| 3 | Language | German or English, preselected from `$LANG`. |
| 4 | Docker | If Docker or Compose 2.24 is missing, offer to run `https://get.docker.com`. On "no", exit with the link to the Docker documentation. |
| 5 | Existing installation | If the target directory holds a `.env`, switch to the upgrade flow. |
| 6 | Proxy mode | Standalone or host Nginx, one sentence each. If port 80 or 443 is taken, host Nginx is preselected. |
| 7 | Domain | Entered without scheme. The script compares the DNS record with the server's public address and warns on a mismatch. Continuing stays possible. |
| 8 | Time zone, certificate email | Time zone preselected from the system. The email is asked in standalone mode only. |
| 9 | Link import | Yes or no, with a note that "yes" pulls the larger image with Chromium. |
| 10 | Outgoing mail | Skippable. SMTP host, port, user, password (masked), sender address. |
| 11 | Own dashboard address | Skippable, in both modes. The host gets the same DNS check as the domain. |
| 12 | Expert settings | Skippable. Host port, upload limits, GeoIP provider with MaxMind key, theme update mode. |
| 13 | Summary | Every value in a table, the password masked. Confirm, start over, or cancel. |
| 14 | Run | Download `docker-compose.yml` from the latest release, write `.env` with mode 600, pull the image, start with `docker compose up -d`, wait for the health check. |
| 15 | Finish | Standalone: the dashboard address and the instruction to create the first account right away. Host Nginx: the filled-in virtual host configuration to copy, and the same instruction. |

The target directory is `/opt/madlink`. `MADLINK_DIR` overrides it; the script does not ask.

## Answers and `.env`

The script downloads `.env.production.example` from the latest release as the template and sets only the keys below. Every other key keeps the template value.

| Answer | Keys |
| --- | --- |
| Proxy mode | `COMPOSE_PROFILES=standalone`, or the line removed for host Nginx |
| Domain | `APP_URL`, `MADLINK_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS`, `PASSKEYS_ALLOWED_ORIGINS`, `MAIL_EHLO_DOMAIN`, default for `MAIL_FROM_ADDRESS` |
| Language | `APP_LOCALE` |
| Time zone | `TIMEZONE` |
| Certificate email | `CADDY_EMAIL` |
| Link import | `MADLINK_VARIANT=-scraper` |
| Outgoing mail | `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` |
| Own dashboard address | `DASHBOARD_URL` |
| Expert settings | `PORTS`, `MADLINK_PHP_UPLOAD_MAX_FILESIZE`, `MADLINK_PHP_POST_MAX_SIZE`, `GEOIP_PROVIDER`, `MAXMIND_LICENSE_KEY`, `THEME_UPDATE_APPLY_MODE` |

`APP_KEY` stays out. The container generates it on the first start and appends it to `.env`.

## Upgrade flow

An upgrade pulls the newest image and restarts. It changes neither `.env` nor `docker-compose.yml`.

1. Note the image the app runs on, then run `docker compose pull`.
2. If the pull brought no new image, say that the installation is current and exit. If `.env` sets `MADLINK_VERSION`, add that this line pins the version.
3. Ask for confirmation.
4. Create a private working directory with `mktemp -d /tmp/madlink-upgrade-XXXX`. If the installation uses SQLite, write a consistent copy of the database into it with SQLite's `.backup` command, run inside the app container. Volumes, uploads and themes are not copied, because an upgrade changes only the database, through migrations.
5. Run `docker compose up -d` and wait for the health check.
6. On success, remove the working directory.
7. On a failed health check, show the last log lines and offer the rollback: stop the app, point the local image tag back at the image noted in step 1, replace the database file with the copy, delete leftover `-wal` and `-shm` files, start, wait for the health check. If the operator declines or the rollback fails, keep the working directory and print its path.

With a database other than SQLite the script takes no copy and says before the confirmation that it cannot roll back.

## Script structure

One file, because the start command downloads exactly one. Its parts, in order:

1. Constants: `GUM_VERSION` and the two gum checksums. The script carries no madlink version. For a first install it looks up the latest GitHub release and downloads `docker-compose.yml` and `.env.production.example` from that tag.
2. Preflight, then the search for a host gum and the download if there is none. This part uses no gum.
3. Texts in German and English, looked up by key.
4. Prompts. Each one only fills a variable.
5. `render_env`: template plus variables in, `.env` content out. No prompt, no network.
6. Install run and upgrade run.
7. `main`, called only when the file is executed, not when it is sourced. The test sources the file.

The virtual host text for host Nginx mode repeats the block in `docs/deployment/host-nginx.md`. A comment in the script names that file as the source.

## Changes outside the script

`PLANS/tutorial_overhaul_1.md` owns the Compose changes (image name with `MADLINK_VERSION` and `MADLINK_VARIANT`, `COMPOSE_PROFILES` in `.env`, the build section in `docker-compose.override.yml`). This design adds:

- **Caddy configuration:** the site block serves `DASHBOARD_URL` as a second address when it is set, so the own dashboard address works in standalone mode.
- **README and `docs/deployment/README.md`:** the guided install comes first, the manual path stays next to it. The upgrade section names the guided upgrade and the two manual commands.

## Error handling

- Every exit names what failed and what to do next.
- A failed gum download or checksum ends the script with the link to the manual guide.
- Ctrl+C in any prompt ends the script and removes the gum directory, if the script created one.
- An existing `.env` is never overwritten.
- The script runs with `set -euo pipefail`.

## Testing

- `tests/test-install-env.sh` sources `install.sh` and checks `render_env`: every mapped key, passwords containing quotes, `$`, `#` and spaces, and the validation of the domain.
- The prompts need a terminal. They are accepted by hand on a fresh server together with step U5 of `PLANS/tutorial_overhaul_1.md`: both proxy modes, with and without each skippable block, one upgrade that succeeds, and one rollback forced by a failing health check.

## To verify during implementation

- gum 2.x reads keys correctly under `sudo bash install.sh` over SSH.
- That `sudo` still finds a gum the operator installed for their own user, or that the script looks it up in the invoking user's `PATH`.
- How Compose `env_file` parses quoted values, so `render_env` quotes passwords the way the container reads them.
- Which keys must also name the dashboard host when `DASHBOARD_URL` is set (`config/sanctum.php`, `config/fortify.php`, `config/dashboard.php`).
- Which value leaves outgoing mail cleanly disabled when the mail block is skipped; the template points at a placeholder host.
- Whether Caddy accepts `DASHBOARD_URL` with its scheme as a site address, and an empty value as no address.
- That `docker compose run` with an overridden entrypoint can replace the database file in the data volume while the app is stopped.
- That retagging the previous image locally makes `docker compose up -d` start it again, for both variants.
- That every madlink version is published as a GitHub release, because the script finds the newest tag through `releases/latest`.
- Standalone mode requests a certificate for `www.<domain>`. Decide whether the DNS check warns when that name has no record.
