# Backlog: Database and cache backends

Optional backends that are not supported yet. Recorded on 2026-12-04; file and line references were last checked on 2026-12-08. SQLite with the file cache is the tested setup and stays the default.

"Supported" means: the complete test suite passes against a real server of the backend, and the deployment guide covers it.

## PostgreSQL as a tested database

**Status:** open. The README says madlink can connect to PostgreSQL but was not tested with it (`README.md:35-37`).

- The tests force in-memory SQLite (`tests/Concerns/RefreshDatabase.php:15`). Only `AttributionConcurrencyTest` runs on PostgreSQL, and only when `ANALYTICS_TEST_PG_HOST` is set.
- No test runs the two PostgreSQL branches of the schema migration (`database/migrations/2026_07_28_155716_create_madlink_schema.php:74`, `:382`).
- The image ships `pdo_pgsql`, but `docker-compose.yml` has no database service, and the backup in `docs/deployment/operations.md` archives the `madlink_data` and `madlink_themes` volumes and `.env`, not a database server.
- Approach: run the complete suite on an isolated PostgreSQL test database as well, including concurrency tests for the row locks (`UserSecurityLock`, `AccountQuotaService`).
- Approach: add an opt-in Compose profile and document setup, backup, restore and the minimum PostgreSQL version. Release checklist item O05 requires this acceptance (`docs/plans/archive/CHECKLIST__BEFORE_RELEASE.md`).
- Open: whether an existing SQLite instance gets a way to move to PostgreSQL.

## Redis or Valkey for cache, sessions and queue

**Status:** open. No guide mentions either server, and no test uses one.

- The image does not ship the `redis` PHP extension: the PHP 8.6 upgrade removed it because phpredis 6.3.0 does not compile on 8.6 (6.4.0 was a release candidate at the time). `docker-compose.yml` has no such service, and the example environment files have no `REDIS_*` settings.
- Production runs on `CACHE_STORE=file`, `SESSION_DRIVER=file` and `QUEUE_CONNECTION=sync` (`.env.production.example`). The tests use `array` and `sync` (`phpunit.xml:30-38`).
- B19 in `security.md` and B04 in `scaling_optimization.md` need an atomic shared counter for their rate limits. The release checklist names the Redis queue for asynchronous mail.
- Approach: integration tests against a real server for rate limits, cache locks, sessions and a queued mail; an opt-in Compose profile; a guide with the minimum server version.
- Open: whether Redis, Valkey or both are tested.
- Open: rate-limit keys hold a hash of the visitor IP, and Redis persistence would write them to disk. This must match the promise not to store visitor IPs.
