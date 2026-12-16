# Bestelling wijzigen: bijfactuur bij betaalde bestelling (TAK-0041, deel 2a)

## Wat er staat
- Een betaalde bestelling die nog niet is verzonden kan nu worden uitgebreid: alleen artikelen toevoegen. Aantal wijzigen of regel verwijderen geeft "order_paid" (409).
- Voor precies de toegevoegde regels maakt de factuurmodule een bijfactuur: definitief, onbetaald, gekoppeld aan bestelling en wijziging, referentie "Webshopbestelling <nr> (aanvulling)". De originele factuur blijft betaald.
- De bijfactuur gaat per mail met het bedrag, IBAN en factuurnummer als betaalreferentie (bestaande betalingstekst). Geen betaallink.
- Bestaat de originele factuur nog niet (wachtrij), dan komt er geen bijfactuur: de factuur van de hele bestelling bevat de toegevoegde regels al.
- Migratie 0614: `invoices.web_order_change_id` en een unieke index per wijziging. De bestaande "een factuur per bestelling"-index sluit bijfacturen uit.

## Wat nog niet
- EPC-QR op de bijfactuur: er is geen QR-bibliotheek; vraagt een afhankelijkheid of eigen encoder.
- Instelling "Betaallink toestaan voor meerprijs vanaf € X": nu nooit een link.
- Toevoegen na verzending of facturering (bestelling heropenen, nalevering of afhalen) en blokkade picken bij open bijfactuur (TAK-0042).
- Klant wijzigt zelf: deel 3.

## Keuzes van de bouwer
- Event `WebOrderSupplemented` na commit, queued listener in Invoices (zelfde patroon als `WebOrderPaid`).

## Handwerk voor de eigenaar
Geen.
