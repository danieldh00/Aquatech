# Stand 2026-12-12: werkorder automatisch bij akkoord

- Gedaan: listener `WorkOrderOnAcceptance` op `QuoteAccepted` (ADR 0080). Een geaccepteerde offerte krijgt één open werkorder zonder planning, eigenaar = eigenaar van de offerte. Nooit een tweede; module `werkorder-automatisch` (standaard aan) zet het uit.
- Omgezet: het laatste open koppelpunt tussen werkorders en offertes. `QuoteSource` wijst sinds de offertes-PR naar `QuoteWorkOrderSource`.
- Volgt (golf 4-nawerk): afspraaklink, foto's, nacalculatie, Vandaag-blok, offline, agenda Planning. Of de werkorder-import moet wachten op `quotesImport`: niet nodig, `quote_id` heeft geen FK en de offerte wordt bij gebruik via de poort opgezocht.
