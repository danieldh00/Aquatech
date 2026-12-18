# Reusable: Tenant scope
Every domain table has a tenant and its model uses BelongsToTenant, so queries are filtered by the current organisation.
Where: backend/app/Support/Tenancy/BelongsToTenant.php, backend/app/Support/Tenancy/Tenancy.php
ADR: 0011
