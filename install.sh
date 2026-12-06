#!/usr/bin/env bash
# Guided install and upgrade of madlink with Docker Compose.
#
#   curl -fsSLO https://raw.githubusercontent.com/madLinux7/madlink/<tag>/install.sh && sudo bash install.sh
#
# A first run asks a few questions and leaves /opt/madlink (or $MADLINK_DIR) with
# docker-compose.yml and .env, exactly like the manual install. A run in a
# directory that already holds .env upgrades to the newest image instead.
set -euo pipefail

GUM_VERSION=2.0.2
GUM_SHA256_X86_64=d842e06d93dbed90af48cb8dd10698db6f22e331fc40346bb37bbc753109edc2
GUM_SHA256_ARM64=8ebf8b54ec1e8c81f2bb58b59ff9b70998186a4d11375f0cf357b80e0ccfa1d5
REPO=madLinux7/madlink
MANUAL_GUIDE=https://github.com/madLinux7/madlink/blob/main/docs/deployment/README.md
MIN_COMPOSE=2.24

MADLINK_DIR=${MADLINK_DIR:-/opt/madlink}
GUM=gum
GUM_TMP=
LANG_CODE=en

# ---------------------------------------------------------------- preflight --

die() {
    printf '%s\n' "$*" >&2
    exit 1
}

cleanup() {
    if [[ -n $GUM_TMP ]]; then
        rm -rf "$GUM_TMP"
    fi
}

preflight() {
    [[ $(uname -s) == Linux ]] || die "madlink installs on Linux only."
    case $(uname -m) in
        x86_64 | amd64) GUM_ARCH=x86_64 GUM_SHA256=$GUM_SHA256_X86_64 ;;
        aarch64 | arm64) GUM_ARCH=arm64 GUM_SHA256=$GUM_SHA256_ARM64 ;;
        *) die "madlink images exist for amd64 and arm64 only, not for $(uname -m)." ;;
    esac
    ((BASH_VERSINFO[0] >= 4)) || die "Bash 4 or newer is required."
    local tool
    for tool in curl tar sha256sum mktemp; do
        command -v "$tool" >/dev/null || die "Install $tool first, then run this script again."
    done
    ((EUID == 0)) || die "Run the script as root: sudo bash install.sh"
}

# Only root's PATH is searched: running a binary from another user's home as root is not safe.
find_or_fetch_gum() {
    local version
    if command -v gum >/dev/null && version=$(gum --version 2>/dev/null) &&
        [[ $version =~ ([0-9]+)\. ]] && ((BASH_REMATCH[1] >= 2)); then
        GUM=gum
        return
    fi
    GUM_TMP=$(mktemp -d /tmp/madlink-gum-XXXX)
    local archive="gum_${GUM_VERSION}_Linux_${GUM_ARCH}.tar.gz"
    curl -fsSL -o "$GUM_TMP/$archive" \
        "https://github.com/charmbracelet/gum/releases/download/v${GUM_VERSION}/${archive}" ||
        die "Could not download gum. Follow the manual guide instead: $MANUAL_GUIDE"
    printf '%s  %s\n' "$GUM_SHA256" "$GUM_TMP/$archive" | sha256sum --check --status ||
        die "The gum download does not match its checksum. Follow the manual guide instead: $MANUAL_GUIDE"
    tar -xzf "$GUM_TMP/$archive" -C "$GUM_TMP" --strip-components=1 "${archive%.tar.gz}/gum" ||
        die "Could not unpack gum. Follow the manual guide instead: $MANUAL_GUIDE"
    GUM=$GUM_TMP/gum
}

# -------------------------------------------------------------------- texts --

declare -A T_EN=(
    [language]="Language"
    [docker_missing]="Docker with Compose $MIN_COMPOSE or newer is missing. Install it now with the official script from get.docker.com?"
    [docker_docs]="Install Docker first: https://docs.docker.com/engine/install/ then run this script again."
    [docker_failed]="Docker is still not usable. Install it by hand: https://docs.docker.com/engine/install/"
    [mode]="How should madlink be reachable?"
    [mode_standalone]="Standalone: madlink brings Caddy, which uses ports 80 and 443 and gets the certificate."
    [mode_nginx]="Host Nginx: an Nginx on this server already serves other sites and forwards to madlink."
    [ports_taken]="Port 80 or 443 is already in use on this server."
    [domain]="Domain of your madlink, without https://, for example links.example.com"
    [domain_invalid]="That is not a valid domain name. Enter it without https:// and without a path."
    [dns_none]="%s has no DNS record yet. madlink needs it before it can be reached."
    [dns_mismatch]="%s points to %s, which is not an address of this server. Behind NAT this can be fine."
    [continue_anyway]="Continue anyway?"
    [timezone]="Time zone for scheduled tasks"
    [timezone_invalid]="Unknown time zone. Use a name like Europe/Berlin."
    [email]="Email address for certificate notices"
    [email_invalid]="That is not an email address."
    [scraper]="Offer link import from Linktree and Beacons? This pulls a larger image with Chromium."
    [mail]="Set up outgoing mail now? Without it there is no password reset or invitation by email."
    [mail_host]="SMTP server"
    [mail_port]="SMTP port"
    [mail_user]="SMTP user name"
    [mail_pass]="SMTP password"
    [mail_from]="Sender address"
    [dashboard]="Give the dashboard its own address instead of <domain>/dashboard?"
    [dashboard_host]="Dashboard host, without https://, for example dashboard.example.com"
    [dashboard_same]="The dashboard host must differ from the domain."
    [expert]="Change expert settings (port, upload limits, GeoIP, theme updates)?"
    [port]="Host port of the app on 127.0.0.1"
    [port_invalid]="Enter a port between 1 and 65535."
    [upload]="Largest upload file (PHP upload_max_filesize)"
    [post]="Largest request (PHP post_max_size), a little above the upload size"
    [size_invalid]="Enter a size like 64M."
    [geoip]="GeoIP database for visitor countries"
    [geoip_dbip]="DB-IP, needs no account"
    [geoip_maxmind]="MaxMind GeoLite2, needs a license key"
    [maxmind_key]="MaxMind license key"
    [theme_mode]="Theme updates"
    [theme_manual]="Manual: the superadmin applies them in the dashboard"
    [theme_auto]="Automatic: applied right after each search"
    [summary]="Please check your answers"
    [confirm_install]="Install with these values"
    [start_over]="Start over"
    [cancel]="Cancel"
    [cancelled]="Cancelled. Nothing was written."
    [no_release]="Could not find the latest madlink release on GitHub. Check the connection and try again."
    [downloading]="Downloading madlink %s"
    [pulling]="Pulling the image, this can take a few minutes"
    [starting]="Starting madlink"
    [waiting]="Waiting for madlink to become healthy (up to 5 minutes)"
    [start_failed]="madlink did not become healthy. The last log lines:"
    [start_failed_next]="Fix the cause in %s/.env, then run: cd %s && docker compose up -d"
    [done_standalone]="madlink runs. Open %s now and create the first account; it becomes the superadmin. Until then anyone who reaches the address can create it."
    [done_nginx]="madlink runs on 127.0.0.1:%s. Add this virtual host to Nginx, with your certificate paths, then run nginx -t and reload Nginx:"
    [done_nginx_next]="Then open %s right away and create the first account; it becomes the superadmin. Until then anyone who reaches the address can create it."
    [clone]="%s is a clone of the repository. Upgrade it with: git pull && docker compose up -d --build"
    [up_checking]="Looking for a newer image"
    [up_current]="madlink is up to date."
    [up_pinned]="MADLINK_VERSION in .env keeps this installation on one release. Change it to upgrade."
    [up_no_rollback]="This installation does not use SQLite, so the script cannot roll back if the new version fails."
    [up_confirm]="A newer image is ready. Upgrade now?"
    [up_backup]="Copying the database for a rollback"
    [up_done]="The upgrade succeeded."
    [up_failed]="The new version did not become healthy. The last log lines:"
    [up_rollback]="Go back to the previous version and the database copy?"
    [up_rolled_back]="The previous version runs again."
    [up_kept]="The database copy stays in %s"
    [up_rollback_failed]="The rollback failed."
)

declare -A T_DE=(
    [language]="Sprache"
    [docker_missing]="Docker mit Compose $MIN_COMPOSE oder neuer fehlt. Jetzt mit dem offiziellen Skript von get.docker.com installieren?"
    [docker_docs]="Installiere zuerst Docker: https://docs.docker.com/engine/install/ und starte dann dieses Skript erneut."
    [docker_failed]="Docker ist weiterhin nicht nutzbar. Installiere es von Hand: https://docs.docker.com/engine/install/"
    [mode]="Wie soll madlink erreichbar sein?"
    [mode_standalone]="Eigenständig: madlink bringt Caddy mit, belegt die Ports 80 und 443 und holt das Zertifikat."
    [mode_nginx]="Nginx auf dem Server: ein Nginx bedient hier schon andere Seiten und leitet an madlink weiter."
    [ports_taken]="Port 80 oder 443 ist auf diesem Server schon belegt."
    [domain]="Domain deines madlink, ohne https://, zum Beispiel links.example.com"
    [domain_invalid]="Das ist kein gültiger Domainname. Gib ihn ohne https:// und ohne Pfad ein."
    [dns_none]="%s hat noch keinen DNS-Eintrag. madlink ist erst damit erreichbar."
    [dns_mismatch]="%s zeigt auf %s, das ist keine Adresse dieses Servers. Hinter NAT kann das stimmen."
    [continue_anyway]="Trotzdem fortfahren?"
    [timezone]="Zeitzone für geplante Aufgaben"
    [timezone_invalid]="Unbekannte Zeitzone. Nutze einen Namen wie Europe/Berlin."
    [email]="E-Mail-Adresse für Hinweise zum Zertifikat"
    [email_invalid]="Das ist keine E-Mail-Adresse."
    [scraper]="Linkimport aus Linktree und Beacons anbieten? Dafür wird ein größeres Image mit Chromium geladen."
    [mail]="Ausgehende E-Mail jetzt einrichten? Ohne sie gibt es kein Zurücksetzen des Passworts und keine Einladung per E-Mail."
    [mail_host]="SMTP-Server"
    [mail_port]="SMTP-Port"
    [mail_user]="SMTP-Benutzername"
    [mail_pass]="SMTP-Passwort"
    [mail_from]="Absenderadresse"
    [dashboard]="Soll das Dashboard eine eigene Adresse statt <domain>/dashboard bekommen?"
    [dashboard_host]="Host des Dashboards, ohne https://, zum Beispiel dashboard.example.com"
    [dashboard_same]="Der Host des Dashboards muss sich von der Domain unterscheiden."
    [expert]="Experten-Einstellungen ändern (Port, Upload-Grenzen, GeoIP, Theme-Updates)?"
    [port]="Port der App auf 127.0.0.1"
    [port_invalid]="Gib einen Port zwischen 1 und 65535 ein."
    [upload]="Größte Upload-Datei (PHP upload_max_filesize)"
    [post]="Größte Anfrage (PHP post_max_size), etwas über der Upload-Größe"
    [size_invalid]="Gib eine Größe wie 64M ein."
    [geoip]="GeoIP-Datenbank für die Länder der Besucher"
    [geoip_dbip]="DB-IP, ohne Konto"
    [geoip_maxmind]="MaxMind GeoLite2, braucht einen Lizenzschlüssel"
    [maxmind_key]="MaxMind-Lizenzschlüssel"
    [theme_mode]="Theme-Updates"
    [theme_manual]="Von Hand: der Superadmin spielt sie im Dashboard ein"
    [theme_auto]="Automatisch: direkt nach jeder Suche"
    [summary]="Bitte prüfe deine Angaben"
    [confirm_install]="Mit diesen Werten installieren"
    [start_over]="Von vorn beginnen"
    [cancel]="Abbrechen"
    [cancelled]="Abgebrochen. Es wurde nichts geschrieben."
    [no_release]="Die neueste madlink-Version auf GitHub ist nicht auffindbar. Prüfe die Verbindung und versuche es erneut."
    [downloading]="Lade madlink %s herunter"
    [pulling]="Lade das Image, das kann einige Minuten dauern"
    [starting]="Starte madlink"
    [waiting]="Warte, bis madlink bereit ist (bis zu 5 Minuten)"
    [start_failed]="madlink wurde nicht bereit. Die letzten Logzeilen:"
    [start_failed_next]="Behebe die Ursache in %s/.env und starte dann: cd %s && docker compose up -d"
    [done_standalone]="madlink läuft. Öffne jetzt %s und lege das erste Konto an; es wird Superadmin. Bis dahin kann jeder, der die Adresse erreicht, es anlegen."
    [done_nginx]="madlink läuft auf 127.0.0.1:%s. Trage diesen virtuellen Host mit deinen Zertifikatspfaden in Nginx ein, dann nginx -t und Nginx neu laden:"
    [done_nginx_next]="Öffne danach sofort %s und lege das erste Konto an; es wird Superadmin. Bis dahin kann jeder, der die Adresse erreicht, es anlegen."
    [clone]="%s ist ein Clone des Repositorys. Aktualisiere ihn mit: git pull && docker compose up -d --build"
    [up_checking]="Suche nach einem neueren Image"
    [up_current]="madlink ist aktuell."
    [up_pinned]="MADLINK_VERSION in der .env hält diese Installation auf einer Version. Ändere den Wert für ein Upgrade."
    [up_no_rollback]="Diese Installation nutzt kein SQLite, daher kann das Skript nicht zurückrollen, wenn die neue Version scheitert."
    [up_confirm]="Ein neueres Image liegt bereit. Jetzt aktualisieren?"
    [up_backup]="Kopiere die Datenbank für einen Rollback"
    [up_done]="Das Upgrade war erfolgreich."
    [up_failed]="Die neue Version wurde nicht bereit. Die letzten Logzeilen:"
    [up_rollback]="Zur vorherigen Version und zur Datenbankkopie zurückkehren?"
    [up_rolled_back]="Die vorherige Version läuft wieder."
    [up_kept]="Die Datenbankkopie liegt weiter in %s"
    [up_rollback_failed]="Der Rollback ist gescheitert."
)

# t KEY [printf args...]
t() {
    local key=$1
    shift
    local text
    if [[ $LANG_CODE == de ]]; then
        text=${T_DE[$key]}
    else
        text=${T_EN[$key]}
    fi
    # shellcheck disable=SC2059
    printf "$text" "$@"
}

say() {
    "$GUM" style --foreground 212 -- "$*"
}

# ------------------------------------------------------------------ prompts --

# gum exits with 130 on Ctrl+C; every prompt ends the script then.
gum_or_exit() {
    local rc=0
    "$GUM" "$@" || rc=$?
    if ((rc == 130)); then
        exit 130
    fi
    return "$rc"
}

ask_yes_no() {
    gum_or_exit confirm --default=false -- "$1"
}

ask_input() { # header default [extra gum flags...]
    local header=$1 value=$2
    shift 2
    gum_or_exit input --header "$header" --value "$value" --char-limit 0 "$@"
}

ask_valid() { # validator header default error [extra flags...]
    local validator=$1 header=$2 value=$3 error=$4
    shift 4
    while true; do
        value=$(ask_input "$header" "$value" "$@")
        if "$validator" "$value"; then
            printf '%s' "$value"
            return
        fi
        "$GUM" style --foreground 196 -- "$error" >&2
    done
}

# Accepts upper case; callers store the answer lower-cased.
valid_domain() {
    local d=${1,,}
    ((${#d} <= 253)) && [[ $d =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$ ]]
}

valid_host() {
    valid_domain "$1" || [[ $1 =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]
}

valid_email() {
    [[ $1 =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]
}

valid_port() {
    [[ $1 =~ ^[0-9]{1,5}$ ]] && (($1 >= 1 && $1 <= 65535))
}

valid_size() {
    [[ $1 =~ ^[1-9][0-9]*[KMG]$ ]]
}

valid_timezone() {
    [[ $1 =~ ^[A-Za-z0-9_+/-]+$ && $1 != *..* ]] && { [[ ! -d /usr/share/zoneinfo ]] || [[ -f /usr/share/zoneinfo/$1 ]]; }
}

no_newline() {
    [[ $1 != *$'\n'* ]]
}

host_addresses() {
    ip -o addr show 2>/dev/null | awk '{ split($4, a, "/"); print a[1] }'
}

# Warns when a name does not resolve to this server. The operator may continue.
check_dns() {
    local name=$1 records
    records=$(getent ahosts "$name" 2>/dev/null | awk '{ print $1 }' | sort -u) || true
    if [[ -z $records ]]; then
        "$GUM" style --foreground 214 -- "$(t dns_none "$name")"
    elif ! grep -qxFf <(host_addresses) <<<"$records"; then
        "$GUM" style --foreground 214 -- "$(t dns_mismatch "$name" "$(paste -sd ' ' <<<"$records")")"
    else
        return 0
    fi
    ask_yes_no "$(t continue_anyway)"
}

ports_taken() {
    command -v ss >/dev/null && [[ -n $(ss -ltnH '( sport = :80 or sport = :443 )' 2>/dev/null) ]]
}

system_timezone() {
    local zone
    zone=$(timedatectl show -p Timezone --value 2>/dev/null) ||
        zone=$(cat /etc/timezone 2>/dev/null) ||
        zone=$(readlink /etc/localtime 2>/dev/null | sed 's|.*/zoneinfo/||') || true
    printf '%s' "${zone:-UTC}"
}

choose_language() {
    local preselect=English
    [[ ${LANG:-} == de* ]] && preselect=Deutsch
    case $(gum_or_exit choose --header "Language / Sprache" --selected "$preselect" English Deutsch) in
        Deutsch) LANG_CODE=de ;;
        *) LANG_CODE=en ;;
    esac
}

# Fills the A_* variables that render_env reads.
ask_questions() {
    local preselect choice
    A_LANG=$LANG_CODE

    preselect=$(t mode_standalone)
    if ports_taken; then
        "$GUM" style --foreground 214 -- "$(t ports_taken)"
        preselect=$(t mode_nginx)
    fi
    choice=$(gum_or_exit choose --header "$(t mode)" --selected "$preselect" \
        "$(t mode_standalone)" "$(t mode_nginx)")
    if [[ $choice == "$(t mode_nginx)" ]]; then A_MODE=nginx; else A_MODE=standalone; fi

    while true; do
        A_DOMAIN=$(ask_valid valid_domain "$(t domain)" "${A_DOMAIN:-}" "$(t domain_invalid)" --placeholder links.example.com)
        A_DOMAIN=${A_DOMAIN,,}
        check_dns "$A_DOMAIN" || continue
        # Caddy also requests a certificate for www.<domain>.
        if [[ $A_MODE == standalone ]]; then
            check_dns "www.$A_DOMAIN" || continue
        fi
        break
    done

    A_TIMEZONE=$(ask_valid valid_timezone "$(t timezone)" "${A_TIMEZONE:-$(system_timezone)}" "$(t timezone_invalid)")
    A_CADDY_EMAIL=
    if [[ $A_MODE == standalone ]]; then
        A_CADDY_EMAIL=$(ask_valid valid_email "$(t email)" "${A_CADDY_EMAIL:-}" "$(t email_invalid)")
    fi

    A_SCRAPER=no
    if ask_yes_no "$(t scraper)"; then A_SCRAPER=yes; fi

    A_MAIL=no A_MAIL_HOST= A_MAIL_PORT= A_MAIL_USER= A_MAIL_PASS= A_MAIL_FROM=
    if ask_yes_no "$(t mail)"; then
        A_MAIL=yes
        A_MAIL_HOST=$(ask_valid valid_host "$(t mail_host)" "" "$(t domain_invalid)" --placeholder smtp.example.com)
        A_MAIL_HOST=${A_MAIL_HOST,,}
        A_MAIL_PORT=$(ask_valid valid_port "$(t mail_port)" 587 "$(t port_invalid)")
        A_MAIL_USER=$(ask_valid no_newline "$(t mail_user)" "" "")
        A_MAIL_PASS=$(ask_valid no_newline "$(t mail_pass)" "" "" --password)
        A_MAIL_FROM=$(ask_valid valid_email "$(t mail_from)" "noreply@$A_DOMAIN" "$(t email_invalid)")
    fi

    A_DASHBOARD_HOST=
    if ask_yes_no "$(t dashboard)"; then
        while true; do
            A_DASHBOARD_HOST=$(ask_valid valid_domain "$(t dashboard_host)" "dashboard.$A_DOMAIN" "$(t domain_invalid)")
            A_DASHBOARD_HOST=${A_DASHBOARD_HOST,,}
            if [[ $A_DASHBOARD_HOST == "$A_DOMAIN" ]]; then
                "$GUM" style --foreground 196 -- "$(t dashboard_same)"
                continue
            fi
            check_dns "$A_DASHBOARD_HOST" && break
        done
    fi

    A_EXPERT=no
    if ask_yes_no "$(t expert)"; then
        A_EXPERT=yes
        A_PORT=$(ask_valid valid_port "$(t port)" 8081 "$(t port_invalid)")
        A_UPLOAD=$(ask_valid valid_size "$(t upload)" 64M "$(t size_invalid)")
        A_POST=$(ask_valid valid_size "$(t post)" 65M "$(t size_invalid)")
        choice=$(gum_or_exit choose --header "$(t geoip)" "$(t geoip_dbip)" "$(t geoip_maxmind)")
        A_GEOIP=dbip A_MAXMIND_KEY=
        if [[ $choice == "$(t geoip_maxmind)" ]]; then
            A_GEOIP=maxmind
            A_MAXMIND_KEY=$(ask_valid no_newline "$(t maxmind_key)" "" "" --password)
        fi
        choice=$(gum_or_exit choose --header "$(t theme_mode)" "$(t theme_manual)" "$(t theme_auto)")
        A_THEME_MODE=manual
        if [[ $choice == "$(t theme_auto)" ]]; then A_THEME_MODE=auto; fi
    fi
}

show_summary() {
    local -a rows=(
        "Mode	$A_MODE"
        "Domain	$A_DOMAIN"
        "Language	$A_LANG"
        "Time zone	$A_TIMEZONE"
    )
    [[ $A_MODE == standalone ]] && rows+=("Certificate email	$A_CADDY_EMAIL")
    rows+=("Link import	$A_SCRAPER")
    if [[ $A_MAIL == yes ]]; then
        rows+=("SMTP	$A_MAIL_USER@$A_MAIL_HOST:$A_MAIL_PORT" "SMTP password	********" "Sender	$A_MAIL_FROM")
    else
        rows+=("Mail	no")
    fi
    rows+=("Dashboard	https://${A_DASHBOARD_HOST:-$A_DOMAIN/dashboard}")
    if [[ $A_EXPERT == yes ]]; then
        rows+=("Port	$A_PORT" "Upload limits	$A_UPLOAD / $A_POST" "GeoIP	$A_GEOIP" "Theme updates	$A_THEME_MODE")
    fi
    local row
    "$GUM" style --bold -- "$(t summary)"
    "$GUM" style --border rounded --padding "0 1" -- "$(for row in "${rows[@]}"; do
        printf '%-18s %s\n' "${row%%$'\t'*}" "${row#*$'\t'}"
    done)"
}

# --------------------------------------------------------------- render_env --

# Quotes a value the way Compose's env_file parser reads it back unchanged.
env_quote() {
    local v=$1
    if [[ $v =~ ^[A-Za-z0-9_./:@,+-]*$ ]]; then
        printf '%s' "$v"
        return
    fi
    v=${v//\\/\\\\}
    v=${v//\"/\\\"}
    v=${v//\$/\\\$}
    printf '"%s"' "$v"
}

# Reads the .env template on stdin and prints it with the A_* answers applied.
# Keys the answers do not touch keep the template value.
render_env() {
    local -A values=()
    local -a order=() delete=()
    put() {
        [[ -n ${values[$1]+set} ]] || order+=("$1")
        values[$1]=$2
    }

    if [[ $A_MODE == standalone ]]; then
        put COMPOSE_PROFILES standalone
        put CADDY_EMAIL "$A_CADDY_EMAIL"
    else
        delete+=(COMPOSE_PROFILES)
    fi
    put APP_URL "https://$A_DOMAIN"
    put MADLINK_DOMAIN "$A_DOMAIN"
    put SANCTUM_STATEFUL_DOMAINS "$A_DOMAIN,www.$A_DOMAIN"
    put PASSKEYS_ALLOWED_ORIGINS "https://$A_DOMAIN,https://www.$A_DOMAIN"
    put APP_LOCALE "$A_LANG"
    put TIMEZONE "$A_TIMEZONE"
    [[ $A_SCRAPER == yes ]] && put MADLINK_VARIANT -scraper
    if [[ $A_MAIL == yes ]]; then
        put MAIL_HOST "$A_MAIL_HOST"
        put MAIL_PORT "$A_MAIL_PORT"
        put MAIL_USERNAME "$A_MAIL_USER"
        put MAIL_PASSWORD "$A_MAIL_PASS"
        put MAIL_EHLO_DOMAIN "$A_DOMAIN"
        put MAIL_FROM_ADDRESS "${A_MAIL_FROM:-noreply@$A_DOMAIN}"
    else
        # madlink treats mail as not configured only while every one of these is absent.
        delete+=(MAIL_MAILER MAIL_SCHEME MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_PASSWORD
            MAIL_EHLO_DOMAIN MAIL_FROM_ADDRESS MAIL_FROM_NAME MAIL_URL)
    fi
    [[ -n ${A_DASHBOARD_HOST:-} ]] && put DASHBOARD_URL "https://$A_DASHBOARD_HOST"
    if [[ ${A_EXPERT:-no} == yes ]]; then
        put PORTS "$A_PORT"
        put MADLINK_PHP_UPLOAD_MAX_FILESIZE "$A_UPLOAD"
        put MADLINK_PHP_POST_MAX_SIZE "$A_POST"
        put GEOIP_PROVIDER "$A_GEOIP"
        [[ $A_GEOIP == maxmind ]] && put MAXMIND_LICENSE_KEY "$A_MAXMIND_KEY"
        put THEME_UPDATE_APPLY_MODE "$A_THEME_MODE"
    fi

    local key
    for key in "${order[@]}"; do
        no_newline "${values[$key]}" || {
            printf 'render_env: %s contains a line break\n' "$key" >&2
            return 1
        }
    done

    local line written=" "
    while IFS= read -r line || [[ -n $line ]]; do
        if [[ $line =~ ^([A-Z0-9_]+)= ]]; then
            key=${BASH_REMATCH[1]}
            if [[ " ${delete[*]} " == *" $key "* ]]; then
                continue
            fi
            if [[ -n ${values[$key]+set} ]]; then
                printf '%s=%s\n' "$key" "$(env_quote "${values[$key]}")"
                written+="$key "
                continue
            fi
        fi
        printf '%s\n' "$line"
    done
    for key in "${order[@]}"; do
        [[ $written == *" $key "* ]] || printf '%s=%s\n' "$key" "$(env_quote "${values[$key]}")"
    done
}

# ------------------------------------------------------------ docker helpers --

compose_version_ok() {
    local v
    v=$(docker compose version --short 2>/dev/null) || return 1
    v=${v#v}
    [[ $(printf '%s\n%s\n' "$MIN_COMPOSE" "$v" | sort -V | head -n1) == "$MIN_COMPOSE" ]]
}

ensure_docker() {
    compose_version_ok && return
    if ! ask_yes_no "$(t docker_missing)"; then
        die "$(t docker_docs)"
    fi
    curl -fsSL https://get.docker.com | sh
    compose_version_ok || die "$(t docker_failed)"
}

latest_tag() {
    curl -fsSL "https://api.github.com/repos/$REPO/releases/latest" |
        sed -n 's/^[[:space:]]*"tag_name":[[:space:]]*"\([^"]*\)".*/\1/p' | head -n1
}

env_value() { # key: prints the active value from .env, without quotes
    sed -n "s/^$1=//p" .env | tail -n1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

app_container() {
    docker compose ps -q app
}

# Waits for the app's health check; fails on unhealthy or after five minutes.
wait_healthy() {
    local status deadline=$((SECONDS + 300))
    while ((SECONDS < deadline)); do
        status=$(docker inspect -f '{{.State.Health.Status}}' "$(app_container)" 2>/dev/null) || status=
        case $status in
            healthy) return 0 ;;
            unhealthy) return 1 ;;
        esac
        sleep 5
    done
    return 1
}

show_logs() {
    docker compose logs --no-color --tail=30 app >&2 || true
}

# ------------------------------------------------------------- install run --

run_install() {
    local tag base work
    tag=$(latest_tag) || tag=
    [[ -n $tag ]] || die "$(t no_release)"
    say "$(t downloading "$tag")"
    base="https://raw.githubusercontent.com/$REPO/$tag"
    work=$(mktemp -d /tmp/madlink-install-XXXX)
    curl -fsSL -o "$work/docker-compose.yml" "$base/docker-compose.yml" &&
        curl -fsSL -o "$work/template.env" "$base/.env.production.example" ||
        { rm -rf "$work"; die "$(t no_release)"; }
    if ! render_env <"$work/template.env" >"$work/.env"; then
        rm -rf "$work"
        exit 1
    fi

    mkdir -p "$MADLINK_DIR"
    [[ -e $MADLINK_DIR/.env ]] && { rm -rf "$work"; die "$MADLINK_DIR/.env exists already."; }
    install -m 644 "$work/docker-compose.yml" "$MADLINK_DIR/docker-compose.yml"
    install -m 600 "$work/.env" "$MADLINK_DIR/.env"
    rm -rf "$work"
    cd "$MADLINK_DIR"

    say "$(t pulling)"
    docker compose pull
    say "$(t starting)"
    docker compose up -d
    say "$(t waiting)"
    if ! wait_healthy; then
        "$GUM" style --foreground 196 -- "$(t start_failed)"
        show_logs
        die "$(t start_failed_next "$MADLINK_DIR" "$MADLINK_DIR")"
    fi

    local dashboard="https://$A_DOMAIN/dashboard"
    [[ -n $A_DASHBOARD_HOST ]] && dashboard="https://$A_DASHBOARD_HOST"
    if [[ $A_MODE == standalone ]]; then
        say "$(t done_standalone "$dashboard")"
    else
        say "$(t done_nginx "${A_PORT:-8081}")"
        nginx_vhost
        say "$(t done_nginx_next "$dashboard")"
    fi
}

# Same virtual host as docs/deployment/host-nginx.md; keep both in step.
nginx_vhost() {
    local d=$A_DOMAIN port=${A_PORT:-8081} body=${A_POST:-65M} names
    names="$d www.$d${A_DASHBOARD_HOST:+ $A_DASHBOARD_HOST}"
    body=${body,,}
    cat <<EOF
server {
    listen 80;
    server_name $d www.$d;

    access_log off;
    error_log /dev/null;

    return 301 https://$d\$request_uri;
}
EOF
    if [[ -n ${A_DASHBOARD_HOST:-} ]]; then
        cat <<EOF

server {
    listen 80;
    server_name $A_DASHBOARD_HOST;

    access_log off;
    error_log /dev/null;

    return 301 https://$A_DASHBOARD_HOST\$request_uri;
}
EOF
    fi
    cat <<EOF

server {
    listen 443 ssl;
    http2 on;
    server_name $names;

    # A certificate that covers every name in server_name.
    ssl_certificate     /etc/letsencrypt/live/$d/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$d/privkey.pem;

    access_log off;
    error_log /dev/null;

    client_max_body_size $body;

    location / {
        proxy_pass http://127.0.0.1:$port;
        proxy_http_version 1.1;

        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Host \$host;
        proxy_set_header X-Forwarded-Port \$server_port;
    }
}
EOF
}

# ------------------------------------------------------------- upgrade run --

run_upgrade() {
    cd "$MADLINK_DIR"
    if [[ -e docker-compose.override.yml ]]; then
        die "$(t clone "$MADLINK_DIR")"
    fi

    local ref old new db="" work=""
    ref=$(docker compose config --images | grep -v '^caddy' | head -n1)
    old=$(docker inspect -f '{{.Image}}' "$(app_container)" 2>/dev/null) ||
        old=$(docker image inspect -f '{{.Id}}' "$ref" 2>/dev/null) || old=
    say "$(t up_checking)"
    docker compose pull
    new=$(docker image inspect -f '{{.Id}}' "$ref")
    if [[ $new == "$old" ]]; then
        say "$(t up_current)"
        if [[ -n $(env_value MADLINK_VERSION) ]]; then say "$(t up_pinned)"; fi
        return 0
    fi

    if [[ $(env_value DB_CONNECTION) == sqlite || -z $(env_value DB_CONNECTION) ]]; then
        db=$(env_value DB_DATABASE)
        db=${db:-/data/database.sqlite}
    else
        "$GUM" style --foreground 214 -- "$(t up_no_rollback)"
    fi
    ask_yes_no "$(t up_confirm)" || exit 0

    if [[ -n $db && -n $old ]]; then
        say "$(t up_backup)"
        work=$(mktemp -d /tmp/madlink-upgrade-XXXX)
        docker compose exec -T app sqlite3 "$db" ".backup '/tmp/madlink-upgrade.sqlite'"
        docker compose cp app:/tmp/madlink-upgrade.sqlite "$work/database.sqlite"
        docker compose exec -T app rm -f /tmp/madlink-upgrade.sqlite
    fi

    say "$(t starting)"
    docker compose up -d
    say "$(t waiting)"
    if wait_healthy; then
        if [[ -n $work ]]; then rm -rf "$work"; fi
        say "$(t up_done)"
        return
    fi

    "$GUM" style --foreground 196 -- "$(t up_failed)"
    show_logs
    [[ -n $work ]] || exit 1
    if ask_yes_no "$(t up_rollback)" && rollback "$ref" "$old" "$db" "$work"; then
        rm -rf "$work"
        say "$(t up_rolled_back)"
        exit 1
    fi
    die "$(t up_kept "$work")"
}

rollback() {
    local ref=$1 old=$2 db=$3 work=$4
    docker compose stop app &&
        docker tag "$old" "$ref" &&
        docker compose run --rm --no-deps -T --entrypoint sh -v "$work:/restore:ro" app -c \
            'cp /restore/database.sqlite "$1" && rm -f "$1-wal" "$1-shm" && chown www-data:www-data "$1"' \
            sh "$db" &&
        docker compose up -d &&
        wait_healthy || {
        "$GUM" style --foreground 196 -- "$(t up_rollback_failed)" >&2
        return 1
    }
}

# --------------------------------------------------------------------- main --

main() {
    preflight
    trap cleanup EXIT
    find_or_fetch_gum
    choose_language
    ensure_docker

    if [[ -e $MADLINK_DIR/.env ]]; then
        run_upgrade
        return
    fi

    while true; do
        ask_questions
        show_summary
        case $(gum_or_exit choose "$(t confirm_install)" "$(t start_over)" "$(t cancel)") in
            "$(t confirm_install)") break ;;
            "$(t start_over)") continue ;;
            *) say "$(t cancelled)"; exit 0 ;;
        esac
    done
    run_install
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    main "$@"
fi
