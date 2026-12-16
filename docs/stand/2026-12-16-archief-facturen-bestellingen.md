# Archief: facturen en webshopbestellingen (Melding: TAK-0125)

1. **Wat er staat:** `archived_at` op `invoices` en `web_orders` (migratie 0620); twee extra soorten in Beheer > Archief. Archiveren mag voor een niet-openstaande factuur (concept, betaald of gecrediteerd) en een bestelling die niet meer `nieuw` is. Lijst van facturen en webshopbestellingen (en de Excel-export, tellers) slaan gearchiveerde rijen over. De importers nemen `archived_at` van de oude app mee.
2. **Wat nog niet:** definitief verwijderen (bewust nooit, bewaarplicht en koppelingen); gearchiveerde facturen blijven in debiteuren, klantkaart en Visma zichtbaar; "oude app telt gearchiveerde rijen op productie" moet nog gecontroleerd worden voor de cutover.
3. **Keuzes van de bouwer:** hergebruik van `ArchiveKind` en het bestaande scherm; voor deze twee soorten geeft `purgeable()` niets terug, dus de purge meldt ze als geblokkeerd.
4. **Handwerk voor de eigenaar:** geen.
