# Archief
Admins archive, restore or permanently delete test data, old plans and other records in bulk.
Where: frontend/src/views/ArchiefView.vue, backend/app/Domains/Archive/
ADR: 0134
Removing for good is refused while something else points to the record. `ArchiveKind::REFERENCES` lists what blocks (for a customer also notes, price agreements, project lists and draft orders; for a quote also a shipment), `ArchiveKind::OWNED` what goes with it (for a work order its hours, material and photos). `ArchiveTest` compares both with the foreign keys in the database, so a new table has to be added to one of them. Removing a plan also empties its timeline. A finished work order that still reserves stock stays out of the archive until its nacalculatie is final; the preview, the result and the list of work orders say how many and why (`held_back`, Melding: TAK-0528). The counted number is only valid for the filter it was counted for (Melding: TAK-0394).
