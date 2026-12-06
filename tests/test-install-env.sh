#!/usr/bin/env bash
# Checks render_env and the answer validation of install.sh without prompts or network.
#   bash tests/test-install-env.sh
set -euo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd)
# shellcheck source=../install.sh
source "$repo/install.sh"
set +e

failures=0
fail() {
    printf 'FAIL: %s\n' "$*" >&2
    failures=$((failures + 1))
}

expect_line() { # rendered expected-line
    grep -qxF -- "$2" <<<"$1" || fail "missing line: $2"
}

expect_no_key() { # rendered key
    ! grep -q "^$2=" <<<"$1" || fail "key should be absent: $2"
}

template=$(<"$repo/.env.production.example")

answers_standalone() {
    A_MODE=standalone A_DOMAIN=links.example.com A_LANG=de A_TIMEZONE=Europe/Berlin
    A_CADDY_EMAIL=ops@example.com A_SCRAPER=yes A_MAIL=yes A_MAIL_HOST=smtp.example.com
    A_MAIL_PORT=465 A_MAIL_USER=mailer A_MAIL_PASS=secret A_MAIL_FROM=hello@example.com
    A_DASHBOARD_HOST=dashboard.example.com A_EXPERT=yes A_PORT=8090 A_UPLOAD=128M
    A_POST=129M A_GEOIP=maxmind A_MAXMIND_KEY=abc123 A_THEME_MODE=auto
}

# Every mapped key, standalone with all optional blocks.
answers_standalone
out=$(render_env <<<"$template") || fail "render_env failed"
for line in \
    COMPOSE_PROFILES=standalone CADDY_EMAIL=ops@example.com \
    APP_URL=https://links.example.com MADLINK_DOMAIN=links.example.com \
    SANCTUM_STATEFUL_DOMAINS=links.example.com,www.links.example.com \
    PASSKEYS_ALLOWED_ORIGINS=https://links.example.com,https://www.links.example.com \
    APP_LOCALE=de TIMEZONE=Europe/Berlin MADLINK_VARIANT=-scraper \
    MAIL_HOST=smtp.example.com MAIL_PORT=465 MAIL_USERNAME=mailer MAIL_PASSWORD=secret \
    MAIL_EHLO_DOMAIN=links.example.com MAIL_FROM_ADDRESS=hello@example.com \
    DASHBOARD_URL=https://dashboard.example.com PORTS=8090 \
    MADLINK_PHP_UPLOAD_MAX_FILESIZE=128M MADLINK_PHP_POST_MAX_SIZE=129M \
    GEOIP_PROVIDER=maxmind MAXMIND_LICENSE_KEY=abc123 THEME_UPDATE_APPLY_MODE=auto; do
    expect_line "$out" "$line"
done
expect_line "$out" "MAIL_MAILER=smtp"
expect_line "$out" "DB_DATABASE=/data/database.sqlite"
expect_no_key "$out" APP_KEY
for key in $(grep -o '^[A-Z0-9_]*=' <<<"$out" | sort | uniq -d); do
    fail "key written twice: $key"
done

# Host Nginx without the optional blocks: profile and mail keys removed, template defaults kept.
answers_standalone
A_MODE=nginx A_SCRAPER=no A_MAIL=no A_DASHBOARD_HOST= A_EXPERT=no
out=$(render_env <<<"$template") || fail "render_env failed"
for key in COMPOSE_PROFILES MADLINK_VARIANT DASHBOARD_URL PORTS MAXMIND_LICENSE_KEY \
    MAIL_MAILER MAIL_SCHEME MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_PASSWORD \
    MAIL_EHLO_DOMAIN MAIL_FROM_ADDRESS MAIL_FROM_NAME; do
    expect_no_key "$out" "$key"
done
expect_line "$out" "GEOIP_PROVIDER=dbip"
expect_line "$out" "THEME_UPDATE_APPLY_MODE=manual"
expect_line "$out" "APP_URL=https://links.example.com"

# Passwords with quotes, $, # and spaces reach the container unchanged.
passwords=(
    "p'q"
    'a"b'
    'x$HOME y'
    'has # hash'
    'back\slash'
    "mix 'a\"b\$c#d\\e"
    '$$'
)
answers_standalone
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
for i in "${!passwords[@]}"; do
    A_MAIL_PASS=${passwords[$i]}
    render_env <<<"$template" | grep '^MAIL_PASSWORD=' | sed "s/^MAIL_PASSWORD=/P$i=/" >>"$work/e.env"
done

if docker compose version >/dev/null 2>&1; then
    printf 'services:\n  t:\n    image: scratch\n    env_file: [e.env]\n' >"$work/compose.yml"
    parsed=$(cd "$work" && docker compose config --format json)
    for i in "${!passwords[@]}"; do
        # Compose prints a literal $ as $$ in its config output.
        got=$(jq -r ".services.t.environment.P$i" <<<"$parsed" | sed 's/\$\$/$/g')
        [[ $got == "${passwords[$i]}" ]] || fail "password $i: Compose reads [$got], expected [${passwords[$i]}]"
    done
else
    printf 'SKIP: Compose round trip, docker compose is not available\n' >&2
fi
expect_line "$(<"$work/e.env")" "P0=\"p'q\""
expect_line "$(<"$work/e.env")" 'P2="x\$HOME y"'

# A line break cannot be written safely.
A_MAIL_PASS=$'two\nlines'
render_env <<<"$template" >/dev/null 2>&1 && fail "render_env accepted a line break"

# Domain validation.
for good in links.example.com example.de a.b.co xn--bcher-kva.example LINKS.Example.com; do
    valid_domain "$good" || fail "valid_domain rejected $good"
done
for bad in "" localhost https://links.example.com links.example.com/ "links example.com" \
    -bad.example.com bad-.example.com example.c "links.example.com:443" "ex_ample.com"; do
    valid_domain "$bad" && fail "valid_domain accepted [$bad]"
done
valid_port 8081 || fail "valid_port rejected 8081"
valid_port 0 && fail "valid_port accepted 0"
valid_port 70000 && fail "valid_port accepted 70000"
valid_port 08 && fail "valid_port accepted 08"
valid_port 010 && fail "valid_port accepted 010"

# Ctrl+C (gum exits 130) at a validated prompt ends the script, not only the $(...) subshell.
printf '#!/bin/sh\nexit 130\n' >"$work/gum"
chmod +x "$work/gum"
rc=0
timeout 5 bash -c 'source "$1"; GUM=$2; trap "exit 130" INT TERM
    v=$(ask_valid valid_port Port 1 invalid); echo "continued with [$v]"' _ "$repo/install.sh" "$work/gum" \
    >/dev/null 2>&1 || rc=$?
((rc == 130)) || fail "Ctrl+C at a prompt: exit status $rc, expected 130"
# A prompt inside case $(...) gives set -e nothing to catch; gum_or_exit must stop the main shell itself.
rc=0
timeout 5 bash -c 'source "$1"; GUM=$2; trap "exit 130" INT TERM
    choose_language; echo "continued with $LANG_CODE"' _ "$repo/install.sh" "$work/gum" \
    >/dev/null 2>&1 || rc=$?
((rc == 130)) || fail "Ctrl+C at the language prompt: exit status $rc, expected 130"
valid_size 64M || fail "valid_size rejected 64M"
valid_size 64 && fail "valid_size accepted 64"

if ((failures > 0)); then
    printf '%d check(s) failed\n' "$failures" >&2
    exit 1
fi
printf 'install.sh render_env: all checks passed\n'
