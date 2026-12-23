# Reusable: Tenant scope
Every domain table has a tenant and its model uses BelongsToTenant, so queries are filtered by the current organisation.
Where: backend/app/Support/Tenancy/BelongsToTenant.php, backend/app/Support/Tenancy/Tenancy.php, backend/app/Support/Tenancy/TenantDatabaseSession.php
ADR: 0011, 0162

Row-level security (TAK-0306): every table with tenant_id has policy `tenant_isolation` on `app.tenant_id`; each connection sets it before its first query (TenantDatabaseSession). A new table with tenant_id must enable the policy in its migration (copy the statements of migration 0649); RowLevelSecurityTest guards it.
After a lost connection the setting is made at once, because Laravel repeats the failed query without the hook (Melding: TAK-0394).
