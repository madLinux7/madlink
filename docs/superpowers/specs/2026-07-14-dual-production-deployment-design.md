# Dual Production Deployment Design

## Goal

Support two production deployment modes from one Compose contract:

1. **Host Nginx (default):** the app is reachable only at `127.0.0.1:8081`; an existing host Nginx instance owns TLS and proxies requests to it.
2. **Standalone:** an explicit `standalone` Compose profile starts Caddy, which owns ports 80 and 443, provisions TLS certificates, and proxies to the app.

The default command must be safe on a host that already runs Nginx. The standalone profile must be deliberate because it claims the shared HTTP/S ports.

## Compose Contract

`docker-compose.production.yml` remains the single source of truth.

- `app` always runs. It builds the configured `MADLINK_IMAGE`, loads `.env.production` by default, persists `/data` in `madlink_data`, and is bound to `127.0.0.1:8081:8080`.
- `app` has a local `/api/v1/health` health check and restart/resource limits.
- `caddy` belongs to the `standalone` profile. It waits for a healthy app, publishes TCP 80, TCP 443, and UDP 443, and persists `/data` and `/config` in dedicated Caddy volumes.
- The bundled Caddy configuration redirects `www.<domain>` to the canonical domain, enables compression, and proxies to `app:8080`.
- The Laravel application trusts the standard `X-Forwarded-*` headers because every public request reaches it through host Nginx or Caddy; the Docker app port is never publicly reachable.

Commands:

```bash
# Existing host Nginx
docker compose -f docker-compose.production.yml up -d --build

# Standalone Caddy/TLS
docker compose -f docker-compose.production.yml --profile standalone up -d --build
```

## Operator Documentation

Create `docs/deployment/` with four guides:

- `README.md`: prerequisites, configuration, first-user setup, and mode selection.
- `host-nginx.md`: default Compose command, Nginx virtual-host example, required forwarded headers, and CentOS SELinux/firewall guidance. It assumes the host already manages its TLS certificates.
- `host-standalone.md`: standalone profile command, DNS and public-port prerequisites, and Caddy certificate behavior.
- `operations.md`: health checks, logs, upgrades, rollback, backup/restore, and troubleshooting.

The operations guide requires stopping the app before copying the complete `madlink_data` volume. That keeps the SQLite database and uploads consistent. It must explicitly prohibit `migrate:fresh` and describe normal startup migrations only.

## Validation

- Render both default and standalone Compose configurations with `.env.production.example`.
- Validate the Caddyfile using the official Caddy image.
- Retain a feature test proving forwarded HTTPS host and scheme handling.
- Run Pint and the Laravel test suite.
- Build the production image and perform an isolated `/api/v1/health` health check.

## Non-goals

- No registry publishing workflow in this release; operators build from a checked-out release tag.
- No opinionated Certbot or host certificate-management instructions for the Nginx mode.
- No public Docker API, database port, or app port.
