# Backlog: Security

Deferred items from the security and privacy review of 2026-12-01 (step 20). The complete findings are in `docs/plans/archive/v0.1-release.md`, section "Schritt 20 — Befunde". Reviewed revision: `ba67975`, which predates the squashed history and exists only on the `forgejo` remote.

IDs such as S07 or L09 refer to `docs/plans/archive/CHECKLIST__BEFORE_RELEASE.md`. File and line references were last checked on 2026-12-08.

Severity ratings apply only to confirmed findings. "Validation pending" means: the source code proves the path, but a decisive fact lies outside the repository.

## B10 — A deactivated owner does not lock out their employees; owners lift locks set by the superadmin

**Severity:** low (S01, S02). **Status:** deferred on 2026-12-01. The behavior is acceptable for now; the feature may become relevant later.

- `EnsureAuthenticationVersion` checks only the caller's `is_active` (`app/Http/Middleware/EnsureAuthenticationVersion.php:23`, `:41`). After `PUT /accounts/{owner} {is_active:false}` that owner's employees keep working.
- `PUT /employees/{employee}` accepts `is_active:true` from the owner (`app/Http/Requests/EmployeeUpdateRequest.php:25`), even when the superadmin has locked the employee.
- Approach: also check the owner's status in `EnsureAuthenticationVersion`; for the second half, a separate state "locked by the superadmin".
