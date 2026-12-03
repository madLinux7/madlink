# Deploy standalone with Caddy

## When to use this mode

Use this mode when madlink is the only web service on the server. Compose
starts Caddy next to the app. Caddy owns ports 80 and 443, obtains the TLS
certificate and renews it on its own.

Do not use it on a host where Nginx, Apache or another proxy already listens on
port 80 or 443. Use the [host Nginx mode](host-nginx.md) there.

## Before you start

- Finish the [shared configuration](README.md#configure-env), including
  `MADLINK_DOMAIN` and `CADDY_EMAIL`.
- Point the A record (and the AAAA record, if you use IPv6) of the domain and
  of `www.<domain>` to this server. Caddy requests a certificate for both
  names.
- Open TCP ports 80 and 443 and UDP port 443 in the firewall. UDP 443 carries
  HTTP/3.

## Start

Start the app and Caddy with the `standalone` profile. The first build takes
several minutes.

```bash
docker compose --profile standalone up -d --build
```

Caddy starts only after the app has passed its health check. Its certificates
and state live in the `caddy_data` and `caddy_config` volumes and survive
restarts.

## Verify

Check that both services run and that the public address answers:

```bash
docker compose --profile standalone ps
curl -fsS https://<your-domain>/api/v1/health
```

Caddy redirects `www.<domain>` to `https://<domain>` and passes requests for
the domain on to madlink.

When this check succeeds, [create the first account](README.md#create-the-first-account)
right away.

## If the certificate fails

Read the Caddy log first:

```bash
docker compose --profile standalone logs --tail=100 caddy
```

The usual causes:

- A DNS record of the domain or of `www.<domain>` is missing or points
  elsewhere.
- Port 80 or 443 is closed in the firewall.
- Another process on the host already holds port 80 or 443.

## Logging

Caddy keeps no access log. Its error entries leave out the client address, the
client port and all request headers, so they contain no visitor IP address.

Do not add a `log` directive to the site blocks in `docker/Caddyfile` without
the same filter. [Log privacy and retention](operations.md#log-privacy-and-retention)
describes how long logs are kept.

## Next steps

- [Create the first account](README.md#create-the-first-account), if you have
  not done so yet.
- Set up backups and learn the upgrade steps in the
  [operations guide](operations.md). In this mode, add `--profile standalone`
  to every Compose command there.
