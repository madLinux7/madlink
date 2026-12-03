---
title: SQLite fails a read-then-write transaction with "database is locked" under concurrency
date: "2026-12-01"
category: database-issues
module: First-run setup and account services
problem_type: database_issue
component: database
symptoms:
  - "A request that loses a parallel write answers HTTP 500 with `SQLSTATE[HY000]: General error: 5 database is locked`"
  - "A catch for UniqueConstraintViolationException never runs on SQLite although a unique index guards the row"
  - "A single-connection PHPUnit race test passes while two real requests still collide"
root_cause: concurrency
resolution_type: code_fix
severity: medium
framework_version: "Laravel 13 on PHP 8.5 with SQLite"
tags: [sqlite, transactions, concurrency, database-is-locked, unique-constraint, octane, setup]
---

# SQLite fails a read-then-write transaction with "database is locked" under concurrency

## Problem

`POST /api/v1/setup/complete` creates the single superadmin. The partial unique index `users_single_superadmin` already stops two superadmins, and the first fix caught `UniqueConstraintViolationException` to answer 409 for the loser of two parallel setups. On SQLite the loser never reached the index: its insert failed with a lock error, which Laravel raises as a plain `QueryException`, so the request would have answered 500.

## Symptoms

- The losing request fails with `SQLSTATE[HY000]: General error: 5 database is locked` at its first write, with no wait.
- The `catch (UniqueConstraintViolationException)` block does not run. `SQLiteConnection::isUniqueConstraintError()` recognises only `UNIQUE constraint failed` and `... not unique` messages.
- `SetupControllerTest::test_complete_returns_409_when_a_concurrent_setup_wins` injects the rival row from a `User::creating` listener on the same connection. It passes with either transaction shape, because one connection cannot lock itself out.

## What Didn't Work

- **Moving the emptiness check into the transaction.** The plan put `User::query()->exists()` inside `DB::transaction` so the check and the insert would be atomic. That read is what breaks SQLite: the transaction now reads first and writes second.
- **Catching only the unique violation.** It is the right error on PostgreSQL and on a write-first SQLite transaction, but a read-then-write SQLite transaction fails earlier with the lock error.
- **Trusting the single-connection race test.** It produced the unique violation and went green, while a code review reproduction with two PDO connections showed the lock error.
- An earlier session fixed the same failure in the account permissions save by moving it onto `AccountQuotaService::transactionForUsers()` (session history). The setup change repeated the mistake because that helper needs an existing user row and nothing pointed from a new transaction to the rule behind it.

## Solution

Keep reads that only gate the request outside the transaction, and make a write the first statement inside it.

```php
// SetupController::complete
if (User::query()->exists()) {
    return $this->alreadyCompleted();
}

try {
    $user = DB::transaction(function () use ($data): User {
        $user = User::create([...]); // first statement is the insert
        Page::create([...]);

        return $user;
    });
} catch (UniqueConstraintViolationException) {
    return $this->alreadyCompleted();
}
```

The check outside the transaction is only a fast path. The unique index decides the race.

Where a transaction must read before it writes and a user row exists, use `AccountQuotaService::transactionForUsers()` or `transaction()`. It opens with a no-op `update` on the affected user rows, which takes the write lock before any read, and it runs the transaction with up to 5 attempts.

## Why This Works

`config/database.php` sets `transaction_mode` to `DEFERRED` for the `sqlite` connection, so a transaction takes no lock until its first statement.

- **Read first:** the transaction holds a read lock or snapshot. If another connection writes before this one does, SQLite refuses the upgrade to a write lock at once, because waiting could deadlock. The busy timeout does not apply. Reproduced with two PDO connections on a scratch file in rollback-journal mode: the second insert failed after 0.00 s.
- **Write first:** the transaction holds nothing yet, so SQLite waits for the write lock up to the connection's busy timeout. In the same reproduction with a 2 s timeout the second insert waited the full 2.00 s while the first connection still held the lock. Once the winner commits, the loser's insert runs and hits the unique index.

`busy_timeout` is `null` in `config/database.php`, so the PDO driver default applies. This session did not measure that default.

Six parallel `POST /api/v1/setup/complete` requests against an empty SQLite instance under Octane returned one 201 and five 409, and left one user and one page.

## Prevention

- In any new `DB::transaction` that can run concurrently, check what its first statement is. A `select`, `exists()`, `count()` or `lockForUpdate()` before the first write is the defect shape on SQLite. `lockForUpdate()` adds no lock on SQLite.
- A race test on the default in-memory connection cannot show this. Use two connections to one temporary SQLite file, as in `SetupControllerTest::test_complete_returns_409_when_another_sqlite_connection_wins_the_setup` and `AccountAuthorizationTest::test_permissions_save_acquires_sqlite_write_lock_before_reading`. The setup test fails with the lock error when the emptiness check is moved back into the transaction.
- In such a test, create the rival row with a factory state that needs no parent row. A nested factory writes its parent on the default connection, inside the transaction under test, and the competing connection then fails with the lock error itself.
- Changing `transaction_mode` to `IMMEDIATE` would take the write lock at `BEGIN` for every SQLite transaction. That is an application-wide decision and was not made here.

## Related Issues

- `docs/solutions/workflow-issues/octane-stale-vite-manifest-preview.md` is a second case where a passing check missed a failure that only the running application showed.
