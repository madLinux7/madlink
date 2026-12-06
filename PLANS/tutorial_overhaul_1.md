# Tutorial-Überarbeitung 1 — Installation ohne Clone und Build

Stand: 2026-12-06 · Status: Entwurf, nicht begonnen · Grundlage: Nutzerentscheidungen vom 2026-12-06

## Ziel

madlink lässt sich auf drei Wegen installieren, und der einfachste braucht keine Vorkenntnisse. Maßstab ist ein Nutzer, der nicht weiß, was Compose, ein Profil oder ein Image ist.

Alle drei Wege enden im selben Zustand: ein Ordner mit `docker-compose.yml` und `.env`. Die Befehle für Starten, Stoppen und Aktualisieren sind danach in jedem Fall dieselben.

Docker Compose bleibt der einzige unterstützte Installationsweg.

## Zielbild

| Weg | Was im Ordner liegt | Starten | Aktualisieren |
| --- | --- | --- | --- |
| 1 Von Hand | `docker-compose.yml`, `.env` | `docker compose up -d` | `docker compose pull && docker compose up -d` |
| 1.5 Aus dem Repo | der Clone | `docker compose up -d --build` | `git pull && docker compose up -d --build` |
| 2 Geführt | legt Weg 1 an | Einzeiler mit `install.sh` | derselbe Einzeiler |

Weg 1 im Ganzen:

```bash
mkdir madlink && cd madlink
curl -fLO https://raw.githubusercontent.com/madLinux7/madlink/v0.1/docker-compose.yml
curl -fL -o .env https://raw.githubusercontent.com/madLinux7/madlink/v0.1/.env.production.example
# Domain und Pflichtwerte in .env eintragen
docker compose up -d
```

Kein Befehl braucht `--profile` oder ein zweites `-f`. Der Proxy-Modus, die Version und die Variante mit Link-Import stehen als je eine Zeile in der `.env`.

## Ausgangslage

- `docker-compose.yml` liest das Image aus `MADLINK_IMAGE`, Standard `madlink:latest`, und enthält einen `build:`-Abschnitt. Compose zieht ein fehlendes Image zuerst aus der Registry und baut nur, wenn der Pull scheitert oder `--build` angegeben ist (geprüft am 2026-12-06 mit Compose 5.8.1).
- Der Standalone-Modus ist ein Compose-Profil. Jeder Befehl braucht heute `--profile standalone`; ohne den Zusatz bleibt Caddy beim Aktualisieren und Stoppen außen vor.
- Der Standalone-Modus mountet `./docker/Caddyfile` aus dem Repo.
- `FEATURE_SCRAPER` ist ein Build-Argument in `docker/Dockerfile` (installiert Chromium) und zugleich die Laufzeiteinstellung in `config/scraper.php`. Der Betreiber muss heute beides setzen und neu bauen.
- `MAXMIND_LICENSE_KEY` ist ein Build-Argument. Der Entrypoint lädt die GeoIP-Datenbank ohnehin bei jedem Start (`app:download-geoip`).
- Der Container schreibt den generierten `APP_KEY` in die gemountete `.env`. Das bleibt so.
- Es gibt kein `.github/` im Core-Repo und noch keinen Tag `v0.1`, weder lokal noch auf `origin`.
- `docker/theme-checker/build.sh` baut bereits `ghcr.io/madlinux7/madlink-theme-checker` mit den per Digest festgelegten Basis-Images aus `docker/theme-checker/build-inputs.env`.
- Der Build auf dem Zielserver führt `pnpm install`, zwei Vite-Builds und `composer install` aus. Der Container selbst ist auf 1 GB RAM begrenzt; ein Server dieser Größe kann am Build scheitern.

## Entscheidungen

| ID | Entscheidung | Stand |
| --- | --- | --- |
| I01 | Fertiges Image auf `ghcr.io/madlinux7/madlink`, gebaut für amd64 und arm64. | Bestätigt 2026-12-06 |
| I02 | Zwei Varianten aus demselben Workflow: ohne Chromium und mit Chromium (`-scraper`). | Bestätigt 2026-12-06 |
| I03 | Der Workflow startet bei einem Tag-Push `v*` und zusätzlich von Hand (`workflow_dispatch`). Er hängt nicht an `release: published`. | Bestätigt 2026-12-06 |
| I04 | Das öffentliche Image wird ohne `MAXMIND_LICENSE_KEY` gebaut. | Bestätigt 2026-12-06 |
| I05 | Die Bauanleitung liegt in `docker-compose.override.yml`, das nur im Repo existiert. Compose liest die Datei automatisch mit, wenn sie neben `docker-compose.yml` liegt. Im Clone baut `docker compose up -d --build` damit den Stand des Repos; wer nur die zwei Dateien hat, bekommt das fertige Image. | Bestätigt 2026-12-06 |
| I07 | Geführte Installation und Upgrade über `install.sh` mit gum. Entwurf: `docs/superpowers/specs/2026-12-06-guided-install-design.md`. | Bestätigt 2026-12-06 |
| I08 | Backup und Restore bleiben außen vor. Der dokumentierte Ablauf ist ungeprüft und bekommt später einen eigenen Entwurf. Ein geführtes Upgrade kopiert nur die Datenbank vorübergehend für den Rollback. | Bestätigt 2026-12-06 |
| I09 | Der Standalone-Modus wird über `COMPOSE_PROFILES=standalone` in der `.env` gewählt. `.env.production.example` liefert die Zeile aktiv aus. Wer einen eigenen Reverse-Proxy hat, löscht sie. | Bestätigt 2026-12-06 |
| I10 | Die Compose-Datei zieht `latest`. Eine feste Version trägt man als `MADLINK_VERSION` in die `.env` ein. | Bestätigt 2026-12-06 |

Die Doku lädt `docker-compose.yml`, `.env.production.example` und `install.sh` über die Tag-URL von `raw.githubusercontent.com`. Release-Assets gibt es nicht. Der Tag in den Befehlen der README wird mit jedem Release erhöht.

Folge von I09: Auf einem Server mit eigenem Nginx scheitert Caddy an den belegten Ports 80 und 443, solange die Zeile nicht gelöscht ist. Die App startet trotzdem.

## Umsetzungseinheiten

### U1 — Scraper-Variante mit einem Schalter

**Dateien:** `docker/Dockerfile`, `.env.production.example`, `.env.dev.example`, `docker-compose.dev.yml`.

**Ansatz:** Die `runtime`-Stufe setzt `ENV FEATURE_SCRAPER=${FEATURE_SCRAPER}` aus dem Build-Argument. Das `-scraper`-Image schaltet den Linkimport damit selbst ein, das Standard-Image lässt ihn aus. `.env.production.example` verliert die Zeile `FEATURE_SCRAPER=false` und nennt stattdessen `MADLINK_VARIANT=-scraper`. Der Betreiber wählt die Variante nur noch über diese Zeile (siehe U2).

**Prüfen:** gegen `docs/plans/2026-12-03-1833-feat-optional-scraper-feature-plan.md` abgleichen, ob dessen Vertrag eine `.env`-Einstellung verlangt. Vorhandene Tests zu `config/scraper.php` laufen lassen. `tests/seed-container.sh` baut mit `--build-arg FEATURE_SCRAPER=true` und muss weiter funktionieren.

### U2 — Compose-Dateien

**Dateien:** `docker-compose.yml`, neues `docker-compose.override.yml`, `.env.production.example`, `docker/Caddyfile`.

**Ansatz:**

- `docker-compose.yml`: `image: ghcr.io/madlinux7/madlink:${MADLINK_VERSION:-latest}${MADLINK_VARIANT:-}`. Der `build:`-Abschnitt und `MADLINK_IMAGE` entfallen.
- `docker-compose.override.yml`: für den Dienst `app` nur `image: madlink:local` und der bisherige `build:`-Abschnitt samt Build-Argument `FEATURE_SCRAPER`.
- `.env.production.example`: `COMPOSE_PROFILES=standalone` aktiv, mit einem Satz dazu, wann man die Zeile löscht. `MADLINK_VERSION` und `MADLINK_VARIANT` auskommentiert mit je einem Beispiel.
- Die Caddyfile steht inline in `docker-compose.yml` (`configs` mit `content`, ab Compose 2.23.1; die README verlangt schon 2.24). `docker/Caddyfile` entfällt dann, damit es nur eine Quelle gibt.

**Prüfen:**

- Mit Compose 2.24, der verlangten Mindestversion: `COMPOSE_PROFILES` aus der `.env` startet Caddy, und die Override-Datei wird ohne `-f` mitgelesen. Beides ist bisher nur mit Compose 5.8.1 ausprobiert.
- Verweise auf `MADLINK_IMAGE` in Doku, Skripten und Tests suchen und anpassen.
- Compose ersetzt `$VAR` im Inline-Inhalt. Die Caddy-Platzhalter `{$MADLINK_DOMAIN}` und `{$CADDY_EMAIL}` brauchen vermutlich `$$`. Mit `docker compose config` kontrollieren und im Container lesen, was ankommt. Falls das nicht sauber geht: Caddyfile als dritte Download-Datei im Standalone-Modus.

### U3 — Workflow für das Image

**Datei:** `.github/workflows/image.yml`.

**Ansatz:**

- Trigger: `push` auf Tags `v*` und `workflow_dispatch` mit einem frei wählbaren Tag-Namen für Probeläufe.
- Ein Job mit QEMU und Buildx, `platforms: linux/amd64,linux/arm64`, Ziel `production`. Zwei Build-Schritte: einer ohne, einer mit `FEATURE_SCRAPER=true`.
- Basis-Images aus `docker/theme-checker/build-inputs.env`, damit Release-Image und Theme-Checker dieselben Stände nutzen.
- Tags: `:<version>` und `:latest`, dazu `:<version>-scraper` und `:latest-scraper`. Ein Probelauf über `workflow_dispatch` setzt `latest` nicht.
- Labels: `org.opencontainers.image.source`, `.revision`, `.version`, `.licenses=AGPL-3.0-or-later`.
- Rechte: `contents: read`, `packages: write`. Anmeldung mit `GITHUB_TOKEN`. Fremde Actions per Commit-SHA festlegen.

**Prüfen:** ob die Digests in `build-inputs.env` Multi-Arch-Indizes sind. Ein Digest für nur eine Plattform lässt den arm64-Build scheitern. Dauer des QEMU-Builds messen; wenn sie stört, auf native arm64-Runner mit getrennten Jobs umstellen.

**Einmalig von Hand:** das Paket `madlink` nach dem ersten Push auf GitHub auf „public" stellen.

### U4 — Doku

**Dateien:** `README.md` (Status, Install, Backup/Upgrade), `docs/deployment/README.md`, `docs/deployment/host-nginx.md`, `docs/deployment/host-standalone.md`, `docs/deployment/operations.md`.

**Ansatz:**

- Die README nennt die drei Wege in der Reihenfolge geführt, von Hand, aus dem Repo.
- Installation und Upgrade nach dem Zielbild oben. `git clone`, `git checkout`, `git fetch` und `--build` stehen nur noch beim Weg aus dem Repo.
- Alle Befehle verlieren `--profile standalone`. Die Anleitungen erklären stattdessen die Zeile `COMPOSE_PROFILES` in der `.env`.
- Voraussetzungen: Git streichen. „Outbound HTTPS access for the build" wird zum Zugriff auf `ghcr.io`.
- README, Status: den Satz „Compose builds the image on your server; there is no prebuilt image." ersetzen.
- Scraper: `operations.md` (Abschnitt Linkimport und die Zeile in der Fehlertabelle) und `docs/deployment/README.md` auf `MADLINK_VARIANT=-scraper` umstellen.
- Feste Version: `MADLINK_VERSION` in der `.env`, auch als Weg zurück auf eine ältere Version.
- Weg aus dem Repo: klonen und `docker compose up -d --build`, auch für eigene `MAXMIND_LICENSE_KEY`-Builds.
- Die Abschnitte zu Backup und Restore bleiben unverändert (I08).

### U5 — Abnahme auf einem frischen Server

Alle Punkte auf einem Server ohne Repo-Clone, mit einem Probe-Image aus `workflow_dispatch`, sofern nichts anderes dasteht:

1. Weg 1 und Weg 2, jeweils im Standalone-Modus und im Host-Nginx-Modus, bis zum Erstsetup im Dashboard.
2. Weg 1.5 in einem Clone: `docker compose up -d --build` baut den Stand des Repos.
3. Variante `-scraper`: Linkimport ist sichtbar und funktioniert. Standard-Image: Linkimport bleibt verborgen.
4. Upgrade auf ein neueres Probe-Image, von Hand und über `install.sh`; Daten, Themes und `APP_KEY` bleiben erhalten. Dazu ein Rollback über `install.sh`, ausgelöst durch einen absichtlich fehlschlagenden Healthcheck.
5. Start auf einer arm64-Maschine.
6. `docker pull` ohne Anmeldung.

### U6 — Geführte Installation mit gum

**Entwurf:** `docs/superpowers/specs/2026-12-06-guided-install-design.md`. Er ist maßgeblich; hier steht nur die Einordnung.

**Dateien:** neues `install.sh`, neuer Test `tests/test-install-env.sh`, `docker-compose.yml` (Caddy bedient `DASHBOARD_URL` als zweite Adresse), `README.md`, `docs/deployment/README.md`.

**Umfang:** Erstinstallation auf einem frischen Server einschließlich Docker, beide Proxy-Modi (Host-Nginx als ausgefüllte Anleitung), Link-Import, E-Mail-Versand, eigene Dashboard-Adresse, Experten-Einstellungen. Upgrade auf das neueste Image mit vorübergehender Datenbankkopie unter `/tmp/madlink-upgrade-XXXX` für den Rollback.

**Reihenfolge:** nach U1 bis U3, weil das Skript das Image und die Compose-Datei voraussetzt. Die Abnahme läuft zusammen mit U5.

## Betroffene Stellen außerhalb der Einheiten

- **madl.ink auf `ms-nbg`:** Die Instanz baut heute aus dem Clone. Nach U2 baut `docker compose up -d --build` dort weiter, weil die Override-Datei im Clone liegt. Die Umstellung macht der Nutzer; dieser Plan fasst die Instanz nicht an.
- **`.dex.prod`:** `dex` ruft Compose mit `-f docker-compose.yml` auf. Mit einem ausdrücklichen `-f` liest Compose die Override-Datei nicht mit, `dex --up` würde also das fertige Image ziehen statt zu bauen. Der Nutzer entscheidet, ob das so bleibt.

## Nicht im Umfang

| Idee | Grund |
| --- | --- |
| Backup und Restore | Der dokumentierte Ablauf ist ungeprüft und bekommt später einen eigenen Entwurf (I08). |
| `docker run` ohne `.env` | Der `APP_KEY` müsste ins Daten-Volume. Das lohnt erst für PaaS-Vorlagen. |
| Docker Hub zusätzlich | ghcr.io erlaubt anonyme Pulls und ist an das Repo gekoppelt. |
| Vorlagen für Coolify, Dokploy, Portainer, Unraid | Erst sinnvoll, wenn das Image existiert und Fremdinstallationen getestet sind. |
| Signaturen und Build-Attestierung | Später, wenn es Nachfrage gibt. |
