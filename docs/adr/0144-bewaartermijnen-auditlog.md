# 0144 Retention of personal data in logs, audit log stays append-only

Status: accepted (2026-12-13)

## Context
The settings `ipRetentionDays` (default 90) and `auditRetentionDays` (default 365) were taken over from the old app but
nothing applied them: IP addresses in the audit log and the sessions, and the AI usage lines, stayed forever (AVG gap).
The audit log is append-only at database level (migration 0006: trigger, and no UPDATE/DELETE for the runtime role).

## Decision
- A `SECURITY DEFINER` function `audit_log_apply_retention(tenant, ip_days, keep_days)` (migration 0007) is the only way
  to change the audit log. It empties `ip_address` of entries older than `ip_days` (min 1) and deletes entries older
  than `keep_days` (min 30). The trigger allows exactly that while a transaction-local flag is set; any other change
  stays refused. EXECUTE is revoked from PUBLIC and granted to the runtime role `app`.
- `Audit\Retention` runs daily at 03:35 (Europe/Amsterdam): audit log via the function, `sessions.ip_address` after
  `ipRetentionDays`, `ai_usage` after `auditRetentionDays`.
- `model:prune` (ended AI-connector consents, `OAuthGrant::prunable`) and `auth:clear-resets invitations` (expired
  links; the invitations broker has the longest validity of the shared token table) run daily at 03:30.

## Consequences
The owner role can still change the log (as it can drop the trigger); the runtime role cannot, except through the
bounded function.
