# Supplier for many articles at once (TAK-0673)
- Added: the field "Leverancier" in "Bulk bewerken", with "Toevoegen" or "Vervangen" and a check of the old and new supplier per article.
- Server: `POST /api/articles/bulk-supplier`, `Articles/Bulk/BulkSupplier`. No migration.
- The sale price does not follow another factor by itself (TAK-0165); the check shows the price and it becomes a proposal.
