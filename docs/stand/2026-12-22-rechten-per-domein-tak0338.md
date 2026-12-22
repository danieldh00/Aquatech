# Rights per domain (TAK-0338)

## What is there
- Catalogue, levels, sensitive data, templates, conversion of existing roles (migration 0653), all routes on domains.
- Role editor (Beheer > Rollen) with one role per page; screens read-only at Inzien; mobile app per domain.
- Guards: `RouteRightsTest` (minimum level per write route), `SensitiveDataTest` (walks every GET route as a viewer
  without sensitive data), `RightsPerDomainMigrationTest`.

## What is not there yet
- The old overview of all roles next to each other is gone: with 80 rights it was unreadable.
- A new sensitive field in an Excel export, PDF or MCP tool is not caught by a test of its own; `SensitiveDataTest` covers JSON.

## Choices of the builder
- See ADR 0168. The number of the migration may change at the merge.

## Work for the owner
- After the update: walk through the existing roles in Beheer > Rollen and lower them. They start with everything they had.
