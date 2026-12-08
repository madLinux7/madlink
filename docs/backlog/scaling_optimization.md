# Backlog: Scaling

Deferred items from the security and privacy review of 2026-12-01 (step 20). The complete findings are in `docs/plans/archive/v0.1-release.md`, section "Schritt 20 — Befunde". Reviewed revision: `ba67975`, which predates the squashed history and exists only on the `forgejo` remote.

IDs such as S07 or L09 refer to `docs/plans/archive/CHECKLIST__BEFORE_RELEASE.md`. File and line references were last checked on 2026-12-08.

## B04 — Public statistics endpoints can be written to without limit

**Severity:** medium (S07, S05). **Status:** deferred on 2026-12-01.

**Facts**

- `GET /{slug}`, `GET /go/{link}`, `POST /go/{link}` and `POST /analytics/{page}/eu-attribute` have no rate limit (`routes/public.php:27-32`, `:70`). Every request writes a row.
- The five UTM fields (up to 255 bytes each, `PageViewEuAttributionService::utmValues`) and the host from the `Referer` header can be chosen freely and are also dimensions of the daily aggregation (`app/Console/Commands/analytics/AggregateAnalytics.php:58-64`).
- Every new combination produces its own aggregate row, which stays for 400 days.

**Consequence**

Any anonymous caller can make the shared SQLite database grow without limit (about 1.3 kB per request with the fields filled to their maximum) and distort the statistics of other people's pages at will. In strict EU mode, `statistics_consent=true` in the beacon is enough for this.

**Approach**

- Rate limit for the four routes.
- Upper limit per page and day for distinct UTM and referrer combinations; aggregate the excess into a collective row "other".

**Open before implementation**

- An IP-based limit must be reconciled with the promise "no IP storage". The limiter stores a hash of the IP in the cache for the duration of the time window.
- The public routes must stay stateless: a limit must not start a session and must not send `Set-Cookie` (`docs/solutions/workflow-issues/public-route-cookie-session-boundary.md`).
