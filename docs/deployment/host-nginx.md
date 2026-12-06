# Deploy behind host Nginx

## When to use this mode

Use this mode when Nginx already runs on the host and serves other sites. Nginx
keeps ports 80 and 443 and handles TLS. Docker starts only the madlink app and
binds it to `127.0.0.1:8081`.

## Before you start

- Finish the [shared configuration](README.md#configure-env).
- Run Nginx 1.25.1 or newer.
- Have a TLS certificate for the domain, and for `www.` if you serve it.
  Issuing and renewing it stays with the tool the host already uses, such as
  Certbot.

## Start the app

Delete the line `COMPOSE_PROFILES=standalone` from `.env`, so Compose does not
start Caddy on ports 80 and 443. Then start the container. The first start
pulls the image and takes a few minutes.

```bash
docker compose up -d
```

In a clone of the repository, run `docker compose up -d --build` to build the
image from source.

Wait until `docker compose ps` shows the app as `healthy`, then ask the app
directly:

```bash
docker compose ps
curl -fsS http://127.0.0.1:8081/api/v1/health
```

Do not open port 8081 in the firewall. madlink trusts the forwarding headers of
whatever connects to that port, which is safe only while Nginx is the sole
client.

## Add the virtual host

Add this virtual host in the layout your server already uses. Replace the
domain and the certificate paths.

```nginx
server {
    listen 80;
    server_name madlink.example.com www.madlink.example.com;

    access_log off;
    error_log /dev/null;

    return 301 https://madlink.example.com$request_uri;
}

server {
    listen 443 ssl;
    http2 on;
    server_name madlink.example.com www.madlink.example.com;

    ssl_certificate     /etc/letsencrypt/live/madlink.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/madlink.example.com/privkey.pem;

    # Effectively kills all logs:
    ## Access log is off
    ## error_log is sent into oblivion
    access_log off;
    error_log /dev/null;

    client_max_body_size 65m;

    location / {
        proxy_pass http://127.0.0.1:8081;
        proxy_http_version 1.1;

        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Forwarded-Port $server_port;
    }
}
```

Two lines may need adjusting:

- `client_max_body_size` must be at least `MADLINK_PHP_POST_MAX_SIZE` (`65M` by
  default). With a smaller value Nginx rejects large uploads with `413` before
  they reach madlink.
- Add `listen [::]:80;` and `listen [::]:443 ssl;` if the domain has an AAAA
  record.

Test the configuration, reload Nginx and check the public address:

```bash
sudo nginx -t
sudo systemctl reload nginx
curl -fsS https://madlink.example.com/api/v1/health
```

When this check succeeds, [create the first account](README.md#create-the-first-account)
right away.

## Logging

The virtual host writes no logs. Nginx puts the visitor's IP address into every
access and error line, and the error log format cannot be changed. Both server
blocks therefore switch the access log off and discard the error log.

One log stays outside this template. Errors that occur before Nginx has picked
a virtual host, such as failed TLS handshakes, go to the server-wide error log
set in `nginx.conf`. Those lines contain the client address.

Rotate that server-wide file so that entries are deleted after 7 days at most.
[Log privacy and retention](operations.md#log-privacy-and-retention) explains
the rule.

To debug the virtual host, point `error_log` at a file for the duration of the
test. Afterwards restore `/dev/null` and delete the file, because its lines
contain visitor IP addresses.

## SELinux

On hosts with SELinux in enforcing mode, such as RHEL, CentOS, AlmaLinux and
Rocky Linux, Nginx may not be allowed to connect to the app port. The proxy
then answers `502`. Allow the connection and reload Nginx:

```bash
sudo setsebool -P httpd_can_network_connect 1
sudo systemctl reload nginx
```

If the `502` remains, read the denials with `sudo ausearch -m AVC -ts recent`
before you change any further policy.

## Next steps

- [Create the first account](README.md#create-the-first-account), if you have
  not done so yet.
- Set up backups and learn the upgrade steps in the
  [operations guide](operations.md).
