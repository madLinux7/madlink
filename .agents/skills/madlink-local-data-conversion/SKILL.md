---
name: madlink-local-data-conversion
description: Convert existing local madlink data while preserving identities, content, and references; optionally retire one-time conversion code. Use for targeted data transformations, not routine schema additions or production upgrade design.
---

# Local data conversion

Change the intended representation while preserving everything outside the transformation. Keep durable schema changes separate from one-time conversion code.

## Define the transformation

Identify the target database and storage roots, the old-to-new mapping, and affected consumers. State which values may change and which must survive: IDs, ownership, permissions, content, references, configuration, and file bytes.

Confirm whether other installations depend on the old representation. Local execution does not justify rewriting shared migration history or removing a required upgrade path. Use the task's existing authorization; clarify only missing scope for live writes, downtime, or cleanup.

## Prepare recovery and rehearse

- Capture a consistent database/files backup outside the deliverable, with a known retention location. For SQLite, account for WAL state; copying only an active database file may miss committed data.
- Verify recovery into a separate location. Rehearse the conversion on an isolated copy, checking database, storage, queues, and external side effects before execution.
- Validate preconditions and collisions before writing. Make retries idempotent, resumable, or explicitly refused. Exercise a representative failure and recovery path.
- Preserve original values for comparison. Counts alone cannot prove preservation; use structured comparisons and file hashes where relevant.

Never use `migrate:fresh`, including indirectly through test setup.

## Execute and verify

Quiesce affected writers when necessary and ensure the backup covers the final starting state. Record which services need restarting.

Use transactions for related database changes. For file moves, copy to a collision-safe destination, verify bytes, then update references; remove originals only after successful verification. Database rollback does not reverse filesystem or observer side effects.

Transform only the intended fields. Preserve unrelated JSON, meaningful null/false/zero/empty-list values, and saved Custom settings; effective defaults are not saved user input.

Compare the result against the declared mapping and invariants. Check referential integrity, permissions, and real page/media delivery. Restore paused services and verify affected behavior. On mismatch, stop cleanup and follow the recovery plan.

## Retire conversion code when requested

Remove only verified, obsolete conversion machinery and its references. Preserve current installation support, regular migrations, application behavior, and enduring regression coverage. Inspect tests by what they prove; converter removal does not make schema or ownership assertions obsolete. Follow project rules before deleting tests.

Keep recovery backups. Treat migration bookkeeping changes and historical migration rewrites as separate scope, not automatic cleanup.

Run focused isolated tests for the transformation and current installation behavior. Report the conversion result, preservation evidence, backup location, runtime state, and any remaining verification gaps.
